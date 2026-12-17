<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Tickets\EmailLayouts;
use App\Tickets\Lists;
use App\Tickets\Setup;
use App\Tickets\TemplateMap;
use App\Tickets\Templates;
use App\Tickets\Tickets;
use App\Tickets\Vars;

/**
 * Πρότυπα email προς πελάτες (πολλά ονομασμένα ανά γεγονός), «Ποιο πρότυπο φεύγει» (πίνακας ανάθεσης, σειρά, σετ, δοκιμή)
 * και η επιλογή προτύπων μέσα στο ticket.
 */
final class TicketTemplateController extends CrmController
{
    private function guard(): void
    {
        $this->authorize('tickets.settings');
    }

    // ================================================================== πρότυπα

    public function index(): void
    {
        $this->guard();
        $tid = $this->tid();
        TemplateMap::seed($tid);
        $rows = TemplateMap::templates($tid);
        $usage = [];
        foreach (db()->all('SELECT template_id, COUNT(*) n FROM ticket_template_map WHERE tenant_id = ? AND template_id IS NOT NULL GROUP BY template_id', [$tid]) as $u) {
            $usage[(int) $u['template_id']] = (int) $u['n'];
        }
        $defaults = TemplateMap::all($tid)['default|'] ?? [];
        view('tickets/settings/templates', ['section' => 'templates', 'title' => 'Πρότυπα email', 'rows' => $rows, 'usage' => $usage,
            'defaults' => $defaults, 'layouts' => EmailLayouts::all($tid), 'edit' => (int) input('edit', 0)]);
    }

    public function save(): void
    {
        $this->guard();
        $tid = $this->tid();
        $data = $this->validate([
            'key' => 'required|in:' . implode(',', array_keys(Templates::DEFAULTS)),
            'name' => 'required|max:120',
            'language' => 'required|in:el,en',
            'subject' => 'required|max:255',
            'body' => 'required|max:20000',
            'layout_id' => 'nullable|integer',
        ]);
        $id = (int) input('id', 0);
        $cur = $id ? (TemplateMap::templates($tid)[$id] ?? abort(404)) : null;
        $name = trim($data['name']);
        $dup = db()->value('SELECT id FROM ticket_templates WHERE tenant_id = ? AND `key` = ? AND language = ? AND LOWER(name) = LOWER(?) AND id <> ?', [$tid, $data['key'], $data['language'], $name, $id]);
        if ($dup) {
            Session::flash('_old', $_POST);
            Session::toast('error', 'Υπάρχει ήδη πρότυπο «' . $name . '» σε αυτή τη γλώσσα. Για μετάφραση, κρατήστε το ίδιο όνομα και αλλάξτε γλώσσα.');
            redirect('/settings/tickets/templates' . ($id ? '?edit=' . $id : '') . '#ev-' . $data['key']);
        }
        $layout = !empty($data['layout_id']) && EmailLayouts::find((int) $data['layout_id'], $tid) ? (int) $data['layout_id'] : null;
        $row = ['name' => $name, 'language' => $data['language'], 'subject' => $data['subject'], 'body' => $data['body'], 'layout_id' => $layout, 'active' => 1, 'updated_at' => now()];
        if ($cur) {
            // το γεγονός δεν αλλάζει (οι αναθέσεις δείχνουν σε αυτό)
            db()->update('ticket_templates', $row, 'id = ? AND tenant_id = ?', [$id, $tid]);
        } else {
            $id = (int) db()->insert('ticket_templates', $row + ['tenant_id' => $tid, 'key' => $data['key'], 'created_at' => now()]);
        }
        TemplateMap::flush();
        $key = $cur['key'] ?? $data['key'];
        Audit::log('tickets.template_saved', 'Πρότυπο email «' . $name . '» (' . Templates::DEFAULTS[$key][0] . ')', 'ticket_template', $id, ['language' => $data['language'], 'layout_id' => $layout]);
        $bad = Vars::unknown($data['subject'] . ' ' . $data['body'], $tid);
        Session::toast($bad ? 'error' : 'success', 'Το πρότυπο αποθηκεύτηκε.' . ($bad ? ' Άγνωστες μεταβλητές (θα μείνουν κενές): {{' . implode('}}, {{', $bad) . '}}' : ''));
        redirect('/settings/tickets/templates#ev-' . $key);
    }

    public function duplicate(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $src = TemplateMap::templates($tid)[(int) $id] ?? abort(404);
        $name = mb_substr($src['name'] . ' (αντίγραφο)', 0, 120);
        for ($i = 2; db()->value('SELECT 1 FROM ticket_templates WHERE tenant_id = ? AND `key` = ? AND language = ? AND name = ?', [$tid, $src['key'], $src['language'], $name]); $i++) {
            $name = mb_substr($src['name'] . " (αντίγραφο {$i})", 0, 120);
        }
        $new = (int) db()->insert('ticket_templates', ['tenant_id' => $tid, 'key' => $src['key'], 'name' => $name, 'language' => $src['language'], 'subject' => $src['subject'],
            'body' => $src['body'], 'layout_id' => $src['layout_id'], 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('tickets.template_saved', 'Αντίγραφο προτύπου email «' . $src['name'] . '»', 'ticket_template', $new);
        Session::toast('success', 'Δημιουργήθηκε το «' . $name . '».');
        redirect('/settings/tickets/templates?edit=' . $new . '#tpl-' . $new);
    }

    /** Διαγραφή· τα κελιά που έδειχναν σε αυτό γίνονται «συνέχεια» (ισχύει το επόμενο επίπεδο) */
    public function delete(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $tpl = TemplateMap::templates($tid)[(int) $id] ?? abort(404);
        $cells = TemplateMap::usage((int) $id, $tid);
        db()->query('DELETE FROM ticket_template_map WHERE tenant_id = ? AND template_id = ?', [$tid, (int) $id]);
        db()->query('DELETE FROM ticket_templates WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]);
        TemplateMap::flush();
        Audit::log('tickets.template_deleted', 'Διαγραφή προτύπου email «' . $tpl['name'] . '» (' . Templates::DEFAULTS[$tpl['key']][0] . ')', 'ticket_template', (int) $id, ['cells' => $cells]);
        Session::toast('success', 'Το πρότυπο διαγράφηκε.' . ($cells ? " Οι {$cells} αναθέσεις του ακολουθούν πλέον το επόμενο επίπεδο." : ''));
        redirect('/settings/tickets/templates#ev-' . $tpl['key']);
    }

    /** Προεπισκόπηση προτύπου (με πλαίσιο) σε ticket της επιλογής ή σε δείγμα· σελίδα για iframe με sandbox */
    public function preview(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $tpl = TemplateMap::templates($tid)[(int) $id] ?? abort(404);
        $t = input('ticket') ? Tickets::find((int) input('ticket')) : null;
        $t ??= Vars::sample($tid) + ['tenant_id' => $tid];
        self::emailPage(Templates::composeWith($tpl, $t, ['csat.link' => '#', 'portal.link' => '#']));
    }

    // ================================================================== ποιο πρότυπο φεύγει

    public function map(): void
    {
        $this->guard();
        $tid = $this->tid();
        TemplateMap::seed($tid);
        $test = null;
        $q = trim((string) input('test', ''));
        if ($q !== '') {
            $t = db()->first('SELECT * FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND (number = ? OR id = ?) LIMIT 1', [$tid, $q, ctype_digit($q) ? (int) $q : 0]);
            if ($t && Tickets::find((int) $t['id'])) {
                $test = ['ticket' => $t, 'events' => []];
                foreach (TemplateMap::TICKET_EVENTS as $ev) {
                    $test['events'][$ev] = Templates::compose($ev, $t, ['csat.link' => '#']);
                }
            } else {
                $test = ['missing' => $q];
            }
        }
        [$vs, $vp] = Tickets::visibleSql('t');
        $boxes = db()->all('SELECT id, address, name FROM ticket_mailboxes WHERE tenant_id = ? ORDER BY address', [$tid]);
        view('tickets/settings/template_map', ['section' => 'template-map', 'title' => 'Ποιο πρότυπο φεύγει', 'map' => TemplateMap::all($tid),
            'order' => TemplateMap::order($tid), 'sets' => TemplateMap::sets($tid), 'boxes' => $boxes, 'test' => $test, 'q' => $q,
            'recent' => db()->all("SELECT t.id, t.number, t.subject FROM tickets t WHERE t.merged_into_id IS NULL AND {$vs} ORDER BY t.id DESC LIMIT 15", $vp)]);
    }

    /** Αποθήκευση όλων των κελιών μιας φόρμας: cells[scope|ref][event] = '' | 'none' | id */
    public function saveMap(): void
    {
        $this->guard();
        $tid = $this->tid();
        $valid = $this->validRows($tid);
        $n = 0;
        foreach ((array) input('cells', []) as $row => $events) {
            [$scope, $ref] = array_pad(explode('|', (string) $row, 2), 2, '');
            if (!isset($valid[$scope . '|' . $ref]) || !is_array($events)) {
                continue;
            }
            foreach ($events as $ev => $val) {
                $ev = (string) $ev;
                $val = (string) $val;
                $allowed = $scope === 'default' ? array_keys(Templates::DEFAULTS) : ($scope === 'department' ? array_keys(Templates::DEFAULTS) : TemplateMap::TICKET_EVENTS);
                if (!in_array($ev, $allowed, true) || ($scope === 'default' && $val === '') || ($val !== '' && $val !== 'none' && !ctype_digit($val))) {
                    continue;
                }
                $before = TemplateMap::all($tid)[$scope . '|' . $ref][$ev] ?? false;
                TemplateMap::setCell($tid, $scope, $ref, $ev, $val);
                $after = TemplateMap::all($tid)[$scope . '|' . $ref][$ev] ?? false;
                $n += $before !== $after ? 1 : 0;
            }
        }
        if ($n) {
            Audit::log('tickets.template_map_saved', "Ποιο πρότυπο email φεύγει: {$n} αλλαγές", null, null, ['rows' => array_keys((array) input('cells', []))]);
        }
        Session::toast('success', $n ? "Αποθηκεύτηκαν {$n} αλλαγές." : 'Καμία αλλαγή.');
        redirect('/settings/tickets/template-map' . (input('test') ? '?test=' . rawurlencode((string) input('test')) : '') . '#' . preg_replace('/[^a-z_]/', '', (string) input('anchor', 'matrix')));
    }

    /** Έγκυρες γραμμές: "scope|ref" => true */
    private function validRows(int $tid): array
    {
        $rows = ['default|' => true];
        foreach (TemplateMap::sets($tid) as $id => $_) {
            $rows['set|' . $id] = true;
        }
        foreach (['type' => 'types', 'category' => 'categories', 'priority' => 'priorities', 'department' => 'departments'] as $scope => $list) {
            foreach (Lists::get($list) as $id => $_) {
                $rows[$scope . '|' . $id] = true;
            }
        }
        foreach (Lists::CHANNELS as $k => $_) {
            $rows['channel|' . $k] = true;
        }
        foreach (db()->all('SELECT id FROM ticket_mailboxes WHERE tenant_id = ?', [$tid]) as $b) {
            $rows['mailbox|' . $b['id']] = true;
        }
        return $rows;
    }

    /** Σειρά επιπέδων: move=scope&dir=up|down ή reset=1 */
    public function saveOrder(): void
    {
        $this->guard();
        $tid = $this->tid();
        $order = TemplateMap::order($tid);
        if (input('reset') === '1') {
            $order = TemplateMap::DEFAULT_ORDER;
        } else {
            $i = array_search((string) input('move'), $order, true);
            $j = $i === false ? false : $i + (input('dir') === 'up' ? -1 : 1);
            if ($i !== false && isset($order[$j])) {
                [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            }
        }
        Setup::set('template_order', implode(',', $order), $tid);
        TemplateMap::flush();
        Audit::log('tickets.template_map_saved', 'Σειρά επιλογής προτύπου email: ' . implode(' → ', array_map(static fn ($s) => TemplateMap::SCOPES[$s][0], $order)));
        redirect('/settings/tickets/template-map#order');
    }

    public function saveSet(): void
    {
        $this->guard();
        $tid = $this->tid();
        $data = $this->validate(['name' => 'required|max:120', 'description' => 'nullable|max:255']);
        $id = (int) input('id', 0);
        $name = trim($data['name']);
        if (db()->value('SELECT 1 FROM ticket_template_sets WHERE tenant_id = ? AND LOWER(name) = LOWER(?) AND id <> ?', [$tid, $name, $id])) {
            Session::toast('error', 'Υπάρχει ήδη σετ «' . $name . '».');
            redirect('/settings/tickets/template-map#sets');
        }
        $row = ['name' => $name, 'description' => trim((string) ($data['description'] ?? '')) ?: null];
        if ($id) {
            db()->update('ticket_template_sets', $row, 'id = ? AND tenant_id = ?', [$id, $tid]);
        } else {
            $id = (int) db()->insert('ticket_template_sets', $row + ['tenant_id' => $tid, 'created_at' => now()]);
        }
        TemplateMap::flush();
        Audit::log('tickets.template_set_saved', 'Σετ προτύπων email «' . $name . '»', 'ticket_template_set', $id);
        Session::toast('success', 'Το σετ αποθηκεύτηκε. Ορίστε τα πρότυπά του στη γραμμή του.');
        redirect('/settings/tickets/template-map#set-' . $id);
    }

    public function deleteSet(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $name = db()->value('SELECT name FROM ticket_template_sets WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404);
        $tickets = (int) db()->value('SELECT COUNT(*) FROM tickets WHERE tenant_id = ? AND email_set_id = ?', [$tid, (int) $id]);
        db()->query('UPDATE tickets SET email_set_id = NULL WHERE tenant_id = ? AND email_set_id = ?', [$tid, (int) $id]);
        db()->query("DELETE FROM ticket_template_map WHERE tenant_id = ? AND scope = 'set' AND ref = ?", [$tid, (string) (int) $id]);
        db()->query('DELETE FROM ticket_template_sets WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]);
        TemplateMap::flush();
        Audit::log('tickets.template_set_deleted', 'Διαγραφή σετ προτύπων email «' . $name . '»', 'ticket_template_set', (int) $id, ['tickets' => $tickets]);
        Session::toast('success', 'Το σετ διαγράφηκε' . ($tickets ? " και αφαιρέθηκε από {$tickets} tickets." : '.'));
        redirect('/settings/tickets/template-map#sets');
    }

    // ================================================================== στο ticket

    /** Σετ και πρότυπο ανά γεγονός για ένα ticket (tickets.manage) */
    public function ticketSave(string $id): void
    {
        $this->authorize('tickets.manage');
        $t = Tickets::find((int) $id) ?? abort(404);
        $tid = (int) $t['tenant_id'];
        $set = (string) input('email_set_id', '');
        $setId = ctype_digit($set) && isset(TemplateMap::sets($tid)[(int) $set]) ? (int) $set : null;
        $ov = [];
        foreach (TemplateMap::TICKET_EVENTS as $ev) {
            $v = (string) (input('tpl', [])[$ev] ?? '');
            if ($v === 'none') {
                $ov[$ev] = 0;
            } elseif (ctype_digit($v) && (TemplateMap::templates($tid)[(int) $v]['key'] ?? null) === $ev) {
                $ov[$ev] = (int) $v;
            }
        }
        $changed = TemplateMap::applyToTicket($t, $ov, $setId, $this->userId());
        Session::toast('success', $changed ? 'Τα πρότυπα email του ticket αποθηκεύτηκαν.' : 'Καμία αλλαγή.');
        redirect('/tickets/' . (int) $t['id'] . '#tk-email-tpl');
    }

    /** Προεπισκόπηση του email που θα έφευγε για ένα γεγονός του ticket */
    public function ticketPreview(string $id, string $event): void
    {
        $t = Tickets::find((int) $id) ?? abort(404);
        if (!in_array($event, TemplateMap::TICKET_EVENTS, true)) {
            abort(404);
        }
        self::emailPage(Templates::compose($event, $t, ['csat.link' => '#']));
    }

    /** Σελίδα με το email (ή εξήγηση ότι δεν στέλνεται), για iframe με sandbox: χωρίς scripts */
    private static function emailPage(array $c): never
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: sandbox; default-src 'none'; img-src https: data:; style-src 'unsafe-inline'");
        header('X-Content-Type-Options: nosniff');
        if (!$c['send']) {
            echo '<!doctype html><meta charset="utf-8"><body style="font:14px system-ui,sans-serif;color:#64748b;margin:24px">Δεν στέλνεται email για αυτό το γεγονός (' . e((string) $c['label']) . ': «Κανένα email»).</body>';
            exit;
        }
        $full = (string) $c['full'];
        echo str_starts_with(ltrim($full), '<!') ? $full : '<!doctype html><meta charset="utf-8"><title>' . e((string) $c['subject']) . '</title><body style="margin:16px;background:#fff">' . $full . '</body>';
        exit;
    }
}

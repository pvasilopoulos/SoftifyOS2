<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Session;
use App\Tickets\Automation;
use App\Tickets\Rules;
use App\Tickets\Setup;

/**
 * Ρυθμίσεις tickets: κανόνες αυτοματισμού (Πότε / Αν / Τότε), πρότυπα, δοκιμή σε ticket, ιστορικό εκτελέσεων.
 */
final class TicketRulesController extends CrmController
{
    private function guard(): void
    {
        $this->authorize('tickets.settings');
        Setup::ensure($this->tid());
    }

    private function find(string $id): array
    {
        return db()->first('SELECT * FROM ticket_rules WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]) ?? abort(404);
    }

    public function index(): void
    {
        $this->guard();
        $tid = $this->tid();
        $rules = db()->all('SELECT * FROM ticket_rules WHERE tenant_id = ? ORDER BY sort, id', [$tid]);
        $runs24 = [];
        foreach (db()->all("SELECT rule_id, COUNT(*) n, SUM(status = 'error') err FROM ticket_rule_runs WHERE tenant_id = ? AND created_at >= ? GROUP BY rule_id", [$tid, date('Y-m-d H:i:s', time() - 86400)]) as $r) {
            $runs24[(int) $r['rule_id']] = [(int) $r['n'], (int) $r['err']];
        }
        view('tickets/settings/rules', [
            'section' => 'rules', 'title' => 'Αυτοματισμοί', 'rules' => $rules, 'runs24' => $runs24,
            'schema' => Rules::ruleSchema($tid), 'templates' => Automation::templates(), 'openId' => (int) input('open', 0),
        ]);
    }

    /** Καθαρισμός της φόρμας κανόνα. $fail: για αποθήκευση (σφάλματα επικύρωσης)· χωρίς: για δοκιμή. */
    private function fromInput(bool $fail = true): array
    {
        $event = (string) input('event', 'created');
        if (!isset(Rules::EVENTS[$event])) {
            $fail ? $this->failWith('event', 'Επιλέξτε πότε τρέχει ο κανόνας.') : $event = 'created';
        }
        $raw = json_decode((string) input('trigger_opts', '{}'), true) ?: [];
        $opts = [];
        foreach (Rules::TRIGGER_OPTS[$event] ?? [] as $k => [, $min, $max, $def]) {
            $opts[$k] = max($min, min($max, (int) ($raw[$k] ?? $def)));
        }
        if ($event === 'field_changed') {
            $field = (string) ($raw['field'] ?? '');
            $known = isset(Rules::CHANGED[$field]) || (str_starts_with($field, 'cf:') && Rules::fieldDef($field));
            if (!$known && $fail) {
                $this->failWith('event', 'Επιλέξτε ποιο πεδίο αλλάζει.');
            }
            $opts = ['field' => $field, 'from' => mb_substr(trim((string) ($raw['from'] ?? '')), 0, 60), 'to' => mb_substr(trim((string) ($raw['to'] ?? '')), 0, 60)];
        }
        $tree = Rules::cleanTree((string) input('conditions', '{}'));
        $actions = Rules::cleanActions((string) input('actions', '[]'));
        if ($fail && !$actions) {
            $this->failWith('actions', 'Προσθέστε τουλάχιστον μία ενέργεια.');
        }
        if ($fail && $event === 'updated' && !$tree['groups']) {
            $this->failWith('conditions', 'Οι κανόνες «Ενημέρωση ticket» χρειάζονται τουλάχιστον μία συνθήκη (π.χ. «Άλλαξε το πεδίο»), ώστε να μην τρέχουν σε κάθε αλλαγή. Για συγκεκριμένο πεδίο προτιμήστε το «Αλλαγή πεδίου».');
        }
        return ['event' => $event, 'trigger_opts' => $opts, 'conditions' => $tree, 'actions' => $actions, 'match_all' => 1];
    }

    public function save(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $r = (int) $id ? $this->find($id) : null;
        $data = $this->validate(['name' => 'required|max:120', 'description' => 'nullable|max:255']);
        $f = $this->fromInput();
        $row = [
            'name' => $data['name'], 'description' => ($data['description'] ?? '') !== '' ? $data['description'] : null,
            'event' => $f['event'], 'trigger_opts' => $f['trigger_opts'] ? json_encode($f['trigger_opts'], JSON_UNESCAPED_UNICODE) : null,
            'match_all' => 1, 'conditions' => json_encode($f['conditions'], JSON_UNESCAPED_UNICODE), 'actions' => json_encode($f['actions'], JSON_UNESCAPED_UNICODE),
            'stop' => input('stop') === '1' ? 1 : 0, 'active' => input('active') === '1' ? 1 : 0, 'updated_at' => now(), 'updated_by' => Auth::id(),
        ];
        if ($r) {
            db()->update('ticket_rules', $row, 'id = ?', [$r['id']]);
        } else {
            $row += ['tenant_id' => $tid, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_rules WHERE tenant_id = ?', [$tid]), 'created_at' => now()];
            db()->insert('ticket_rules', $row);
        }
        Audit::log($r ? 'tickets.rule_updated' : 'tickets.rule_created', ($r ? 'Αλλαγή' : 'Νέος') . " αυτοματισμός «{$row['name']}»");
        Session::toast('success', 'Ο αυτοματισμός αποθηκεύτηκε.');
        redirect('/settings/tickets/rules');
    }

    public function delete(string $id): void
    {
        $this->guard();
        $r = $this->find($id);
        db()->query('DELETE FROM ticket_rules WHERE id = ?', [$r['id']]);
        db()->query('DELETE FROM ticket_rule_fired WHERE rule_id = ?', [$r['id']]);
        Audit::log('tickets.rule_deleted', "Διαγραφή αυτοματισμού «{$r['name']}»");
        Session::toast('success', 'Ο αυτοματισμός διαγράφηκε. Το ιστορικό εκτελέσεών του κρατιέται 90 ημέρες.');
        redirect('/settings/tickets/rules');
    }

    public function toggle(string $id): void
    {
        $this->guard();
        $r = $this->find($id);
        $on = (int) !$r['active'];
        db()->update('ticket_rules', ['active' => $on, 'updated_at' => now(), 'updated_by' => Auth::id()], 'id = ?', [$r['id']]);
        Audit::log('tickets.rule_updated', ($on ? 'Ενεργοποίηση' : 'Απενεργοποίηση') . " αυτοματισμού «{$r['name']}»");
        json(['ok' => true, 'active' => $on, 'message' => $on ? 'Ο αυτοματισμός ενεργοποιήθηκε.' : 'Ο αυτοματισμός απενεργοποιήθηκε.']);
    }

    /** Αντίγραφο (ανενεργό), αμέσως μετά το αρχικό */
    public function duplicate(string $id): void
    {
        $this->guard();
        $r = $this->find($id);
        db()->query('UPDATE ticket_rules SET sort = sort + 1 WHERE tenant_id = ? AND sort > ?', [$r['tenant_id'], $r['sort']]);
        $new = db()->insert('ticket_rules', [
            'tenant_id' => $r['tenant_id'], 'name' => mb_substr($r['name'] . ' (αντίγραφο)', 0, 120), 'description' => $r['description'], 'event' => $r['event'],
            'trigger_opts' => $r['trigger_opts'], 'match_all' => $r['match_all'], 'conditions' => $r['conditions'], 'actions' => $r['actions'], 'stop' => $r['stop'],
            'sort' => (int) $r['sort'] + 1, 'active' => 0, 'created_at' => now(), 'updated_at' => now(), 'updated_by' => Auth::id(),
        ]);
        Audit::log('tickets.rule_created', "Αντίγραφο αυτοματισμού «{$r['name']}»");
        Session::toast('success', 'Δημιουργήθηκε ανενεργό αντίγραφο.');
        redirect('/settings/tickets/rules?open=' . $new);
    }

    /** Νέος (ανενεργός) κανόνας από έτοιμο πρότυπο */
    public function fromTemplate(): void
    {
        $this->guard();
        $tid = $this->tid();
        $tpl = Automation::templates()[(string) input('template')] ?? abort(404);
        $new = db()->insert('ticket_rules', [
            'tenant_id' => $tid, 'name' => $tpl['name'], 'event' => $tpl['event'],
            'trigger_opts' => isset($tpl['trigger_opts']) ? json_encode($tpl['trigger_opts']) : null, 'match_all' => 1,
            'conditions' => json_encode(Rules::cleanTree($tpl['conditions']), JSON_UNESCAPED_UNICODE), 'actions' => json_encode(Rules::cleanActions($tpl['actions']), JSON_UNESCAPED_UNICODE),
            'stop' => 0, 'active' => 0, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_rules WHERE tenant_id = ?', [$tid]),
            'created_at' => now(), 'updated_at' => now(), 'updated_by' => Auth::id(),
        ]);
        Audit::log('tickets.rule_created', "Νέος αυτοματισμός από πρότυπο «{$tpl['name']}»");
        Session::toast('success', 'Ο αυτοματισμός δημιουργήθηκε ανενεργός: ελέγξτε τον, δοκιμάστε τον και ενεργοποιήστε τον.');
        redirect('/settings/tickets/rules?open=' . $new);
    }

    public function sort(): void
    {
        $this->guard();
        $i = 0;
        foreach (array_map('intval', (array) input('ids', [])) as $rid) {
            db()->query('UPDATE ticket_rules SET sort = ? WHERE id = ? AND tenant_id = ?', [++$i, $rid, $this->tid()]);
        }
        json(['ok' => true]);
    }

    /** Δοκιμή του κανόνα της φόρμας σε υπάρχον ticket (αριθμός ή id): δεν αλλάζει τίποτα */
    public function test(): void
    {
        $this->guard();
        $tid = $this->tid();
        $q = trim((string) input('ticket', ''));
        $t = $q === '' ? null : db()->first('SELECT * FROM tickets WHERE tenant_id = ? AND (number = ? OR id = ?) LIMIT 1', [$tid, $q, ctype_digit($q) ? (int) $q : 0]);
        if (!$t) {
            json(['ok' => false, 'message' => 'Δεν βρέθηκε ticket με αυτόν τον αριθμό.'], 404);
        }
        json(['ok' => true] + Automation::dryRun($this->fromInput(false), $t));
    }

    /** Ιστορικό εκτελέσεων (όλων ή ενός κανόνα) */
    public function history(): void
    {
        $this->guard();
        $tid = $this->tid();
        $rule = (int) input('rule', 0);
        $status = (string) input('status', '');
        $w = 'r.tenant_id = ?';
        $p = [$tid];
        if ($rule) {
            $w .= ' AND r.rule_id = ?';
            $p[] = $rule;
        }
        if (isset(Automation::STATUSES[$status])) {
            $w .= ' AND r.status = ?';
            $p[] = $status;
        }
        $runs = db()->all("SELECT r.*, ru.name AS rule_name, t.number, t.subject FROM ticket_rule_runs r
            LEFT JOIN ticket_rules ru ON ru.id = r.rule_id LEFT JOIN tickets t ON t.id = r.ticket_id
            WHERE {$w} ORDER BY r.id DESC LIMIT 200", $p);
        view('tickets/settings/rules_history', [
            'section' => 'rules', 'title' => 'Ιστορικό αυτοματισμών', 'runs' => $runs, 'rule' => $rule, 'status' => $status,
            'rules' => db()->all('SELECT id, name FROM ticket_rules WHERE tenant_id = ? ORDER BY sort, id', [$tid]),
        ]);
    }

    private function failWith(string $field, string $message): never
    {
        Session::flash('_errors', [$field => $message]);
        Session::flash('_old', $_POST);
        Session::toast('error', strip_tags($message));
        back();
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Tickets\EmailLayouts;
use App\Tickets\Mailboxes;
use App\Tickets\Mime;
use App\Tickets\Outbound;
use App\Tickets\Setup;
use App\Tickets\Tickets;
use App\Tickets\Vars;
use RuntimeException;
use Throwable;

/**
 * Σχεδίαση email (Email builder) στις ρυθμίσεις tickets: πλαίσια email με blocks, θέμα, brand kit, εκδόσεις (με σύγκριση),
 * αποθηκευμένα τμήματα, έλεγχοι ποιότητας, προεπισκόπηση με πραγματικό ticket, εξαγωγή / εισαγωγή, δοκιμαστική αποστολή,
 * καθώς και η λίστα μεταβλητών (JSON) για τον builder, τα πρότυπα και τα macros.
 */
final class EmailDesignController extends CrmController
{
    private function guard(): void
    {
        $this->authorize('tickets.settings');
    }

    public function index(): void
    {
        $this->guard();
        $tid = $this->tid();
        $usage = EmailLayouts::usage($tid);
        $layouts = EmailLayouts::all($tid);
        // Μικρογραφία: η σειρά των blocks (χωρίς HTML) για το σχέδιο της κάρτας
        foreach ($layouts as &$l) {
            $l['_blocks'] = array_column(json_decode((string) $l['blocks'], true) ?: [], 'type');
            $l['_theme'] = EmailLayouts::normalizeTheme(json_decode((string) $l['theme'], true) ?: []);
            $l['_usage'] = $usage[(int) $l['id']] ?? ['default' => false, 'mailboxes' => [], 'templates' => []];
        }
        unset($l);
        view('tickets/settings/design', ['section' => 'design', 'title' => 'Σχεδίαση email', 'layouts' => $layouts, 'presets' => EmailLayouts::presets(),
            'kit' => EmailLayouts::kit($tid), 'fonts' => EmailLayouts::FONTS]);
    }

    /** Νέο πλαίσιο από έτοιμο (ή κενό), με όνομα της επιλογής του χρήστη */
    public function create(): void
    {
        $this->guard();
        $tid = $this->tid();
        $key = (string) input('preset', 'classic');
        $p = EmailLayouts::presets()[$key] ?? EmailLayouts::presets()['classic'];
        $name = trim((string) input('name', '')) ?: $p[0];
        $id = EmailLayouts::save($tid, null, $name, $p[2], $p[3], $this->userId(), ['description' => (string) input('description', ''), 'category' => (string) input('category', '')]);
        $l = EmailLayouts::find($id, $tid);
        Audit::log('tickets.layout_created', "Νέο πλαίσιο email «{$l['name']}»", 'ticket_email_layout', $id);
        if ($l['name'] !== mb_substr($name, 0, 120)) {
            Session::toast('info', "Υπήρχε ήδη πλαίσιο «{$name}»· το νέο ονομάστηκε «{$l['name']}».");
        }
        redirect('/settings/tickets/design/' . $id);
    }

    public function edit(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        [, $ctx] = EmailLayouts::sampleContext($tid, $this->userId());
        $usage = EmailLayouts::usage($tid)[(int) $l['id']] ?? ['default' => false, 'mailboxes' => [], 'templates' => []];
        view('tickets/settings/design_edit', ['section' => 'design', 'title' => 'Σχεδίαση email · ' . $l['name'], 'layout' => $l,
            'versions' => EmailLayouts::versions((int) $l['id'], $tid), 'vars' => Vars::client($tid, $ctx), 'usage' => $usage,
            'kit' => EmailLayouts::kit($tid), 'snippets' => EmailLayouts::snippets($tid), 'images' => EmailLayouts::images($tid),
            'categories' => self::categories($tid)]);
    }

    /** Αποθήκευση (JSON: name, description, category, blocks, theme) */
    public function save(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        $p = $this->payload();
        $meta = array_intersect_key($p, ['description' => 1, 'category' => 1]);
        try {
            EmailLayouts::save($tid, (int) $l['id'], (string) ($p['name'] ?? ''), (array) ($p['blocks'] ?? []), (array) ($p['theme'] ?? []), $this->userId(), $meta);
        } catch (Throwable $e) {
            json(['error' => $e->getMessage()], 422);
        }
        $n = EmailLayouts::find((int) $l['id'], $tid);
        if ((int) $n['version'] !== (int) $l['version']) {
            Audit::log('tickets.layout_saved', "Πλαίσιο email «{$n['name']}» (έκδοση {$n['version']})", 'ticket_email_layout', (int) $l['id']);
        }
        json(['ok' => true, 'version' => (int) $n['version'], 'name' => $n['name'], 'versions' => EmailLayouts::versions((int) $l['id'], $tid)]);
    }

    /** Μετονομασία (από τη λίστα ή τον editor) χωρίς νέα έκδοση· JSON */
    public function rename(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        try {
            $n = EmailLayouts::rename((int) $l['id'], $tid, (string) input('name', ''),
                input('description') !== null ? (string) input('description') : null, input('category') !== null ? (string) input('category') : null);
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        if ($n['name'] !== $l['name']) {
            Audit::log('tickets.layout_saved', "Μετονομασία πλαισίου email «{$l['name']}» → «{$n['name']}»", 'ticket_email_layout', (int) $l['id']);
        }
        json(['ok' => true, 'name' => $n['name'], 'description' => $n['description'], 'category' => $n['category']]);
    }

    /** Έλεγχος ονόματος καθώς γράφει ο χρήστης */
    public function nameCheck(): void
    {
        $this->guard();
        $name = trim((string) input('name', ''));
        json(['ok' => true, 'taken' => $name !== '' && EmailLayouts::nameTaken($this->tid(), $name, (int) input('id', 0) ?: null)]);
    }

    /** Προεπισκόπηση (δείγμα ή πραγματικό ticket) + έλεγχοι ποιότητας — χωρίς αποθήκευση */
    public function preview(): void
    {
        $this->guard();
        $tid = $this->tid();
        $p = $this->payload();
        $ticketId = (int) ($p['ticket_id'] ?? 0) ?: null;
        if ($ticketId) {
            $t = db()->first('SELECT * FROM tickets WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$ticketId, $tid]);
            if (!$t || !Tickets::canSee($t)) {
                json(['error' => 'Το ticket δεν βρέθηκε.'], 404);
            }
        }
        [, $ctx, $body] = EmailLayouts::sampleContext($tid, $this->userId(), $ticketId);
        $unknown = [];
        EmailLayouts::$preview = true;
        $ctx = $ctx->with(['reply.signature' => $ctx->get('reply.signature')], ['reply.signature' => 'html']);
        $blocks = (array) ($p['blocks'] ?? []);
        $theme = (array) ($p['theme'] ?? []);
        $html = EmailLayouts::render($blocks, $theme, $ctx->with(['reply.body' => $body], ['reply.body' => 'html']), 'Δείγμα email', !empty($p['dark']), $unknown);
        // το μέγεθος μετριέται χωρίς τις ενδείξεις της προεπισκόπησης
        EmailLayouts::$preview = false;
        $real = [];
        $sent = EmailLayouts::render($blocks, $theme, $ctx->with(['reply.body' => $body], ['reply.body' => 'html']), 'Δείγμα email', false, $real);
        json(['ok' => true, 'html' => $html, 'unknown' => array_values(array_unique($unknown)), 'size' => strlen($sent),
            'issues' => EmailLayouts::issues($blocks, $theme, $sent, $unknown, $tid)]);
    }

    /** Μία έκδοση (για σύγκριση) */
    public function version(string $id, string $vid): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        $v = EmailLayouts::version((int) $l['id'], (int) $vid, $tid) ?? abort(404);
        json(['ok' => true, 'version' => $v]);
    }

    /** Εξαγωγή σε αρχείο JSON (μόνο blocks και θέμα) */
    public function export(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $l['name']) ?: ''), '-');
        $slug = $l['id'] . (strlen($slug) >= 3 ? '-' . $slug : '');
        Audit::log('tickets.layout_exported', "Εξαγωγή πλαισίου email «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="email-layout-' . strtolower($slug) . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(EmailLayouts::export($l), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Εισαγωγή αρχείου JSON → νέο πλαίσιο */
    public function import(): void
    {
        $this->guard();
        $tid = $this->tid();
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            Session::toast('error', 'Επιλέξτε ένα αρχείο JSON.');
            redirect('/settings/tickets/design');
        }
        try {
            $id = EmailLayouts::import($tid, (string) file_get_contents($f['tmp_name'], false, null, 0, 600000), $this->userId());
        } catch (RuntimeException $e) {
            Session::toast('error', $e->getMessage());
            redirect('/settings/tickets/design');
        }
        $l = EmailLayouts::find($id, $tid);
        Audit::log('tickets.layout_created', "Εισαγωγή πλαισίου email «{$l['name']}»", 'ticket_email_layout', $id);
        Session::toast('success', "Το πλαίσιο «{$l['name']}» εισήχθη.");
        redirect('/settings/tickets/design/' . $id);
    }

    /** Brand kit: χρώμα, λογότυπο και γραμματοσειρά που κληρονομούν όλα τα πλαίσια */
    public function kit(): void
    {
        $this->guard();
        $tid = $this->tid();
        $k = EmailLayouts::setKit($tid, ['brand' => (string) input('brand', ''), 'logo' => (string) input('logo', ''), 'font' => (string) input('font', '')]);
        Audit::log('tickets.layout_kit', 'Brand kit των email', 'ticket_email_layout', null);
        if (input('_json')) {
            json(['ok' => true, 'kit' => $k]);
        }
        Session::toast('success', 'Το brand kit αποθηκεύτηκε· ισχύει σε όσα πλαίσια δεν ορίζουν δικά τους.');
        redirect('/settings/tickets/design');
    }

    /** Αποθηκευμένα τμήματα: νέο (JSON: name, blocks) ή διαγραφή (snippet_id + delete) */
    public function snippet(): void
    {
        $this->guard();
        $tid = $this->tid();
        $p = $this->payload();
        try {
            if (!empty($p['delete'])) {
                EmailLayouts::deleteSnippet((int) $p['delete'], $tid);
            } else {
                EmailLayouts::saveSnippet($tid, (string) ($p['name'] ?? ''), (array) ($p['blocks'] ?? []), $this->userId());
            }
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true, 'snippets' => EmailLayouts::snippets($tid)]);
    }

    /** Δοκιμαστική αποστολή στο email του χρήστη (από το mailbox του προεπιλεγμένου τμήματος ή όπου χρησιμοποιείται) */
    public function test(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        $me = (string) db()->value('SELECT email FROM users WHERE id = ?', [$this->userId()]);
        if (!filter_var($me, FILTER_VALIDATE_EMAIL)) {
            json(['error' => 'Ο λογαριασμός σας δεν έχει έγκυρο email.'], 422);
        }
        [$t, $ctx, $body] = EmailLayouts::sampleContext($tid, $this->userId());
        $box = db()->first('SELECT * FROM ticket_mailboxes WHERE tenant_id = ? AND layout_id = ? AND active = 1 ORDER BY id LIMIT 1', [$tid, $l['id']]);
        $pseudo = ['tenant_id' => $tid, 'mailbox_id' => $box['id'] ?? null, 'department_id' => $box ? null : ((int) Setup::get('default_department', $tid) ?: null)];
        $box ??= Mailboxes::forTicket($pseudo);
        $subject = '[Δοκιμή] ' . $l['name'] . ' · ' . $t['subject'];
        $html = EmailLayouts::wrap($l, $body, $ctx, $subject);
        try {
            $from = Mailboxes::fromFor($pseudo, $box);
            Outbound::send($box, [
                'from' => $from, 'to' => [$me], 'cc' => [], 'bcc' => [], 'subject' => $subject, 'html' => $html, 'text' => EmailLayouts::toText($html),
                'message_id' => Mime::newId(substr((string) strrchr($from[0], '@'), 1) ?: 'localhost', 'tkl' . $l['id']), 'in_reply_to' => null, 'references' => [],
                'reply_to' => $box['address'] ?? null, 'attachments' => [], 'auto' => true, 'reply_to_external' => null,
            ], $tid);
        } catch (Throwable $e) {
            json(['error' => 'Δεν στάλθηκε: ' . $e->getMessage()], 422);
        }
        Audit::log('tickets.layout_test', "Δοκιμαστική αποστολή πλαισίου email «{$l['name']}» στο {$me}", 'ticket_email_layout', (int) $l['id']);
        json(['ok' => true, 'message' => "Στάλθηκε στο {$me}" . ($box ? ' από το ' . $box['address'] : '') . '.']);
    }

    public function action(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        $uid = $this->userId();
        $isJson = (bool) input('_json');
        try {
            switch ((string) input('action')) {
                case 'default':
                    EmailLayouts::setDefault((int) $l['id'], $tid, true);
                    Audit::log('tickets.layout_default', "Προεπιλεγμένο πλαίσιο email: «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', "Το «{$l['name']}» είναι πλέον το πλαίσιο όλων των email των tickets.");
                    break;
                case 'undefault':
                    EmailLayouts::setDefault((int) $l['id'], $tid, false);
                    Audit::log('tickets.layout_default', 'Κανένα προεπιλεγμένο πλαίσιο email (απλά email)', 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', 'Τα email στέλνονται πλέον χωρίς πλαίσιο (εκτός από τα mailbox που έχουν δικό τους).');
                    break;
                case 'duplicate':
                    $new = EmailLayouts::duplicate((int) $l['id'], $tid, $uid);
                    Audit::log('tickets.layout_created', "Αντίγραφο του πλαισίου email «{$l['name']}»", 'ticket_email_layout', $new);
                    redirect('/settings/tickets/design/' . $new);
                case 'archive':
                case 'unarchive':
                    $on = input('action') === 'archive';
                    EmailLayouts::archive((int) $l['id'], $tid, $on);
                    Audit::log('tickets.layout_archived', ($on ? 'Αρχειοθέτηση' : 'Επαναφορά από το αρχείο') . " πλαισίου email «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', $on ? "Το «{$l['name']}» αρχειοθετήθηκε· όπου ήδη χρησιμοποιείται συνεχίζει κανονικά." : "Το «{$l['name']}» επανήλθε.");
                    break;
                case 'restore':
                    EmailLayouts::restore((int) $l['id'], (int) input('version_id'), $tid, $uid);
                    Audit::log('tickets.layout_saved', "Επαναφορά έκδοσης στο πλαίσιο email «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', 'Η έκδοση επανήλθε (αποθηκεύτηκε ως νέα έκδοση).');
                    redirect('/settings/tickets/design/' . $l['id']);
                case 'label':
                    EmailLayouts::labelVersion((int) $l['id'], (int) input('version_id'), $tid, (string) input('label', ''));
                    json(['ok' => true, 'versions' => EmailLayouts::versions((int) $l['id'], $tid)]);
                case 'delete':
                    EmailLayouts::delete((int) $l['id'], $tid);
                    Audit::log('tickets.layout_deleted', "Διαγραφή πλαισίου email «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', 'Το πλαίσιο διαγράφηκε.');
                    redirect('/settings/tickets/design');
                default:
                    abort(400);
            }
        } catch (RuntimeException $e) {
            if ($isJson) {
                json(['error' => $e->getMessage()], 422);
            }
            Session::toast('error', $e->getMessage());
        }
        back();
    }

    /** Λίστα μεταβλητών (για autocomplete σε builder, πρότυπα, macros), με δείγμα τιμής */
    public function vars(): void
    {
        $this->authorize('tickets.view');
        $tid = $this->tid();
        [, $ctx] = EmailLayouts::sampleContext($tid, $this->userId());
        json(['ok' => true, 'groups' => Vars::client($tid, $ctx)]);
    }

    /** Κατηγορίες που χρησιμοποιούνται ήδη (για προτάσεις) */
    private static function categories(int $tid): array
    {
        return array_column(db()->all('SELECT DISTINCT category FROM ticket_email_layouts WHERE tenant_id = ? AND category IS NOT NULL AND category <> \'\' ORDER BY category', [$tid]), 'category');
    }

    private function payload(): array
    {
        $p = json_decode((string) input('payload', ''), true);
        return is_array($p) ? $p : [];
    }
}

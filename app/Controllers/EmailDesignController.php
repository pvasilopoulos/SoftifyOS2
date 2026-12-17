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
use App\Tickets\Vars;
use Throwable;

/**
 * Σχεδίαση email (Email builder) στις ρυθμίσεις tickets: πλαίσια email με blocks, θέμα, εκδόσεις, προεπισκόπηση,
 * δοκιμαστική αποστολή, καθώς και η λίστα μεταβλητών (JSON) για τον builder, τα πρότυπα και τα macros.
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
        $usage = [];
        foreach (db()->all('SELECT layout_id, address FROM ticket_mailboxes WHERE tenant_id = ? AND layout_id IS NOT NULL', [$tid]) as $r) {
            $usage[(int) $r['layout_id']][] = $r['address'];
        }
        view('tickets/settings/design', ['section' => 'design', 'title' => 'Σχεδίαση email', 'layouts' => EmailLayouts::all($tid), 'presets' => EmailLayouts::presets(), 'usage' => $usage]);
    }

    /** Νέο πλαίσιο από έτοιμο (ή κενό) */
    public function create(): void
    {
        $this->guard();
        $tid = $this->tid();
        $key = (string) input('preset', 'classic');
        $p = EmailLayouts::presets()[$key] ?? EmailLayouts::presets()['classic'];
        $id = EmailLayouts::save($tid, null, $p[0], $p[2], $p[3], $this->userId());
        Audit::log('tickets.layout_created', "Νέο πλαίσιο email «{$p[0]}»", 'ticket_email_layout', $id);
        redirect('/settings/tickets/design/' . $id);
    }

    public function edit(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        [, $ctx] = EmailLayouts::sampleContext($tid, $this->userId());
        view('tickets/settings/design_edit', ['section' => 'design', 'title' => 'Σχεδίαση email · ' . $l['name'], 'layout' => $l,
            'versions' => EmailLayouts::versions((int) $l['id'], $tid), 'vars' => Vars::client($tid, $ctx),
            'boxes' => db()->all('SELECT address FROM ticket_mailboxes WHERE tenant_id = ? AND layout_id = ?', [$tid, $l['id']])]);
    }

    /** Αποθήκευση (JSON: name, blocks, theme) */
    public function save(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $l = EmailLayouts::find((int) $id, $tid) ?? abort(404);
        $p = $this->payload();
        try {
            EmailLayouts::save($tid, (int) $l['id'], (string) ($p['name'] ?? ''), (array) ($p['blocks'] ?? []), (array) ($p['theme'] ?? []), $this->userId());
        } catch (Throwable $e) {
            json(['error' => $e->getMessage()], 422);
        }
        $n = EmailLayouts::find((int) $l['id'], $tid);
        if ((int) $n['version'] !== (int) $l['version']) {
            Audit::log('tickets.layout_saved', "Πλαίσιο email «{$n['name']}» (έκδοση {$n['version']})", 'ticket_email_layout', (int) $l['id']);
        }
        json(['ok' => true, 'version' => (int) $n['version'], 'versions' => EmailLayouts::versions((int) $l['id'], $tid)]);
    }

    /** Προεπισκόπηση με δείγμα δεδομένων (το πιο πρόσφατο ticket) — χωρίς αποθήκευση */
    public function preview(): void
    {
        $this->guard();
        $tid = $this->tid();
        $p = $this->payload();
        [, $ctx, $body] = EmailLayouts::sampleContext($tid, $this->userId());
        $unknown = [];
        EmailLayouts::$preview = true;
        $ctx = $ctx->with(['reply.signature' => $ctx->get('reply.signature')], ['reply.signature' => 'html']);
        $html = EmailLayouts::render((array) ($p['blocks'] ?? []), (array) ($p['theme'] ?? []), $ctx->with(['reply.body' => $body], ['reply.body' => 'html']),
            'Δείγμα email', !empty($p['dark']), $unknown);
        json(['ok' => true, 'html' => $html, 'unknown' => $unknown]);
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
                case 'restore':
                    EmailLayouts::restore((int) $l['id'], (int) input('version_id'), $tid, $uid);
                    Audit::log('tickets.layout_saved', "Επαναφορά έκδοσης στο πλαίσιο email «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', 'Η έκδοση επανήλθε (αποθηκεύτηκε ως νέα έκδοση).');
                    redirect('/settings/tickets/design/' . $l['id']);
                case 'delete':
                    EmailLayouts::delete((int) $l['id'], $tid);
                    Audit::log('tickets.layout_deleted', "Διαγραφή πλαισίου email «{$l['name']}»", 'ticket_email_layout', (int) $l['id']);
                    Session::toast('success', 'Το πλαίσιο διαγράφηκε.');
                    redirect('/settings/tickets/design');
                default:
                    abort(400);
            }
        } catch (Throwable $e) {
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

    private function payload(): array
    {
        $p = json_decode((string) input('payload', ''), true);
        return is_array($p) ? $p : [];
    }
}

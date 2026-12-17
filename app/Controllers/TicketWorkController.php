<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Tickets\Approvals;
use App\Tickets\Checklist;
use App\Tickets\Fields;
use App\Tickets\Setup;
use App\Tickets\Tickets;
use App\Tickets\Time;
use App\Tickets\Workflow;
use RuntimeException;

/**
 * Ticket, φάσεις 4-5: τιμές πρόσθετων πεδίων, εγκρίσεις, checklist, χρόνος εργασίας (κλήσεις AJAX από τη σελίδα του ticket).
 */
final class TicketWorkController extends CrmController
{
    private function ticket(string $id): array
    {
        $this->authorize('tickets.view');
        $t = ctype_digit($id) ? Tickets::find((int) $id) : null;
        if (!$t) {
            json(['error' => 'Το ticket δεν βρέθηκε ή δεν έχετε πρόσβαση.'], 404);
        }
        return $t;
    }

    /** Ίδιος κανόνας με τα πεδία της σελίδας: διαχείριση, ή απάντηση σε δικό του / χωρίς υπεύθυνο */
    private function canEdit(array $t): bool
    {
        return can('tickets.manage') || (can('tickets.reply') && (!$t['assignee_id'] || \App\Tickets\Assignees::has($t, $this->userId())));
    }

    // ================================================================== πρόσθετα πεδία

    public function fields(string $id): void
    {
        $t = $this->ticket($id);
        if (!$this->canEdit($t)) {
            json(['error' => 'Δεν έχετε δικαίωμα αλλαγής πεδίων.'], 403);
        }
        $in = (array) input('cf', []);
        [$vals, $errors] = Fields::fromInput($t, $in);
        // μόνο όσα στάλθηκαν (τα checkbox / πολλαπλά που λείπουν από το αίτημα δεν μηδενίζονται)
        $vals = array_intersect_key($vals, $in + array_flip((array) input('cf_present', [])));
        if ($errors) {
            json(['error' => reset($errors), 'errors' => $errors], 422);
        }
        $changes = Fields::save($t, $vals, $this->userId());
        $values = Fields::values((int) $t['id']);
        $visible = [];
        foreach (Fields::forTicket($t, $values) as $row) {
            $visible[$row['f']['key']] = $row['visible'];
        }
        json(['ok' => true, 'changed' => array_keys($changes), 'visible' => $visible]);
    }

    // ================================================================== εγκρίσεις

    public function requestApproval(string $id): void
    {
        $t = $this->ticket($id);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα.'], 403);
        }
        $to = (int) input('to_status_id', 0);
        try {
            if ($to) {
                // ο εγκρίνων προκύπτει από τη ροή, όχι από τη φόρμα
                $rule = Workflow::transition(Workflow::rulesFor($t), $t['status_id'] ? (int) $t['status_id'] : null, $to);
                $approver = $rule && $rule['approval'] ? Workflow::approver($rule, $t) : null;
                if (!$approver) {
                    json(['error' => 'Η μετάβαση δεν χρειάζεται έγκριση ή δεν επιτρέπεται.'], 422);
                }
                if ($msg = Tickets::closeBlocker($t, ['status_id' => $to])) {
                    json(['error' => $msg], 422);
                }
                Approvals::request($t, $approver, $to, '', $this->userId(), (string) input('comment', ''));
            } else {
                $approver = (int) input('approver_id', 0);
                if ($approver === $this->userId()) {
                    json(['error' => 'Επιλέξτε άλλον χρήστη για την έγκριση.'], 422);
                }
                Approvals::request($t, $approver, null, (string) input('title', ''), $this->userId(), (string) input('comment', ''));
            }
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true]);
    }

    public function decideApproval(string $aid): void
    {
        $this->authorize('tickets.view');
        $a = ctype_digit($aid) ? Approvals::find((int) $aid, $this->tid()) : null;
        if (!$a || !Tickets::find((int) $a['ticket_id'])) {
            json(['error' => 'Το αίτημα δεν βρέθηκε.'], 404);
        }
        try {
            $warn = Approvals::decide($a, input('decision') === 'approve', $this->userId(), (string) input('comment', ''));
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true, 'warning' => $warn]);
    }

    public function cancelApproval(string $aid): void
    {
        $this->authorize('tickets.view');
        $a = ctype_digit($aid) ? Approvals::find((int) $aid, $this->tid()) : null;
        if (!$a || !Tickets::find((int) $a['ticket_id'])) {
            json(['error' => 'Το αίτημα δεν βρέθηκε.'], 404);
        }
        if ((int) $a['requested_by'] !== $this->userId() && !can('tickets.manage')) {
            json(['error' => 'Μόνο όποιος το ζήτησε ή διαχειριστής tickets μπορεί να το ακυρώσει.'], 403);
        }
        try {
            Approvals::cancel($a, $this->userId());
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true]);
    }

    // ================================================================== checklist

    public function addChecklist(string $id): void
    {
        $t = $this->ticket($id);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα.'], 403);
        }
        try {
            if ($tplId = (int) input('template_id', 0)) {
                $tpl = db()->first('SELECT * FROM ticket_checklist_templates WHERE id = ? AND tenant_id = ? AND active = 1', [$tplId, $this->tid()]);
                if (!$tpl) {
                    json(['error' => 'Το πρότυπο δεν βρέθηκε.'], 404);
                }
                $n = Checklist::apply($t, $tpl, $this->userId());
                json(['ok' => true, 'added' => $n]);
            }
            $assignee = (int) input('assignee_id', 0);
            Checklist::add($t, (string) input('title', ''), $assignee ?: null, (string) input('due_at', '') ?: null, $this->userId());
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true, 'added' => 1]);
    }

    private function item(string $cid): array
    {
        $this->authorize('tickets.view');
        $c = ctype_digit($cid) ? Checklist::find((int) $cid, $this->tid()) : null;
        if (!$c || !Tickets::find((int) $c['ticket_id'])) {
            json(['error' => 'Το βήμα δεν βρέθηκε.'], 404);
        }
        return $c;
    }

    public function toggleChecklist(string $cid): void
    {
        $c = $this->item($cid);
        if (!can('tickets.reply') && (int) $c['assignee_id'] !== $this->userId()) {
            json(['error' => 'Δεν έχετε δικαίωμα.'], 403);
        }
        $done = Checklist::toggle($c, $this->userId(), input('done') === null ? null : input('done') === '1');
        [$d, $n] = Checklist::progress((int) $c['ticket_id']);
        json(['ok' => true, 'done' => $done, 'progress' => [$d, $n]]);
    }

    public function deleteChecklist(string $cid): void
    {
        $c = $this->item($cid);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα.'], 403);
        }
        Checklist::remove($c);
        json(['ok' => true]);
    }

    public function sortChecklist(string $id): void
    {
        $t = $this->ticket($id);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα.'], 403);
        }
        Checklist::sort((int) $t['id'], (array) input('ids', []));
        json(['ok' => true]);
    }

    // ================================================================== χρόνος εργασίας

    public function logTime(string $id): void
    {
        $t = $this->ticket($id);
        if (!can('tickets.reply')) {
            json(['error' => 'Δεν έχετε δικαίωμα.'], 403);
        }
        if (Setup::get('time_tracking', $this->tid()) === 'off') {
            json(['error' => 'Η καταγραφή χρόνου είναι απενεργοποιημένη.'], 422);
        }
        $minutes = Time::parse((string) input('minutes', ''));
        $billable = input('billable');
        try {
            Time::log($t, $minutes, $this->userId(), [
                'note' => (string) input('note', ''), 'worked_on' => (string) input('worked_on', ''),
                'billable' => $billable === null ? null : $billable === '1',
            ]);
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 422);
        }
        json(['ok' => true]);
    }

    public function deleteTime(string $eid): void
    {
        $e = ctype_digit($eid) ? Time::find((int) $eid, $this->tid()) : null;
        if (!$e || !Tickets::find((int) $e['ticket_id'])) {
            json(['error' => 'Η καταγραφή δεν βρέθηκε.'], 404);
        }
        if ((int) $e['user_id'] !== $this->userId() && !can('tickets.manage')) {
            json(['error' => 'Μόνο όποιος την κατέγραψε (ή διαχειριστής) διαγράφει μια καταγραφή.'], 403);
        }
        try {
            Time::delete($e, $this->userId());
        } catch (RuntimeException $ex) {
            json(['error' => $ex->getMessage()], 422);
        }
        json(['ok' => true]);
    }
}

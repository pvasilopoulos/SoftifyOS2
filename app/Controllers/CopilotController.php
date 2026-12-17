<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Ai\Copilot;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Tenant;
use App\Crm\Events;
use App\Crm\Scope;
use App\Integrations\Claude;
use App\Integrations\Microsoft;
use App\Integrations\NotConnected;
use RuntimeException;

/** Ο βοηθός σε κάθε σελίδα (πάνελ «Ρώτα το SoftiAI») */
final class CopilotController extends Controller
{
    public function __construct()
    {
        if (!Claude::enabled()) {
            json(['ok' => false, 'error' => 'Το SoftiAI δεν είναι ενεργό. Ρυθμίσεις → SoftiAI.'], 503);
        }
    }

    /** POST /ai/copilot */
    public function ask(): void
    {
        $message = mb_substr(trim((string) input('message', '')), 0, 4000);
        if ($message === '') {
            json(['ok' => false, 'error' => 'Γράψτε μια ερώτηση.'], 422);
        }
        $context = [
            'path'        => mb_substr((string) input('path', ''), 0, 255),
            'title'       => mb_substr((string) input('page_title', ''), 0, 150),
            'entity_type' => in_array(input('entity_type'), ['company', 'contact', 'deal', 'branch', 'quote', 'invoice', 'activity', 'email'], true) ? input('entity_type') : null,
            'entity_id'   => null,
        ];
        $eid = (string) input('entity_id', '');
        if ($context['entity_type'] === 'email') {
            // Αναγνωριστικό Microsoft Graph (base64url)
            $context['entity_id'] = preg_match('/^[A-Za-z0-9_=+\-\/]{10,400}$/', $eid) ? $eid : null;
        } elseif (ctype_digit($eid)) {
            $context['entity_id'] = (int) $eid;
        }
        @set_time_limit(300);
        try {
            $out = Copilot::ask(((int) input('conversation_id', 0)) ?: null, $message, $context);
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 502);
        }
        Audit::log('ai.copilot', 'Ερώτηση στο SoftiAI', null, null, [
            'conversation' => $out['conversation_id'],
            'question'     => mb_strimwidth($message, 0, 300, '…'),
            'tools'        => array_values(array_unique(array_column($out['steps'], 'tool'))),
        ]);
        json(['ok' => true] + $out);
    }

    /** GET /ai/copilot/conversations */
    public function conversations(): void
    {
        json(['ok' => true, 'items' => db()->all(
            'SELECT id, title, updated_at FROM ai_conversations WHERE user_id = ? AND (tenant_id <=> ?) ORDER BY updated_at DESC LIMIT 20',
            [Auth::id(), Tenant::id()]
        )]);
    }

    /** GET /ai/copilot/{id} */
    public function show(string $id): void
    {
        try {
            $conv = Copilot::find((int) $id);
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 404);
        }
        json(['ok' => true, 'id' => (int) $conv['id'], 'title' => $conv['title'], 'messages' => Copilot::transcript($conv)]);
    }

    /** POST /ai/copilot/{id}/delete */
    public function destroy(string $id): void
    {
        db()->delete('ai_conversations', 'id = ? AND user_id = ?', [(int) $id, Auth::id()]);
        json(['ok' => true]);
    }

    /** POST /ai/copilot/{id}/proposal — αποδοχή ή απόρριψη πρότασης του AI */
    public function proposal(string $id): void
    {
        try {
            $conv = Copilot::find((int) $id);
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 404);
        }
        $proposals = json_decode((string) $conv['proposals'], true) ?: [];
        $pid = (string) input('proposal_id', '');
        $p = $proposals[$pid] ?? null;
        if (!$p || $p['status'] !== 'pending') {
            json(['ok' => false, 'error' => 'Η πρόταση δεν είναι πλέον διαθέσιμη.'], 409);
        }
        $result = ['ok' => true];
        $kind = $p['kind'] ?? 'activity';
        if (input('do') === 'accept' && in_array($kind, ['email', 'event'], true)) {
            try {
                [$p, $result] = $kind === 'email' ? $this->sendEmail($p) : $this->createEvent($p);
            } catch (NotConnected) {
                json(['ok' => false, 'error' => 'Ο λογαριασμός Microsoft 365 δεν είναι συνδεδεμένος. Συνδεθείτε από τη σελίδα Email.'], 409);
            } catch (RuntimeException $e) {
                json(['ok' => false, 'error' => $e->getMessage()], 502);
            }
        } elseif (input('do') === 'accept' && $kind === 'company_update') {
            [$p, $result] = $this->updateCompany($p);
        } elseif (input('do') === 'accept' && $kind === 'contact_update') {
            [$p, $result] = $this->updateContact($p);
        } elseif (input('do') === 'accept') {
            if (!can('crm.activities.create')) {
                json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα δημιουργίας δραστηριοτήτων.'], 403);
            }
            $tid = (int) Tenant::id();
            $links = [];
            foreach (['company_id' => 'crm_companies', 'contact_id' => 'crm_contacts', 'deal_id' => 'crm_deals'] as $k => $table) {
                if (!empty($p['links'][$k]['id'])) {
                    $row = db()->first("SELECT id, owner_id FROM {$table} WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [(int) $p['links'][$k]['id'], $tid]);
                    $links[$k] = $row && Scope::canSee($row['owner_id']) ? (int) $row['id'] : null;
                }
            }
            if (!empty($links['deal_id']) && empty($links['company_id'])) {
                $links['company_id'] = ((int) db()->value('SELECT company_id FROM crm_deals WHERE id = ?', [$links['deal_id']])) ?: null;
            }
            $isNote = $p['type'] === 'note';
            $row = [
                'tenant_id'   => $tid,
                'type'        => $p['type'],
                'subject'     => $p['subject'],
                'body'        => $p['body'] !== '' ? $p['body'] : null,
                'company_id'  => $links['company_id'] ?? null,
                'contact_id'  => $links['contact_id'] ?? null,
                'deal_id'     => $links['deal_id'] ?? null,
                'due_at'      => $isNote ? null : $p['due_at'],
                'priority'    => $p['priority'],
                'assigned_to' => Auth::id(),
                'done_at'     => $isNote ? now() : null,
                'created_by'  => Auth::id(),
                'created_at'  => now(),
            ];
            $aid = db()->insert('crm_activities', $row);
            Audit::log('crm.activity_created', ($isNote ? 'Σημείωση (πρόταση AI): ' : 'Δραστηριότητα (πρόταση AI): ') . $p['subject'], 'activity', $aid, ['via' => 'ai.copilot']);
            Events::emit('activity.created', 'activity', $aid, ['id' => $aid] + $row);
            $p['status'] = 'accepted';
            $p['activity_id'] = $aid;
            $result += ['message' => $isNote ? 'Η σημείωση αποθηκεύτηκε.' : 'Η δραστηριότητα δημιουργήθηκε.', 'url' => url('/crm/activities/' . $aid . '/edit')];
        } else {
            $p['status'] = 'dismissed';
            $result['message'] = 'Η πρόταση απορρίφθηκε.';
        }
        $proposals[$pid] = $p;
        db()->update('ai_conversations', ['proposals' => json_encode($proposals, JSON_UNESCAPED_UNICODE)], 'id = ?', [$conv['id']]);
        json($result);
    }

    /** Αποθήκευση της προτεινόμενης αλλαγής πελάτη, με τους ίδιους ελέγχους με τη φόρμα */
    private function updateCompany(array $p): array
    {
        if (!can('crm.companies.edit')) {
            json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα επεξεργασίας πελατών.'], 403);
        }
        $co = db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [(int) ($p['company']['id'] ?? 0), (int) Tenant::id()]);
        if (!$co || !Scope::canSee($co['owner_id'])) {
            json(['ok' => false, 'error' => 'Ο πελάτης δεν βρέθηκε ή δεν έχετε πρόσβαση.'], 404);
        }
        // Ξανά έλεγχος των τιμών, σε σχέση με τα τρέχοντα στοιχεία (μπορεί να άλλαξαν στο μεταξύ)
        $r = \App\Crm\CompanyUpdater::prepare($co, array_map(static fn ($c) => $c['to'] ?? '', (array) ($p['changes'] ?? [])));
        if ($r['errors']) {
            json(['ok' => false, 'error' => 'Μη έγκυρη τιμή: ' . reset($r['errors'])], 422);
        }
        $applied = \App\Crm\CompanyUpdater::apply($co, array_map(static fn ($c) => $c['to'], $r['changes']), 'ai.copilot');
        $p['status'] = 'accepted';
        $url = url('/crm/companies/' . (int) $co['id']);
        return [$p, ['ok' => true, 'message' => $applied ? 'Οι αλλαγές αποθηκεύτηκαν (' . count($applied) . ').' : 'Τα στοιχεία ήταν ήδη ενημερωμένα.', 'url' => $url]];
    }

    /** Αποθήκευση της προτεινόμενης αλλαγής επαφής, με τους ίδιους ελέγχους με τη φόρμα */
    private function updateContact(array $p): array
    {
        if (!can('crm.contacts.edit')) {
            json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα επεξεργασίας επαφών.'], 403);
        }
        $c = db()->first('SELECT * FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [(int) ($p['contact']['id'] ?? 0), (int) Tenant::id()]);
        if (!$c || !Scope::canSee($c['owner_id'])) {
            json(['ok' => false, 'error' => 'Η επαφή δεν βρέθηκε ή δεν έχετε πρόσβαση.'], 404);
        }
        $r = \App\Crm\ContactUpdater::prepare($c, array_map(static fn ($x) => $x['to'] ?? '', (array) ($p['changes'] ?? [])));
        if ($r['errors']) {
            json(['ok' => false, 'error' => 'Μη έγκυρη τιμή: ' . reset($r['errors'])], 422);
        }
        $applied = \App\Crm\ContactUpdater::apply($c, array_map(static fn ($x) => $x['to'], $r['changes']), 'ai.copilot');
        $p['status'] = 'accepted';
        return [$p, ['ok' => true, 'message' => $applied ? 'Οι αλλαγές αποθηκεύτηκαν (' . count($applied) . ').' : 'Τα στοιχεία ήταν ήδη ενημερωμένα.', 'url' => url('/crm/contacts/' . (int) $c['id'])]];
    }

    /** Αποστολή του προτεινόμενου email, με τις διορθώσεις του χρήστη από την κάρτα */
    private function sendEmail(array $p): array
    {
        $this->outlookGuard('m365.mail', 'αποστολής email');
        $list = static function (string $raw): array {
            $out = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', $raw) ?: []))));
            foreach ($out as $a) {
                if (!filter_var($a, FILTER_VALIDATE_EMAIL)) {
                    json(['ok' => false, 'error' => "Μη έγκυρη διεύθυνση email: {$a}"], 422);
                }
            }
            return array_slice($out, 0, 30);
        };
        $to = $list((string) input('to', implode(', ', $p['to'] ?? [])));
        $cc = $list((string) input('cc', implode(', ', $p['cc'] ?? [])));
        $subject = trim(mb_substr((string) input('subject', $p['subject'] ?? ''), 0, 255));
        $body = trim(mb_substr((string) input('body', $p['body'] ?? ''), 0, 20000));
        $reply = $p['reply']['id'] ?? null;
        if ($body === '') {
            json(['ok' => false, 'error' => 'Γράψτε το μήνυμα.'], 422);
        }
        if (!$reply && (!$to || $subject === '')) {
            json(['ok' => false, 'error' => 'Συμπληρώστε παραλήπτη και θέμα.'], 422);
        }
        $rcpt = static fn (array $l) => array_map(static fn ($a) => ['emailAddress' => ['address' => $a]], $l);
        $uid = (int) Auth::id();
        if ($reply) {
            $payload = ['comment' => $body];
            $message = array_filter(['subject' => $subject, 'toRecipients' => $to ? $rcpt($to) : null, 'ccRecipients' => $cc ? $rcpt($cc) : null]);
            if ($message) {
                $payload['message'] = $message;
            }
            Microsoft::graph($uid, 'POST', '/me/messages/' . rawurlencode((string) $reply) . '/' . (!empty($p['reply_all']) ? 'replyAll' : 'reply'), [], $payload);
        } else {
            Microsoft::graph($uid, 'POST', '/me/sendMail', [], [
                'message'         => ['subject' => $subject, 'body' => ['contentType' => 'Text', 'content' => $body], 'toRecipients' => $rcpt($to), 'ccRecipients' => $rcpt($cc)],
                'saveToSentItems' => true,
            ]);
        }
        Audit::log('m365.mail_sent', 'Αποστολή email μέσω Microsoft 365 (πρόταση SoftiAI): ' . $subject, 'user', $uid, [
            'to' => implode(', ', $to), 'cc' => implode(', ', $cc), 'mode' => $reply ? (!empty($p['reply_all']) ? 'replyAll' : 'reply') : 'new', 'via' => 'ai.copilot',
        ]);
        $p = array_merge($p, ['to' => $to, 'cc' => $cc, 'subject' => $subject, 'body' => $body, 'status' => 'accepted']);
        return [$p, ['ok' => true, 'message' => 'Το email στάλθηκε.', 'url' => url('/m365/mail?folder=sentitems')]];
    }

    /** Δημιουργία της προτεινόμενης συνάντησης στο ημερολόγιο Outlook */
    private function createEvent(array $p): array
    {
        $this->outlookGuard('m365.calendar', 'δημιουργίας συναντήσεων');
        $tz = date_default_timezone_get();
        $allDay = !empty($p['all_day']);
        $fmt = static fn (string $dt) => $allDay ? substr($dt, 0, 10) . 'T00:00:00' : date('Y-m-d\TH:i:s', strtotime($dt));
        $event = [
            'subject'   => (string) $p['subject'],
            'start'     => ['dateTime' => $fmt((string) $p['start']), 'timeZone' => $tz],
            'end'       => ['dateTime' => $fmt((string) $p['end']), 'timeZone' => $tz],
            'isAllDay'  => $allDay,
            'location'  => ['displayName' => (string) ($p['location'] ?? '')],
            'attendees' => array_map(static fn ($a) => ['emailAddress' => ['address' => $a], 'type' => 'required'], $p['attendees'] ?? []),
        ];
        if (($p['body'] ?? '') !== '') {
            $event['body'] = ['contentType' => 'Text', 'content' => (string) $p['body']];
        }
        if (!empty($p['teams'])) {
            $event['isOnlineMeeting'] = true;
            $event['onlineMeetingProvider'] = 'teamsForBusiness';
        }
        $uid = (int) Auth::id();
        Microsoft::graph($uid, 'POST', '/me/events', [], $event);
        Audit::log('m365.event_created', 'Νέα συνάντηση στο ημερολόγιο Outlook (πρόταση SoftiAI): ' . $event['subject'], 'user', $uid, [
            'start' => $p['start'], 'attendees' => implode(', ', $p['attendees'] ?? []), 'via' => 'ai.copilot',
        ]);
        $p['status'] = 'accepted';
        return [$p, ['ok' => true, 'message' => 'Η συνάντηση προστέθηκε στο ημερολόγιο Outlook.', 'url' => url('/m365/calendar?view=day&date=' . substr((string) $p['start'], 0, 10))]];
    }

    private function outlookGuard(string $perm, string $what): void
    {
        if (!can($perm)) {
            json(['ok' => false, 'error' => "Δεν έχετε δικαίωμα {$what}."], 403);
        }
        if (!Microsoft::connectorEnabled() || !Microsoft::connected(Microsoft::account((int) Auth::id()))) {
            json(['ok' => false, 'error' => 'Ο λογαριασμός Microsoft 365 δεν είναι συνδεδεμένος. Συνδεθείτε από τη σελίδα Email.'], 409);
        }
    }
}

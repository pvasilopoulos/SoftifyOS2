<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Crm\Events;
use App\Tickets\Ai;
use App\Tickets\Contracts;
use App\Tickets\Kb;
use App\Tickets\Lists;
use App\Tickets\Macros;
use App\Tickets\Sla;
use App\Tickets\Templates;
use App\Tickets\Tickets;
use RuntimeException;
use Throwable;

/**
 * Βοηθήματα της φόρμας «Νέο ticket» (AJAX): κάρτα πελάτη, πιθανά διπλότυπα, σχετικά άρθρα, νέα επαφή,
 * προεπισκόπηση email παραλαβής, macros και SoftiAI. Τίποτα δεν αλλάζει σε ticket από εδώ.
 */
final class TicketCreateController extends CrmController
{
    /** Πελάτης (κάρτα), ταίριασμα email, πιθανά διπλότυπα και σχετικά άρθρα */
    public function context(): void
    {
        $tid = $this->tid();
        $companyId = (int) input('company_id', 0) ?: null;
        $contactId = (int) input('contact_id', 0) ?: null;
        $email = mb_strtolower(trim((string) input('email', '')));
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        $out = ['match' => null, 'customer' => null, 'duplicates' => [], 'kb' => []];

        // Email αιτούντος → επαφή / πελάτης
        if ($email !== '' && !$contactId) {
            $c = db()->first("SELECT c.id, TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS name, c.company_id, co.name AS company_name
                FROM crm_contacts c LEFT JOIN crm_companies co ON co.id = c.company_id AND co.deleted_at IS NULL
                WHERE c.tenant_id = ? AND c.email = ? AND c.deleted_at IS NULL ORDER BY c.id LIMIT 1", [$tid, $email]);
            if ($c) {
                $out['match'] = ['contact' => ['id' => (int) $c['id'], 'name' => $c['name']], 'company' => $c['company_id'] && $c['company_name'] ? ['id' => (int) $c['company_id'], 'name' => $c['company_name']] : null];
            } elseif (!$companyId && ($co = db()->first('SELECT id, name FROM crm_companies WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL LIMIT 1', [$tid, $email]))) {
                $out['match'] = ['contact' => null, 'company' => ['id' => (int) $co['id'], 'name' => $co['name']]];
            }
        }
        if (!$companyId && $contactId) {
            $companyId = ((int) db()->value('SELECT company_id FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$contactId, $tid])) ?: null;
        }
        $companyId ??= isset($out['match']['company']['id']) ? (int) $out['match']['company']['id'] : null;

        [$vs, $vp] = Tickets::visibleSql('t');
        if ($companyId && ($co = db()->first('SELECT id, name, email, phone, mobile, city FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$companyId, $tid]))) {
            $open = db()->all("SELECT t.id, t.number, t.subject, t.priority_id, t.status_id, t.created_at, t.resolution_due, t.sla_breached FROM tickets t
                WHERE $vs AND t.company_id = ? AND t.status_category NOT IN ('solved','closed') AND t.deleted_at IS NULL ORDER BY t.id DESC LIMIT 6", array_merge($vp, [$companyId]));
            $openCount = (int) db()->value("SELECT COUNT(*) FROM tickets t WHERE $vs AND t.company_id = ? AND t.status_category NOT IN ('solved','closed') AND t.deleted_at IS NULL", array_merge($vp, [$companyId]));
            $year = (int) db()->value("SELECT COUNT(*) FROM tickets t WHERE $vs AND t.company_id = ? AND t.deleted_at IS NULL AND t.created_at >= ?", array_merge($vp, [$companyId, date('Y-m-d', strtotime('-365 days'))]));
            $contracts = [];
            foreach (Contracts::forCompany($tid, $companyId, true) as $k) {
                $u = Contracts::usage($k);
                $sla = $k['sla_policy_id'] ? (string) db()->value('SELECT name FROM ticket_sla_policies WHERE id = ? AND tenant_id = ?', [$k['sla_policy_id'], $tid]) : '';
                $contracts[] = ['id' => (int) $k['id'], 'name' => $k['name'], 'ends_on' => $k['ends_on'] ? format_date($k['ends_on'], 'd/m/Y') : null, 'sla' => $sla ?: null,
                    'hours' => $u['included'] > 0 ? ['included' => round($u['included'] / 60, 1), 'left' => round($u['left'] / 60, 1), 'percent' => $u['percent'], 'overage' => round($u['overage'] / 60, 1)] : null];
            }
            $policy = null;
            try {
                $p = Sla::policyFor(['tenant_id' => $tid, 'contract_id' => $contracts[0]['id'] ?? null, 'company_id' => $companyId, 'department_id' => (int) input('department_id', 0) ?: null,
                    'priority_id' => (int) input('priority_id', 0) ?: null, 'type_id' => (int) input('type_id', 0) ?: null, 'category_id' => (int) input('category_id', 0) ?: null,
                    'channel' => (string) input('channel', 'phone'), 'status_id' => Lists::defaultId('statuses'), 'tags' => null, 'subject' => '', 'requester_email' => $email ?: null, 'contact_id' => $contactId]);
                if ($p) {
                    $tg = Sla::targets($p, (int) input('priority_id', 0) ?: null);
                    $policy = ['name' => $p['name'], 'first' => $tg['first'] ? Sla::span($tg['first']) : null, 'resolve' => $tg['resolve'] ? Sla::span($tg['resolve']) : null];
                }
            } catch (Throwable) {
                $policy = null; // οι συνθήκες της πολιτικής χρειάζονται πεδία που δεν υπάρχουν ακόμα
            }
            $out['customer'] = [
                'id' => (int) $co['id'], 'name' => $co['name'], 'email' => $co['email'], 'phone' => $co['phone'] ?: $co['mobile'], 'city' => $co['city'],
                'url' => can('crm.companies.view') ? url('/crm/companies/' . $co['id']) : null,
                'open_count' => $openCount, 'year_count' => $year, 'sla' => $policy, 'contracts' => $contracts,
                'open' => array_map(static fn ($r) => ['number' => $r['number'], 'subject' => $r['subject'], 'url' => url(Tickets::url((int) $r['id'])),
                    'status' => Lists::name('statuses', $r['status_id'], ''), 'priority' => Lists::name('priorities', $r['priority_id'], ''),
                    'breached' => (bool) $r['sla_breached'], 'created' => format_date($r['created_at'])], $open),
            ];
        }

        // Πιθανά διπλότυπα: ανοιχτά tickets του ίδιου πελάτη / αιτούντος με κοινές λέξεις στο θέμα
        $subject = trim(mb_substr((string) input('subject', ''), 0, 255));
        $text = trim(mb_substr((string) input('text', ''), 0, 600));
        $words = Ai::keywords($subject . ' ' . $text);
        if ($words) {
            $score = [];
            $sp = [];
            foreach ($words as $w) {
                $score[] = '(t.subject LIKE ?)';
                $sp[] = '%' . addcslashes($w, '%_') . '%';
            }
            $who = [];
            $wp = [];
            if ($companyId) {
                $who[] = 't.company_id = ?';
                $wp[] = $companyId;
            }
            if ($contactId) {
                $who[] = 't.contact_id = ?';
                $wp[] = $contactId;
            }
            if ($email !== '') {
                $who[] = 't.requester_email = ?';
                $wp[] = $email;
            }
            // χωρίς πελάτη: μόνο πολύ κοντινά θέματα
            $min = $who ? 1 : min(2, count($words));
            $rows = db()->all('SELECT t.id, t.number, t.subject, t.status_id, t.created_at, t.company_id, (' . implode(' + ', $score) . ") AS score FROM tickets t
                WHERE $vs AND t.status_category NOT IN ('solved','closed') AND t.deleted_at IS NULL" . ($who ? ' AND (' . implode(' OR ', $who) . ')' : '') . "
                HAVING score >= ? ORDER BY score DESC, t.id DESC LIMIT 4", array_merge($sp, $vp, $wp, [$min]));
            foreach ($rows as $r) {
                $out['duplicates'][] = ['number' => $r['number'], 'subject' => $r['subject'], 'url' => url(Tickets::url((int) $r['id'])),
                    'status' => Lists::name('statuses', $r['status_id'], ''), 'created' => format_date($r['created_at']), 'same_customer' => (bool) $who];
            }
            foreach (Kb::search($tid, implode(' ', $words), 'staff', 4) as $a) {
                $out['kb'][] = ['id' => (int) $a['id'], 'title' => $a['title'], 'url' => url('/kb/' . $a['id']), 'internal' => ($a['visibility'] ?? '') === 'internal'];
            }
        }
        json(['ok' => true] + $out);
    }

    /** Νέα επαφή μέσα από τη φόρμα (αν υπάρχει ήδη με το ίδιο email, επιστρέφεται η υπάρχουσα) */
    public function contact(): void
    {
        if (!can('crm.contacts.create')) {
            json(['error' => 'Δεν έχετε δικαίωμα δημιουργίας επαφών.'], 403);
        }
        $tid = $this->tid();
        $first = trim(mb_substr((string) input('first_name', ''), 0, 100));
        $last = trim(mb_substr((string) input('last_name', ''), 0, 100));
        $email = mb_strtolower(trim((string) input('email', '')));
        $phone = trim(mb_substr((string) input('phone', ''), 0, 50));
        $companyId = (int) input('company_id', 0) ?: null;
        $errors = [];
        if ($first === '') {
            $errors['first_name'] = 'Συμπληρώστε το όνομα.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Μη έγκυρο email.';
        }
        if ($errors) {
            json(['errors' => $errors], 422);
        }
        if ($companyId && !db()->value('SELECT 1 FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$companyId, $tid])) {
            $companyId = null;
        }
        $company = $companyId ? (string) db()->value('SELECT name FROM crm_companies WHERE id = ?', [$companyId]) : null;
        if ($email !== '' && ($dup = db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name, company_id FROM crm_contacts WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL LIMIT 1", [$tid, $email]))) {
            $dupCompany = $dup['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND deleted_at IS NULL', [$dup['company_id']]) : null;
            json(['ok' => true, 'existing' => true, 'contact' => ['id' => (int) $dup['id'], 'name' => $dup['name'], 'email' => $email],
                'company' => $dupCompany ? ['id' => (int) $dupCompany['id'], 'name' => $dupCompany['name']] : null]);
        }
        $id = db()->insert('crm_contacts', [
            'tenant_id' => $tid, 'company_id' => $companyId, 'first_name' => $first, 'last_name' => $last, 'email' => $email ?: null, 'phone' => $phone ?: null,
            'owner_id' => $this->userId(), 'created_by' => $this->userId(), 'created_at' => now(),
        ]);
        $name = trim($first . ' ' . $last);
        Audit::log('crm.contact_created', "Νέα επαφή: {$name} (από νέο ticket)", 'contact', $id);
        try {
            Events::emit('contact.created', 'contact', $id, ['id' => $id, 'first_name' => $first, 'last_name' => $last, 'email' => $email ?: null, 'company_id' => $companyId]);
        } catch (Throwable) {
            // οι συνδέσεις (webhooks) δεν εμποδίζουν τη δημιουργία
        }
        json(['ok' => true, 'existing' => false, 'contact' => ['id' => $id, 'name' => $name, 'email' => $email], 'company' => $companyId ? ['id' => $companyId, 'name' => $company] : null]);
    }

    /** Ποιο email παραλαβής θα φύγει με τα τρέχοντα πεδία της φόρμας (κατά «Ποιο πρότυπο φεύγει») */
    public function ack(): void
    {
        $tid = $this->tid();
        $t = $this->pseudo();
        if (!$t['requester_email']) {
            json(['ok' => true, 'send' => false, 'reason' => 'Χρειάζεται email αιτούντος.']);
        }
        if ($t['channel'] === 'internal') {
            json(['ok' => true, 'send' => false, 'reason' => 'Τα εσωτερικά tickets δεν στέλνουν email παραλαβής.']);
        }
        try {
            $c = Templates::compose('ack', $t, ['ticket.number' => '(ο αριθμός του νέου ticket)', 'ticket.subject' => $t['subject'], 'customer.name' => $t['requester_name'] ?: 'σας'], $tid);
        } catch (Throwable $e) {
            json(['ok' => true, 'send' => false, 'reason' => 'Δεν ήταν δυνατή η προεπισκόπηση: ' . $e->getMessage()]);
        }
        if (!$c['send']) {
            json(['ok' => true, 'send' => false, 'reason' => 'Στο «Ποιο πρότυπο φεύγει» ορίζεται «Κανένα email» (' . $c['label'] . ').']);
        }
        json(['ok' => true, 'send' => true, 'label' => $c['label'], 'template' => $c['template']['name'] ?? 'Ενσωματωμένο κείμενο', 'subject' => $c['subject'], 'html' => $c['full']]);
    }

    /** Κείμενο macro με τις μεταβλητές που υπάρχουν ήδη στη φόρμα */
    public function macro(): void
    {
        $t = $this->pseudo();
        $m = Macros::find((int) input('macro_id', 0), $t, $this->userId());
        if (!$m) {
            json(['error' => 'Το macro δεν βρέθηκε.'], 404);
        }
        try {
            $html = trim((string) $m['body']) !== '' ? Macros::renderBody((string) $m['body'], $t, $this->userId()) : '';
        } catch (Throwable $e) {
            json(['error' => 'Το macro δεν μπορεί να εφαρμοστεί σε νέο ticket: ' . $e->getMessage()], 422);
        }
        json(['ok' => true, 'html' => $html]);
    }

    public function aiWrite(): void
    {
        $this->aiGuard();
        try {
            $out = Ai::draftWrite((string) input('action', 'improve'), (string) input('text', ''), (string) input('subject', ''), (string) input('lang', 'en'));
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 502);
        }
        Audit::log('ai.ticket_draft', 'AI στο κείμενο νέου ticket: ' . (Ai::WRITE[(string) input('action')] ?? 'βελτίωση'), 'ticket', null);
        json(['ok' => true] + $out);
    }

    public function aiTriage(): void
    {
        $this->aiGuard();
        try {
            $out = Ai::draftTriage((string) input('subject', ''), (string) input('text', ''));
        } catch (RuntimeException $e) {
            json(['error' => $e->getMessage()], 502);
        }
        Audit::log('ai.ticket_draft_triage', 'AI πρόταση ταξινόμησης νέου ticket', 'ticket', null);
        json(['ok' => true] + $out);
    }

    private function aiGuard(): void
    {
        if (!Ai::enabled()) {
            json(['error' => 'Το SoftiAI δεν είναι ενεργό για τα tickets (Ρυθμίσεις → Tickets → SoftiAI).'], 503);
        }
        if (!can('ai.use')) {
            json(['error' => 'Δεν έχετε δικαίωμα χρήσης του SoftiAI.'], 403);
        }
    }

    /** Ψευδο-ticket με τα πεδία της φόρμας (για πρότυπα, macros και κανόνες) */
    private function pseudo(): array
    {
        $tid = $this->tid();
        static $cols = null;
        $cols ??= array_fill_keys(array_column(db()->all('SHOW COLUMNS FROM tickets'), 'Field'), null);
        $email = mb_strtolower(trim((string) input('requester_email', '')));
        $int = static fn (string $k) => (int) input($k, 0) ?: null;
        $channel = (string) input('channel', 'phone');
        return array_diff_key(array_replace($cols, [
            'id' => 0, 'tenant_id' => $tid, 'subject' => trim(mb_substr((string) input('subject', ''), 0, 255)),
            'department_id' => $int('department_id'), 'type_id' => $int('type_id'), 'priority_id' => $int('priority_id'), 'category_id' => $int('category_id'),
            'company_id' => $int('company_id'), 'contact_id' => $int('contact_id'), 'assignee_id' => $int('assignee_id'),
            'status_id' => Lists::defaultId('statuses'), 'status_category' => 'new',
            'channel' => isset(Lists::CHANNELS[$channel]) ? $channel : 'phone',
            'requester_email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'requester_name' => trim(mb_substr((string) input('requester_name', ''), 0, 190)) ?: null,
            'language' => 'el', 'created_at' => now(),
        ]), ['number' => 1]);
    }
}

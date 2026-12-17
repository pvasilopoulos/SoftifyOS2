<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Tickets\Contracts;
use App\Tickets\Invoicing;
use App\Tickets\Setup;
use RuntimeException;

/**
 * Συμβόλαια υποστήριξης (/contracts) και τιμολόγηση χρόνου (/contracts/billing).
 */
final class ContractController extends CrmController
{
    public function index(): void
    {
        $tid = $this->tid();
        $f = ['q' => trim((string) input('q', '')), 'status' => (string) input('status', ''), 'company_id' => (int) input('company_id', 0)];
        $where = ['c.tenant_id = ?'];
        $args = [$tid];
        if ($f['q'] !== '') {
            $where[] = '(c.name LIKE ? OR co.name LIKE ?)';
            $args[] = '%' . $f['q'] . '%';
            $args[] = '%' . $f['q'] . '%';
        }
        if (isset(Contracts::STATUSES[$f['status']])) {
            $where[] = 'c.status = ?';
            $args[] = $f['status'];
        }
        if ($f['company_id']) {
            $where[] = 'c.company_id = ?';
            $args[] = $f['company_id'];
        }
        $rows = db()->all('SELECT c.*, co.name AS company_name,
                (SELECT COUNT(*) FROM tickets t WHERE t.contract_id = c.id AND t.deleted_at IS NULL) AS tickets
            FROM ticket_contracts c LEFT JOIN crm_companies co ON co.id = c.company_id
            WHERE ' . implode(' AND ', $where) . " ORDER BY c.status = 'active' DESC, co.name, c.name LIMIT 500", $args);
        foreach ($rows as &$r) {
            $r['usage'] = Contracts::usage($r);
        }
        unset($r);
        view('tickets/contracts/index', ['title' => 'Συμβόλαια', 'rows' => $rows, 'f' => $f,
            'company' => $f['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$f['company_id'], $tid]) : null]);
    }

    public function create(): void
    {
        $this->authorize('tickets.contracts');
        $tid = $this->tid();
        $companyId = (int) input('company_id', 0);
        $company = $companyId ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$companyId, $tid]) : null;
        $this->form(['company_id' => $company['id'] ?? null, 'company_name' => $company['name'] ?? null, 'period' => 'monthly', 'alert_percent' => 80,
            'on_exhausted' => 'overage', 'status' => 'active', 'starts_on' => date('Y-m-d'), 'hours_included' => '0', 'hourly_rate' => '', 'overage_rate' => '']);
    }

    public function edit(string $id): void
    {
        $this->authorize('tickets.contracts');
        $this->form($this->contract($id));
    }

    public function store(): void
    {
        $this->authorize('tickets.contracts');
        $data = $this->validated();
        $id = db()->insert('ticket_contracts', $data + ['tenant_id' => $this->tid(), 'created_by' => $this->userId(), 'created_at' => now()]);
        Audit::log('tickets.contract_created', "Νέο συμβόλαιο «{$data['name']}»", 'ticket_contract', $id, ['company_id' => $data['company_id']]);
        Session::toast('success', 'Το συμβόλαιο δημιουργήθηκε.');
        redirect('/contracts/' . $id);
    }

    public function update(string $id): void
    {
        $this->authorize('tickets.contracts');
        $c = $this->contract($id);
        $data = $this->validated();
        if ((int) $data['company_id'] !== (int) $c['company_id'] && db()->value('SELECT 1 FROM ticket_time_entries WHERE contract_id = ? LIMIT 1', [$c['id']])) {
            $this->fail(['company_id' => 'Το συμβόλαιο έχει καταγεγραμμένο χρόνο· ο πελάτης δεν αλλάζει.']);
        }
        // νέα όρια ωρών / ποσοστού: η ειδοποίηση μπορεί να ξαναγίνει
        if ((string) $data['hours_included'] !== number_format((float) $c['hours_included'], 2, '.', '') || (int) $data['alert_percent'] !== (int) $c['alert_percent'] || $data['period'] !== $c['period']) {
            $data['alerted_at'] = null;
        }
        db()->update('ticket_contracts', $data + ['updated_at' => now()], 'id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        Audit::log('tickets.contract_updated', "Αλλαγή συμβολαίου «{$data['name']}»", 'ticket_contract', (int) $c['id'], Audit::diff($c, $data, array_keys($data)));
        Session::toast('success', 'Το συμβόλαιο αποθηκεύτηκε.');
        redirect('/contracts/' . (int) $c['id']);
    }

    public function show(string $id): void
    {
        $c = $this->contract($id);
        $tid = $this->tid();
        $entries = db()->all('SELECT e.*, t.number, t.subject, u.name AS user_name, d.number AS invoice_number
            FROM ticket_time_entries e JOIN tickets t ON t.id = e.ticket_id LEFT JOIN users u ON u.id = e.user_id
            LEFT JOIN crm_documents d ON d.id = e.invoice_id AND d.deleted_at IS NULL AND d.status <> \'cancelled\'
            WHERE e.contract_id = ? ORDER BY e.worked_on DESC, e.id DESC LIMIT 200', [$c['id']]);
        $tickets = db()->all('SELECT id, number, subject, status_id, status_category, time_spent_min, created_at FROM tickets
            WHERE contract_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 50', [$c['id']]);
        $assets = db()->all('SELECT id, name, kind, serial FROM ticket_assets WHERE contract_id = ? AND deleted_at IS NULL ORDER BY name', [$c['id']]);
        view('tickets/contracts/show', ['title' => $c['name'], 'c' => $c, 'usage' => Contracts::usage($c), 'entries' => $entries, 'tickets' => $tickets, 'assets' => $assets,
            'unbilled' => Invoicing::unbilled($tid, ['contract_id' => (int) $c['id']]),
            'policy' => $c['sla_policy_id'] ? db()->value('SELECT name FROM ticket_sla_policies WHERE id = ?', [$c['sla_policy_id']]) : null]);
    }

    public function destroy(string $id): void
    {
        $this->authorize('tickets.contracts');
        $c = $this->contract($id);
        if (db()->value('SELECT 1 FROM ticket_time_entries WHERE contract_id = ? LIMIT 1', [$c['id']])) {
            Session::toast('error', 'Το συμβόλαιο έχει καταγεγραμμένο χρόνο: αλλάξτε την κατάστασή του αντί να το διαγράψετε.');
            back();
        }
        db()->query('UPDATE tickets SET contract_id = NULL WHERE contract_id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        db()->query('UPDATE ticket_assets SET contract_id = NULL WHERE contract_id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        db()->query('DELETE FROM ticket_contracts WHERE id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        Audit::log('tickets.contract_deleted', "Διαγραφή συμβολαίου «{$c['name']}»", 'ticket_contract', (int) $c['id']);
        Session::toast('success', 'Το συμβόλαιο διαγράφηκε.');
        redirect('/contracts');
    }

    // ================================================================== τιμολόγηση χρόνου

    public function billing(): void
    {
        $this->authorize('tickets.billing');
        $tid = $this->tid();
        $f = ['company_id' => (int) input('company_id', 0), 'from' => $this->day('from'), 'to' => $this->day('to')];
        $rows = Invoicing::unbilled($tid, $f);
        $groups = [];
        foreach ($rows as $r) {
            $g = &$groups[(int) $r['company_id']];
            $g ??= ['name' => $r['company_name'], 'rows' => [], 'minutes' => 0, 'amount' => 0.0];
            $g['rows'][] = $r;
            $g['minutes'] += (int) $r['minutes'];
            $g['amount'] += Invoicing::amount($r, $tid);
            unset($g);
        }
        view('tickets/contracts/billing', ['title' => 'Χρόνος προς τιμολόγηση', 'groups' => $groups, 'f' => $f,
            'company' => $f['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$f['company_id'], $tid]) : null,
            'canInvoice' => can('crm.invoices.create'), 'grouping' => Setup::get('invoice_grouping', $tid)]);
    }

    public function invoice(): void
    {
        $this->authorize('tickets.billing');
        $this->authorize('crm.invoices.create');
        $companyId = (int) input('company_id', 0);
        try {
            $id = Invoicing::createInvoice($this->tid(), $companyId, (array) input('entries', []), $this->userId());
        } catch (RuntimeException $e) {
            Session::toast('error', $e->getMessage());
            back();
        }
        Session::toast('success', 'Δημιουργήθηκε πρόχειρο τιμολόγιο· ελέγξτε το και εκδώστε το.');
        redirect('/crm/invoices/' . $id);
    }

    // ================================================================== βοηθητικά

    private function contract(string $id): array
    {
        $c = ctype_digit($id) ? Contracts::find((int) $id, $this->tid()) : null;
        if (!$c) {
            abort(404, 'Το συμβόλαιο δεν βρέθηκε.');
        }
        if (!can('tickets.contracts')) {
            abort(403);
        }
        return $c;
    }

    private function form(array $c): void
    {
        $tid = $this->tid();
        view('tickets/contracts/form', ['title' => !empty($c['id']) ? 'Επεξεργασία συμβολαίου' : 'Νέο συμβόλαιο', 'c' => $c,
            'policies' => db()->all('SELECT id, name FROM ticket_sla_policies WHERE tenant_id = ? AND is_ola = 0 ORDER BY sort, id', [$tid]),
            'defaultRate' => Setup::get('hourly_rate', $tid)]);
    }

    private function validated(): array
    {
        $data = $this->validate([
            'company_id'     => 'required|integer',
            'name'           => 'required|max:190',
            'starts_on'      => 'nullable|date',
            'ends_on'        => 'nullable|date',
            'hours_included' => 'nullable|numeric',
            'period'         => 'required|in:' . implode(',', array_keys(Contracts::PERIODS)),
            'hourly_rate'    => 'nullable|numeric',
            'overage_rate'   => 'nullable|numeric',
            'on_exhausted'   => 'required|in:' . implode(',', array_keys(Contracts::ON_EXHAUSTED)),
            'alert_percent'  => 'nullable|integer|between:0,100',
            'sla_policy_id'  => 'nullable|integer',
            'status'         => 'required|in:' . implode(',', array_keys(Contracts::STATUSES)),
            'coverage'       => 'nullable|max:5000',
            'notes'          => 'nullable|max:5000',
        ]);
        $tid = $this->tid();
        $errors = [];
        if (!db()->value('SELECT 1 FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [(int) $data['company_id'], $tid])) {
            $errors['company_id'] = 'Επιλέξτε πελάτη.';
        }
        $starts = !empty($data['starts_on']) ? date('Y-m-d', (int) strtotime((string) $data['starts_on'])) : null;
        $ends = !empty($data['ends_on']) ? date('Y-m-d', (int) strtotime((string) $data['ends_on'])) : null;
        if ($starts && $ends && $ends < $starts) {
            $errors['ends_on'] = 'Η λήξη είναι πριν από την έναρξη.';
        }
        $money = static fn ($v) => number_format(max(0, parse_decimal($v ?? '')), 2, '.', '');
        $hours = $money($data['hours_included'] ?? '');
        if ((float) $hours > 100000) {
            $errors['hours_included'] = 'Πολλές ώρες.';
        }
        $policy = !empty($data['sla_policy_id']) && db()->value('SELECT 1 FROM ticket_sla_policies WHERE id = ? AND tenant_id = ?', [(int) $data['sla_policy_id'], $tid]) ? (int) $data['sla_policy_id'] : null;
        if ($errors) {
            $this->fail($errors);
        }
        return [
            'company_id' => (int) $data['company_id'], 'name' => trim((string) $data['name']), 'starts_on' => $starts, 'ends_on' => $ends,
            'hours_included' => $hours, 'period' => $data['period'], 'hourly_rate' => $money($data['hourly_rate'] ?? ''), 'overage_rate' => $money($data['overage_rate'] ?? ''),
            'on_exhausted' => $data['on_exhausted'], 'alert_percent' => (int) ($data['alert_percent'] ?? 0), 'sla_policy_id' => $policy, 'status' => $data['status'],
            'coverage' => trim((string) ($data['coverage'] ?? '')) ?: null, 'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];
    }

    private function fail(array $errors): never
    {
        Session::flash('_errors', $errors);
        Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
        Session::toast('error', 'Ελέγξτε τα πεδία της φόρμας.');
        back();
    }

    private function day(string $k): ?string
    {
        $v = (string) input($k, '');
        return $v !== '' && strtotime($v) ? date('Y-m-d', (int) strtotime($v)) : null;
    }
}

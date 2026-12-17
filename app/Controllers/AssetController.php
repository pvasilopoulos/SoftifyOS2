<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Session;
use App\Tickets\Assets;
use App\Tickets\Contracts;

/**
 * Εξοπλισμός πελατών (/equipment· το /assets είναι ο φάκελος των στατικών αρχείων): υπολογιστές, εκτυπωτές, άδειες… με ιστορικό tickets και εγγύηση.
 * Προβολή: tickets.view · αλλαγές: tickets.assets.
 */
final class AssetController extends CrmController
{
    public function index(): void
    {
        $tid = $this->tid();
        $f = ['q' => trim((string) input('q', '')), 'kind' => (string) input('kind', ''), 'status' => (string) input('status', ''),
            'warranty' => (string) input('warranty', ''), 'company_id' => (int) input('company_id', 0)];
        $where = ['a.tenant_id = ?', 'a.deleted_at IS NULL'];
        $args = [$tid];
        if ($f['q'] !== '') {
            $where[] = '(a.name LIKE ? OR a.serial LIKE ? OR a.asset_tag LIKE ? OR a.model LIKE ? OR a.vendor LIKE ? OR co.name LIKE ?)';
            array_push($args, ...array_fill(0, 6, '%' . $f['q'] . '%'));
        }
        if ($f['kind'] !== '') {
            $where[] = 'a.kind = ?';
            $args[] = $f['kind'];
        }
        if (isset(Assets::STATUSES[$f['status']])) {
            $where[] = 'a.status = ?';
            $args[] = $f['status'];
        }
        if ($f['company_id']) {
            $where[] = 'a.company_id = ?';
            $args[] = $f['company_id'];
        }
        $soon = date('Y-m-d', strtotime('+' . max(0, (int) \App\Tickets\Setup::get('warranty_alert_days', $tid)) . ' days'));
        if ($f['warranty'] === 'expired') {
            $where[] = 'a.warranty_until < ?';
            $args[] = date('Y-m-d');
        } elseif ($f['warranty'] === 'soon') {
            $where[] = 'a.warranty_until BETWEEN ? AND ?';
            array_push($args, date('Y-m-d'), $soon);
        }
        $rows = db()->all('SELECT a.*, co.name AS company_name,
                (SELECT COUNT(*) FROM tickets t WHERE t.asset_id = a.id AND t.deleted_at IS NULL) AS tickets,
                (SELECT COUNT(*) FROM tickets t WHERE t.asset_id = a.id AND t.deleted_at IS NULL AND t.status_category IN (\'new\',\'open\',\'pending\')) AS open_tickets
            FROM ticket_assets a LEFT JOIN crm_companies co ON co.id = a.company_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY co.name, a.name LIMIT 500', $args);
        view('tickets/assets/index', ['title' => 'Εξοπλισμός', 'rows' => $rows, 'f' => $f, 'kinds' => Assets::kinds($tid),
            'company' => $f['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$f['company_id'], $tid]) : null]);
    }

    public function show(string $id): void
    {
        $a = $this->asset($id);
        view('tickets/assets/show', ['title' => $a['name'], 'a' => $a, 'tickets' => Assets::tickets((int) $a['id'])]);
    }

    public function create(): void
    {
        $this->authorize('tickets.assets');
        $tid = $this->tid();
        $companyId = (int) input('company_id', 0);
        $company = $companyId ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$companyId, $tid]) : null;
        $this->form(['company_id' => $company['id'] ?? null, 'company_name' => $company['name'] ?? null, 'kind' => 'computer', 'status' => 'active']);
    }

    public function edit(string $id): void
    {
        $this->authorize('tickets.assets');
        $this->form($this->asset($id));
    }

    public function store(): void
    {
        $this->authorize('tickets.assets');
        $data = $this->validated();
        $id = db()->insert('ticket_assets', $data + ['tenant_id' => $this->tid(), 'created_by' => $this->userId(), 'created_at' => now()]);
        Audit::log('tickets.asset_created', "Νέος εξοπλισμός «{$data['name']}»", 'ticket_asset', $id, ['company_id' => $data['company_id']]);
        Session::toast('success', 'Ο εξοπλισμός καταχωρίστηκε.');
        redirect('/equipment/' . $id);
    }

    public function update(string $id): void
    {
        $this->authorize('tickets.assets');
        $a = $this->asset($id);
        $data = $this->validated();
        db()->update('ticket_assets', $data + ['updated_at' => now()], 'id = ? AND tenant_id = ?', [$a['id'], $this->tid()]);
        Audit::log('tickets.asset_updated', "Αλλαγή εξοπλισμού «{$data['name']}»", 'ticket_asset', (int) $a['id'], Audit::diff($a, $data, array_keys($data)));
        Session::toast('success', 'Ο εξοπλισμός αποθηκεύτηκε.');
        redirect('/equipment/' . (int) $a['id']);
    }

    public function destroy(string $id): void
    {
        $this->authorize('tickets.assets');
        $a = $this->asset($id);
        // τα tickets κρατούν το ιστορικό τους· ο εξοπλισμός απλώς δεν εμφανίζεται πια
        db()->update('ticket_assets', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$a['id'], $this->tid()]);
        Audit::log('tickets.asset_deleted', "Διαγραφή εξοπλισμού «{$a['name']}»", 'ticket_asset', (int) $a['id']);
        Session::toast('success', 'Ο εξοπλισμός διαγράφηκε.');
        redirect('/equipment');
    }

    /** Εξοπλισμός πελάτη για επιλογή στο ticket (JSON) */
    public function forCompany(): void
    {
        $tid = $this->tid();
        $companyId = (int) input('company_id', 0);
        json(['assets' => array_map(static fn ($a) => ['id' => (int) $a['id'], 'label' => Assets::label($a)], Assets::forCompany($tid, $companyId)),
            'contracts' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'label' => Contracts::label($c)], Contracts::forCompany($tid, $companyId))]);
    }

    // ================================================================== βοηθητικά

    private function asset(string $id): array
    {
        $a = ctype_digit($id) ? Assets::find((int) $id, $this->tid()) : null;
        if (!$a) {
            abort(404, 'Ο εξοπλισμός δεν βρέθηκε.');
        }
        return $a;
    }

    private function form(array $a): void
    {
        $tid = $this->tid();
        view('tickets/assets/form', ['title' => !empty($a['id']) ? 'Επεξεργασία εξοπλισμού' : 'Νέος εξοπλισμός', 'a' => $a, 'kinds' => Assets::kinds($tid),
            'contracts' => db()->all('SELECT c.id, c.name, c.company_id, c.status, c.starts_on, c.ends_on FROM ticket_contracts c WHERE c.tenant_id = ? ORDER BY c.name', [$tid])]);
    }

    private function validated(): array
    {
        $tid = $this->tid();
        $data = $this->validate([
            'company_id' => 'nullable|integer', 'contact_id' => 'nullable|integer', 'contract_id' => 'nullable|integer',
            'name' => 'required|max:190', 'kind' => 'required|max:30', 'vendor' => 'nullable|max:120', 'model' => 'nullable|max:120',
            'serial' => 'nullable|max:120', 'asset_tag' => 'nullable|max:60', 'location' => 'nullable|max:190',
            'purchased_on' => 'nullable|date', 'warranty_until' => 'nullable|date', 'license_seats' => 'nullable|integer|between:0,1000000',
            'status' => 'required|in:' . implode(',', array_keys(Assets::STATUSES)), 'notes' => 'nullable|max:5000',
        ]);
        $errors = [];
        if (!isset(Assets::kinds($tid)[$data['kind']])) {
            $errors['kind'] = 'Μη έγκυρο είδος.';
        }
        $company = !empty($data['company_id']) ? (int) $data['company_id'] : null;
        if ($company && !db()->value('SELECT 1 FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$company, $tid])) {
            $errors['company_id'] = 'Ο πελάτης δεν βρέθηκε.';
        }
        $contact = !empty($data['contact_id']) ? (int) $data['contact_id'] : null;
        if ($contact && !db()->value('SELECT 1 FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$contact, $tid])) {
            $contact = null;
        }
        $contract = !empty($data['contract_id']) ? (int) $data['contract_id'] : null;
        if ($contract && (int) db()->value('SELECT company_id FROM ticket_contracts WHERE id = ? AND tenant_id = ?', [$contract, $tid]) !== $company) {
            $errors['contract_id'] = 'Το συμβόλαιο ανήκει σε άλλον πελάτη.';
        }
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
            Session::toast('error', 'Ελέγξτε τα πεδία της φόρμας.');
            back();
        }
        $str = static fn ($k) => trim((string) ($data[$k] ?? '')) ?: null;
        $day = static fn ($k) => !empty($data[$k]) ? date('Y-m-d', (int) strtotime((string) $data[$k])) : null;
        return [
            'company_id' => $company, 'contact_id' => $contact, 'contract_id' => $contract, 'name' => trim((string) $data['name']), 'kind' => $data['kind'],
            'vendor' => $str('vendor'), 'model' => $str('model'), 'serial' => $str('serial'), 'asset_tag' => $str('asset_tag'), 'location' => $str('location'),
            'purchased_on' => $day('purchased_on'), 'warranty_until' => $day('warranty_until'),
            'license_seats' => ($data['license_seats'] ?? '') !== '' ? (int) $data['license_seats'] : null, 'status' => $data['status'], 'notes' => $str('notes'),
        ];
    }
}

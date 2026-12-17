<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Crypto;
use App\Core\Session;
use App\Core\Validator;
use App\Tickets\Assign;
use App\Tickets\Hours;
use App\Tickets\Lists;
use App\Tickets\Mailboxes;
use App\Tickets\Setup;
use App\Tickets\Templates;
use Throwable;

/**
 * Ρυθμίσεις tickets (/settings/tickets/…): γενικά, τμήματα, λίστες, συνεργάτες, email, πρότυπα.
 * Οι υπόλοιπες ενότητες (SLA, κανόνες, πεδία, πύλη, χρόνος…) έχουν δικούς τους controllers και μοιράζονται το ίδιο μενού.
 */
final class TicketSettingsController extends CrmController
{
    /** Ενότητες ρυθμίσεων: διαδρομή => [εικονίδιο, τίτλος, περιγραφή] */
    public const SECTIONS = [
        ''              => ['settings', 'Γενικά', 'Αρίθμηση, υποχρεωτικά πεδία, καταστάσεις μετά από απάντηση, αυτόματο κλείσιμο.'],
        'departments'   => ['users', 'Τμήματα & ομάδες', 'Τμήματα, υπο-ομάδες, μέλη, υπεύθυνοι, ανάθεση, ωράριο, υπογραφή.'],
        'lists'         => ['list', 'Καταστάσεις & λίστες', 'Καταστάσεις, προτεραιότητες, τύποι, κατηγορίες, αιτίες επίλυσης.'],
        'agents'        => ['user-check', 'Συνεργάτες', 'Διαθεσιμότητα, δεξιότητες, όριο ανοιχτών, βάρδιες, αναπληρωτές.'],
        'email'         => ['mail', 'Email & mailbox', 'Κοινόχρηστα mailbox ανά τμήμα, συγχρονισμός, αποστολείς, προστασία.'],
        'maillog'       => ['activity', 'Αρχείο email', 'Όλα τα εισερχόμενα και εξερχόμενα email, κατάσταση, σφάλματα, επανάληψη αποστολής.'],
        'templates'     => ['file', 'Πρότυπα email', 'Αυτόματα email προς πελάτες: παραλαβή, εκτός ωραρίου, επίλυση, αξιολόγηση.'],
        'design'        => ['layout', 'Σχεδίαση email', 'Πλαίσιο των email με blocks: λογότυπο, χρώματα, κουμπιά, στήλες, υπογραφή, μεταβλητές.'],
        'macros'        => ['message', 'Macros', 'Έτοιμες απαντήσεις με μεταβλητές και ενέργειες με ένα κλικ.'],
        'hours'         => ['clock', 'Ωράρια & SLA', 'Ωράρια εργασίας, αργίες, πολιτικές SLA και κλιμακώσεις.'],
        'rules'         => ['zap', 'Αυτοματισμοί', 'Κανόνες «Πότε / Αν / Τότε»: δρομολόγηση, ανάθεση, ετικέτες, email, χρονικές ενέργειες.'],
        'fields'        => ['columns', 'Πεδία & ροές', 'Πρόσθετα πεδία, επιτρεπτές μεταβάσεις, εγκρίσεις, checklist.'],
        'billing'       => ['dollar', 'Χρόνος & χρέωση', 'Καταγραφή χρόνου, συμβόλαια, τιμολόγηση.'],
        'ai'            => ['sparkles', 'SoftiAI', 'Ταξινόμηση, περιλήψεις, προτεινόμενες απαντήσεις.'],
        'portal'        => ['globe', 'Πύλη, φόρμα & CSAT', 'Πύλη πελατών, φόρμα επικοινωνίας, αξιολογήσεις.'],
        'security'      => ['shield', 'Ασφάλεια & δεδομένα', 'Δικαιώματα, διατήρηση, εισαγωγή / εξαγωγή ρυθμίσεων.'],
    ];

    /** Ενότητες που έχουν ήδη σελίδα (οι υπόλοιπες προστίθενται ανά φάση) */
    public const READY = ['', 'departments', 'lists', 'agents', 'email', 'maillog', 'templates', 'design', 'macros', 'hours', 'rules', 'fields', 'billing', 'ai', 'portal'];

    private function nav(string $active, array $data = []): array
    {
        return $data + ['section' => $active];
    }

    private function editable(): bool
    {
        return can('tickets.settings');
    }

    private function guard(): void
    {
        $this->authorize('tickets.settings');
    }

    // ================================================================== γενικά

    public function general(): void
    {
        $this->guard();
        $tid = $this->tid();
        Setup::ensure($tid);
        view('tickets/settings/general', $this->nav('', ['title' => 'Ρυθμίσεις tickets', 'values' => Setup::all($tid)]));
    }

    public function saveGeneral(): void
    {
        $this->guard();
        $rules = [];
        $input = [];
        foreach (array_diff_key(Setup::SETTINGS, array_flip(array_merge(Setup::BILLING_KEYS, Setup::AI_KEYS, Setup::PORTAL_KEYS))) as $k => [$def, , $rule]) {
            $input[$k] = isset($_POST[$k]) ? trim((string) $_POST[$k]) : (str_contains($rule, 'in:0,1') ? '0' : $def);
            $rules[$k] = $rule;
        }
        $v = new Validator($input, $rules);
        if ($v->fails()) {
            Session::flash('_errors', $v->errors());
            Session::flash('_old', $input);
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            back();
        }
        if (!str_contains($input['number_format'], '{0')) {
            Session::flash('_errors', ['number_format' => 'Η μορφή πρέπει να περιέχει αύξοντα αριθμό, π.χ. {0000}.']);
            back();
        }
        if ($input['default_department'] !== '' && !Lists::one('departments', (int) $input['default_department'])) {
            $input['default_department'] = '';
        }
        $tid = $this->tid();
        foreach ($input as $k => $val) {
            if (Setup::get($k, $tid) !== $val) {
                Setup::set($k, $val, $tid);
            }
        }
        Session::toast('success', 'Οι ρυθμίσεις αποθηκεύτηκαν.');
        redirect('/settings/tickets');
    }

    // ================================================================== χρόνος & χρέωση

    public function billing(): void
    {
        $this->guard();
        $tid = $this->tid();
        $products = db()->all("SELECT id, name, sku, price FROM crm_products WHERE tenant_id = ? AND active = 1 AND type <> 'product' ORDER BY name", [$tid]);
        $stats = [
            'contracts' => (int) db()->value("SELECT COUNT(*) FROM ticket_contracts WHERE tenant_id = ? AND status = 'active'", [$tid]),
            'assets'    => (int) db()->value('SELECT COUNT(*) FROM ticket_assets WHERE tenant_id = ? AND deleted_at IS NULL', [$tid]),
            'unbilled'  => count(\App\Tickets\Invoicing::unbilled($tid)),
        ];
        view('tickets/settings/billing', $this->nav('billing', ['title' => 'Χρόνος & χρέωση', 'values' => Setup::all($tid), 'products' => $products, 'stats' => $stats]));
    }

    public function saveBilling(): void
    {
        $this->guard();
        $rules = [];
        $input = [];
        foreach (Setup::BILLING_KEYS as $k) {
            [$def, , $rule] = Setup::SETTINGS[$k];
            $input[$k] = isset($_POST[$k]) ? trim((string) $_POST[$k]) : (str_contains($rule, 'in:0,1') ? '0' : $def);
            $rules[$k] = $rule;
        }
        foreach (['hourly_rate', 'invoice_vat'] as $k) {
            if ($input[$k] !== '') {
                $input[$k] = (string) parse_decimal($input[$k]);
            }
        }
        $input['hourly_rate'] = $input['hourly_rate'] === '' ? '0' : $input['hourly_rate'];
        $v = new Validator($input, $rules);
        if ($v->fails()) {
            Session::flash('_errors', $v->errors());
            Session::flash('_old', $input);
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            back();
        }
        $tid = $this->tid();
        if ($input['invoice_product_id'] !== '' && !db()->value('SELECT 1 FROM crm_products WHERE id = ? AND tenant_id = ? AND active = 1', [(int) $input['invoice_product_id'], $tid])) {
            $input['invoice_product_id'] = '';
        }
        foreach ($input as $k => $val) {
            if (Setup::get($k, $tid) !== $val) {
                Setup::set($k, $val, $tid);
            }
        }
        Session::toast('success', 'Οι ρυθμίσεις αποθηκεύτηκαν.');
        redirect('/settings/tickets/billing');
    }

    // ================================================================== SoftiAI

    public function ai(): void
    {
        $this->guard();
        $tid = $this->tid();
        $since = date('Y-m-d H:i:s', strtotime('-30 days'));
        $usage = db()->all("SELECT feature, COUNT(*) n, SUM(status = 'error') errors, SUM(input_tokens) tin, SUM(output_tokens) tout FROM ai_requests
            WHERE tenant_id = ? AND feature LIKE 'ticket\\_%' AND created_at >= ? GROUP BY feature ORDER BY n DESC", [$tid, $since]);
        view('tickets/settings/ai', $this->nav('ai', ['title' => 'SoftiAI', 'values' => Setup::all($tid), 'usage' => $usage,
            'global' => \App\Integrations\Claude::enabled(), 'fake' => \App\Integrations\Claude::fake()]));
    }

    public function saveAi(): void
    {
        $this->guard();
        $rules = [];
        $input = [];
        foreach (Setup::AI_KEYS as $k) {
            [$def, , $rule] = Setup::SETTINGS[$k];
            $input[$k] = isset($_POST[$k]) ? trim((string) $_POST[$k]) : (str_contains($rule, 'in:0,1') ? '0' : $def);
            $rules[$k] = $rule;
        }
        $v = new Validator($input, $rules);
        if ($v->fails()) {
            Session::flash('_errors', $v->errors());
            Session::flash('_old', $input);
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            back();
        }
        $tid = $this->tid();
        $before = [];
        foreach ($input as $k => $val) {
            $before[$k] = Setup::get($k, $tid);
            if ($before[$k] !== $val) {
                Setup::set($k, $val, $tid);
            }
        }
        if ($diff = Audit::diff($before, $input, array_keys($input))) {
            Audit::log('tickets.settings', 'Ρυθμίσεις SoftiAI tickets', null, null, ['changes' => $diff]);
        }
        Session::toast('success', 'Οι ρυθμίσεις αποθηκεύτηκαν.');
        redirect('/settings/tickets/ai');
    }

    // ================================================================== πύλη, φόρμες, αξιολογήσεις

    public function portal(): void
    {
        $this->guard();
        $tid = $this->tid();
        Setup::ensure($tid);
        $forms = db()->all('SELECT * FROM ticket_forms WHERE tenant_id = ? ORDER BY name', [$tid]);
        $slug = (string) db()->value('SELECT slug FROM tenants WHERE id = ?', [$tid]);
        $since = date('Y-m-d H:i:s', strtotime('-30 days'));
        view('tickets/settings/portal', $this->nav('portal', ['title' => 'Πύλη, φόρμα & CSAT', 'values' => Setup::all($tid), 'forms' => $forms,
            'helpPath' => '/help/' . rawurlencode($slug), 'helpAbs' => \App\Tickets\Portal::absolute('/help/' . rawurlencode($slug)),
            'appUrl' => (string) setting('app_url', ''), 'edit' => (int) input('form', 0),
            'stats' => \App\Tickets\Csat::stats($tid, $since), 'recent' => \App\Tickets\Csat::recent($tid, 8),
            'portalCats' => (int) db()->value('SELECT COUNT(*) FROM ticket_categories WHERE tenant_id = ? AND active = 1 AND portal = 1', [$tid]),
            'portalFields' => (int) db()->value('SELECT COUNT(*) FROM ticket_fields WHERE tenant_id = ? AND active = 1 AND portal = 1', [$tid]),
            'kbCount' => (int) db()->value("SELECT COUNT(*) FROM kb_articles WHERE tenant_id = ? AND deleted_at IS NULL AND status = 'published'", [$tid])]));
    }

    public function savePortal(): void
    {
        $this->guard();
        $rules = [];
        $input = [];
        foreach (Setup::PORTAL_KEYS as $k) {
            [$def, , $rule] = Setup::SETTINGS[$k];
            $input[$k] = isset($_POST[$k]) ? trim((string) $_POST[$k]) : (str_contains($rule, 'in:0,1') ? '0' : $def);
            $rules[$k] = $rule;
        }
        $v = new Validator($input, $rules);
        if ($v->fails()) {
            Session::flash('_errors', $v->errors());
            Session::flash('_old', $input);
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            back();
        }
        $tid = $this->tid();
        $before = [];
        foreach ($input as $k => $val) {
            $before[$k] = Setup::get($k, $tid);
            if ($before[$k] !== $val) {
                Setup::set($k, $val, $tid);
            }
        }
        if ($diff = Audit::diff($before, $input, array_keys($input))) {
            Audit::log('tickets.settings', 'Ρυθμίσεις πύλης πελατών / αξιολογήσεων', null, null, ['changes' => $diff]);
        }
        Session::toast('success', 'Οι ρυθμίσεις αποθηκεύτηκαν.');
        redirect('/settings/tickets/portal');
    }

    public function saveForm(): void
    {
        $this->guard();
        $tid = $this->tid();
        $id = (int) input('id', 0);
        $existing = $id ? db()->first('SELECT * FROM ticket_forms WHERE id = ? AND tenant_id = ?', [$id, $tid]) : null;
        $d = [
            'name' => mb_substr(trim((string) input('name', '')), 0, 120), 'title' => mb_substr(trim((string) input('title', '')), 0, 160) ?: null,
            'intro' => mb_substr(trim((string) input('intro', '')), 0, 1000) ?: null,
            'department_id' => Lists::one('departments', (int) input('department_id', 0)) ? (int) input('department_id') : null,
            'type_id' => Lists::one('types', (int) input('type_id', 0)) ? (int) input('type_id') : null,
            'priority_id' => Lists::one('priorities', (int) input('priority_id', 0)) ? (int) input('priority_id') : null,
            'ask_phone' => input('ask_phone') === '1' ? 1 : 0, 'ask_company' => input('ask_company') === '1' ? 1 : 0,
            'ask_category' => input('ask_category') === '1' ? 1 : 0, 'custom_fields' => input('custom_fields') === '1' ? 1 : 0,
            'success_message' => mb_substr(trim((string) input('success_message', '')), 0, 1000) ?: null,
            'allowed_domains' => mb_substr(trim((string) input('allowed_domains', '')), 0, 1000) ?: null,
            'active' => input('active') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($d['name'] === '') {
            Session::flash('_errors', ['form_name' => 'Συμπληρώστε το όνομα της φόρμας.']);
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            redirect('/settings/tickets/portal?form=' . ($existing ? $existing['id'] : -1) . '#forms');
        }
        // μόνο έγκυροι ιστότοποι (https://host) μένουν στη λίστα ενσωμάτωσης
        if ($d['allowed_domains'] !== null) {
            $d['allowed_domains'] = implode("\n", \App\Tickets\Portal::frameOrigins($d)) ?: null;
        }
        if ($existing) {
            db()->update('ticket_forms', $d, 'id = ? AND tenant_id = ?', [$existing['id'], $tid]);
            $id = (int) $existing['id'];
        } else {
            $id = db()->insert('ticket_forms', $d + ['tenant_id' => $tid, 'public_key' => \App\Tickets\Portal::newFormKey(), 'created_at' => now()]);
        }
        Audit::log('tickets.settings', ($existing ? 'Αλλαγή' : 'Νέα') . ' φόρμα επικοινωνίας: ' . $d['name'], 'ticket_form', $id);
        Session::toast('success', 'Η φόρμα αποθηκεύτηκε.');
        redirect('/settings/tickets/portal?form=' . $id . '#forms');
    }

    public function deleteForm(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $f = db()->first('SELECT * FROM ticket_forms WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]);
        if (!$f) {
            abort(404);
        }
        db()->query('DELETE FROM ticket_forms WHERE id = ? AND tenant_id = ?', [$f['id'], $tid]);
        Audit::log('tickets.settings', 'Διαγραφή φόρμας επικοινωνίας: ' . $f['name'], 'ticket_form', (int) $f['id']);
        Session::toast('success', 'Η φόρμα διαγράφηκε.');
        redirect('/settings/tickets/portal#forms');
    }

    // ================================================================== τμήματα

    public function departments(): void
    {
        $this->guard();
        $tid = $this->tid();
        Setup::ensure($tid);
        $depts = db()->all('SELECT d.*, u.name AS manager_name FROM ticket_departments d LEFT JOIN users u ON u.id = d.manager_id WHERE d.tenant_id = ? ORDER BY d.sort, d.name', [$tid]);
        $members = [];
        foreach (db()->all('SELECT m.department_id, m.user_id, m.role FROM ticket_department_members m JOIN ticket_departments d ON d.id = m.department_id WHERE d.tenant_id = ?', [$tid]) as $r) {
            $members[(int) $r['department_id']][(int) $r['user_id']] = $r['role'];
        }
        $open = [];
        foreach (db()->all("SELECT department_id, COUNT(*) n FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL AND status_category IN ('new','open','pending') GROUP BY department_id", [$tid]) as $r) {
            $open[(int) $r['department_id']] = (int) $r['n'];
        }
        $hours = db()->all('SELECT id, name FROM ticket_hours WHERE tenant_id = ? ORDER BY name', [$tid]);
        $mailboxes = db()->all('SELECT id, department_id, address FROM ticket_mailboxes WHERE tenant_id = ?', [$tid]);
        view('tickets/settings/departments', $this->nav('departments', ['title' => 'Τμήματα & ομάδες', 'depts' => $depts, 'members' => $members, 'open' => $open, 'hours' => $hours, 'mailboxes' => $mailboxes]));
    }

    public function saveDepartment(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $d = (int) $id ? db()->first('SELECT * FROM ticket_departments WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) : null;
        if ((int) $id && !$d) {
            abort(404);
        }
        $data = $this->validate([
            'name'             => 'required|max:120',
            'description'      => 'nullable|max:500',
            'color'            => 'required|color',
            'parent_id'        => 'nullable|integer',
            'manager_id'       => 'nullable|integer',
            'visibility'       => 'required|in:department,all',
            'assign_mode'      => 'required|in:' . implode(',', array_keys(Assign::MODES)),
            'max_open'         => 'nullable|integer|between:0,1000',
            'reassign_minutes' => 'nullable|integer|between:0,10080',
            'hours_id'         => 'nullable|integer',
            'email_name'       => 'nullable|max:120',
            'signature'        => 'nullable|max:5000',
        ]);
        $memberIds = array_map('intval', array_column(tenant_members(), 'id'));
        $parent = (int) ($data['parent_id'] ?? 0);
        if ($parent && ($parent === (int) ($d['id'] ?? 0) || !db()->value('SELECT 1 FROM ticket_departments WHERE id = ? AND tenant_id = ? AND parent_id IS NULL', [$parent, $tid]))) {
            $parent = 0;
        }
        $row = [
            'name' => $data['name'], 'description' => $data['description'] ?: null, 'color' => $data['color'], 'parent_id' => $parent ?: null,
            'manager_id' => in_array((int) ($data['manager_id'] ?? 0), $memberIds, true) ? (int) $data['manager_id'] : null,
            'visibility' => $data['visibility'], 'assign_mode' => $data['assign_mode'], 'max_open' => (int) ($data['max_open'] ?? 0),
            'reassign_minutes' => (int) ($data['reassign_minutes'] ?? 0), 'only_available' => input('only_available') === '1' ? 1 : 0,
            'hours_id' => !empty($data['hours_id']) && Hours::find((int) $data['hours_id'], $tid) ? (int) $data['hours_id'] : null,
            'email_name' => $data['email_name'] ?: null, 'signature' => $data['signature'] ?: null,
            'active' => input('active', '1') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($d) {
            db()->update('ticket_departments', $row, 'id = ?', [$d['id']]);
            $did = (int) $d['id'];
        } else {
            $did = db()->insert('ticket_departments', $row + ['tenant_id' => $tid, 'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_departments WHERE tenant_id = ?', [$tid]), 'created_at' => now()]);
        }
        // Μέλη: agents[] και leads[]
        $agents = array_intersect(array_map('intval', (array) input('members', [])), $memberIds);
        $leads = array_intersect(array_map('intval', (array) input('leads', [])), $agents);
        db()->query('DELETE FROM ticket_department_members WHERE department_id = ?', [$did]);
        foreach ($agents as $u) {
            db()->insert('ticket_department_members', ['department_id' => $did, 'user_id' => $u, 'role' => in_array($u, $leads, true) ? 'lead' : 'agent']);
        }
        Audit::log($d ? 'tickets.department_updated' : 'tickets.department_created', ($d ? 'Αλλαγή' : 'Νέο') . " τμήμα «{$row['name']}»", null, null, ['department_id' => $did, 'members' => count($agents)]);
        Lists::flush();
        Session::toast('success', 'Το τμήμα αποθηκεύτηκε.');
        redirect('/settings/tickets/departments');
    }

    public function deleteDepartment(string $id): void
    {
        $this->guard();
        $tid = $this->tid();
        $d = db()->first('SELECT * FROM ticket_departments WHERE id = ? AND tenant_id = ?', [(int) $id, $tid]) ?? abort(404);
        $used = (int) db()->value('SELECT COUNT(*) FROM tickets WHERE department_id = ? AND deleted_at IS NULL', [$d['id']]);
        if ($used) {
            db()->update('ticket_departments', ['active' => 0, 'updated_at' => now()], 'id = ?', [$d['id']]);
            Session::toast('info', "Το τμήμα έχει {$used} tickets: απενεργοποιήθηκε αντί να διαγραφεί.");
        } else {
            db()->query('DELETE FROM ticket_department_members WHERE department_id = ?', [$d['id']]);
            db()->query('UPDATE ticket_departments SET parent_id = NULL WHERE parent_id = ?', [$d['id']]);
            db()->query('DELETE FROM ticket_departments WHERE id = ?', [$d['id']]);
            Session::toast('success', 'Το τμήμα διαγράφηκε.');
        }
        Audit::log('tickets.department_deleted', "Διαγραφή τμήματος «{$d['name']}»");
        Lists::flush();
        redirect('/settings/tickets/departments');
    }

    // ================================================================== λίστες

    /** λίστα => [τίτλος, πεδία] */
    public const LIST_DEFS = [
        'statuses'    => ['Καταστάσεις', ['color', 'category', 'pauses_sla', 'is_default']],
        'priorities'  => ['Προτεραιότητες', ['color', 'weight', 'is_default']],
        'types'       => ['Τύποι', ['color', 'kind', 'is_default']],
        'categories'  => ['Κατηγορίες', ['parent_id', 'department_id', 'portal']],
        'resolutions' => ['Αιτίες επίλυσης', []],
    ];

    public function lists(string $list = 'statuses'): void
    {
        $this->guard();
        if (!isset(self::LIST_DEFS[$list])) {
            abort(404);
        }
        $tid = $this->tid();
        Setup::ensure($tid);
        $rows = db()->all('SELECT * FROM ' . Lists::TABLES[$list] . ' WHERE tenant_id = ? ORDER BY sort, id', [$tid]);
        $col = ['statuses' => 'status_id', 'priorities' => 'priority_id', 'types' => 'type_id', 'categories' => 'category_id', 'resolutions' => 'resolution_id'][$list];
        $usage = array_column(db()->all("SELECT {$col} AS id, COUNT(*) AS n FROM tickets WHERE tenant_id = ? AND deleted_at IS NULL GROUP BY {$col}", [$tid]), 'n', 'id');
        view('tickets/settings/lists', $this->nav('lists', ['title' => self::LIST_DEFS[$list][0], 'list' => $list, 'rows' => $rows, 'usage' => $usage]));
    }

    public function saveListItem(string $list, string $id = '0'): void
    {
        $this->guard();
        if (!isset(self::LIST_DEFS[$list])) {
            abort(404);
        }
        $tid = $this->tid();
        $table = Lists::TABLES[$list];
        $row = (int) $id ? db()->first("SELECT * FROM {$table} WHERE id = ? AND tenant_id = ?", [(int) $id, $tid]) : null;
        if ((int) $id && !$row) {
            abort(404);
        }
        $fields = self::LIST_DEFS[$list][1];
        $rules = ['name' => 'required|max:120'];
        if (in_array('color', $fields, true)) {
            $rules['color'] = 'required|color';
        }
        if (in_array('category', $fields, true)) {
            $rules['category'] = 'required|in:' . implode(',', array_keys(Lists::STATUS_CATEGORIES));
        }
        if (in_array('weight', $fields, true)) {
            $rules['weight'] = 'required|integer|between:0,100';
        }
        if (in_array('kind', $fields, true)) {
            $rules['kind'] = 'required|in:' . implode(',', array_keys(Lists::TYPE_KINDS));
        }
        $data = $this->validate($rules);
        $out = ['name' => $data['name'], 'active' => input('active', '1') === '1' ? 1 : 0];
        foreach (['color', 'category', 'weight', 'kind'] as $k) {
            if (isset($data[$k])) {
                $out[$k] = $data[$k];
            }
        }
        if (in_array('pauses_sla', $fields, true)) {
            $out['pauses_sla'] = input('pauses_sla') === '1' ? 1 : 0;
        }
        if (in_array('portal', $fields, true)) {
            $out['portal'] = input('portal') === '1' ? 1 : 0;
        }
        if (in_array('parent_id', $fields, true)) {
            $p = (int) input('parent_id', 0);
            $out['parent_id'] = $p && $p !== (int) ($row['id'] ?? 0) && db()->value("SELECT 1 FROM {$table} WHERE id = ? AND tenant_id = ? AND parent_id IS NULL", [$p, $tid]) ? $p : null;
            $dep = (int) input('department_id', 0);
            $out['department_id'] = $dep && Lists::one('departments', $dep) ? $dep : null;
        }
        if ($row && $list === 'statuses' && $row['category'] !== $out['category'] && db()->value('SELECT 1 FROM tickets WHERE status_id = ? LIMIT 1', [$row['id']])) {
            // αλλαγή κατηγορίας: ενημέρωση της προσωρινής στήλης των tickets
            db()->query('UPDATE tickets SET status_category = ? WHERE status_id = ?', [$out['category'], $row['id']]);
        }
        if ($row) {
            db()->update($table, $out, 'id = ?', [$row['id']]);
            $rid = (int) $row['id'];
        } else {
            $rid = db()->insert($table, $out + ['tenant_id' => $tid, 'sort' => (int) db()->value("SELECT COALESCE(MAX(sort), 0) + 1 FROM {$table} WHERE tenant_id = ?", [$tid])]);
        }
        if (in_array('is_default', $fields, true) && input('is_default') === '1') {
            db()->query("UPDATE {$table} SET is_default = (id = ?) WHERE tenant_id = ?", [$rid, $tid]);
        }
        $this->ensureCategoriesCovered($list, $tid);
        Audit::log('tickets.list_saved', self::LIST_DEFS[$list][0] . ': «' . $out['name'] . '»', null, null, ['list' => $list, 'id' => $rid]);
        Lists::flush();
        if (is_ajax()) {
            json(['ok' => true, 'id' => $rid]);
        }
        Session::toast('success', 'Αποθηκεύτηκε.');
        redirect('/settings/tickets/lists/' . $list);
    }

    /** Κάθε κατηγορία κατάστασης (νέο / ανοιχτό / … / κλειστό) πρέπει να έχει τουλάχιστον μία ενεργή κατάσταση */
    private function ensureCategoriesCovered(string $list, int $tid): void
    {
        if ($list !== 'statuses') {
            return;
        }
        foreach (array_keys(Lists::STATUS_CATEGORIES) as $cat) {
            if (!db()->value('SELECT 1 FROM ticket_statuses WHERE tenant_id = ? AND category = ? AND active = 1', [$tid, $cat])) {
                $first = db()->value('SELECT id FROM ticket_statuses WHERE tenant_id = ? AND category = ? ORDER BY sort LIMIT 1', [$tid, $cat]);
                if ($first) {
                    db()->update('ticket_statuses', ['active' => 1], 'id = ?', [(int) $first]);
                    Session::toast('info', 'Κρατήθηκε ενεργή μία κατάσταση «' . Lists::STATUS_CATEGORIES[$cat][0] . '»: χρειάζεται για τη ροή των tickets.');
                }
            }
        }
    }

    public function sortList(string $list): void
    {
        $this->guard();
        if (!isset(Lists::TABLES[$list])) {
            abort(404);
        }
        $i = 0;
        foreach (array_map('intval', (array) input('ids', [])) as $rid) {
            db()->query('UPDATE ' . Lists::TABLES[$list] . ' SET sort = ? WHERE id = ? AND tenant_id = ?', [++$i, $rid, $this->tid()]);
        }
        Lists::flush();
        json(['ok' => true]);
    }

    public function deleteListItem(string $list, string $id): void
    {
        $this->guard();
        if (!isset(self::LIST_DEFS[$list])) {
            abort(404);
        }
        $tid = $this->tid();
        $table = Lists::TABLES[$list];
        $row = db()->first("SELECT * FROM {$table} WHERE id = ? AND tenant_id = ?", [(int) $id, $tid]) ?? abort(404);
        $col = ['statuses' => 'status_id', 'priorities' => 'priority_id', 'types' => 'type_id', 'categories' => 'category_id', 'resolutions' => 'resolution_id'][$list];
        $used = (int) db()->value("SELECT COUNT(*) FROM tickets WHERE {$col} = ?", [$row['id']]);
        $count = (int) db()->value("SELECT COUNT(*) FROM {$table} WHERE tenant_id = ?", [$tid]);
        if ($used || ($list !== 'categories' && $list !== 'resolutions' && $count <= 1)) {
            db()->update($table, ['active' => 0], 'id = ?', [$row['id']]);
            Session::toast('info', $used ? "Χρησιμοποιείται σε {$used} tickets: απενεργοποιήθηκε αντί να διαγραφεί." : 'Απενεργοποιήθηκε.');
        } else {
            db()->query("DELETE FROM {$table} WHERE id = ?", [$row['id']]);
            if ($list === 'categories') {
                db()->query('UPDATE ticket_categories SET parent_id = NULL WHERE parent_id = ?', [$row['id']]);
            }
            Session::toast('success', 'Διαγράφηκε.');
        }
        $this->ensureCategoriesCovered($list, $tid);
        Audit::log('tickets.list_deleted', self::LIST_DEFS[$list][0] . ': «' . $row['name'] . '»', null, null, ['list' => $list]);
        Lists::flush();
        redirect('/settings/tickets/lists/' . $list);
    }

    // ================================================================== συνεργάτες

    public function agents(): void
    {
        $this->guard();
        $tid = $this->tid();
        $rows = [];
        // κάθε υπεύθυνος μετράει (ticket με δύο υπευθύνους μετράει και στους δύο)
        $open = array_column(db()->all("SELECT a.user_id, COUNT(*) n FROM ticket_assignees a JOIN tickets t ON t.id = a.ticket_id WHERE a.tenant_id = ? AND t.deleted_at IS NULL AND t.status_category IN ('new','open','pending') GROUP BY a.user_id", [$tid]), 'n', 'user_id');
        $deps = [];
        foreach (db()->all('SELECT m.user_id, d.name FROM ticket_department_members m JOIN ticket_departments d ON d.id = m.department_id AND d.tenant_id = ? ORDER BY d.sort', [$tid]) as $r) {
            $deps[(int) $r['user_id']][] = $r['name'];
        }
        $stats = \App\Tickets\Assignees::stats($tid, date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', time() + 1));
        foreach (tenant_members() as $m) {
            $rows[] = ['user' => $m, 'agent' => Assign::agent((int) $m['id']), 'open' => (int) ($open[$m['id']] ?? 0), 'departments' => $deps[(int) $m['id']] ?? [],
                'stats' => $stats['agents'][(int) $m['id']] ?? null];
        }
        view('tickets/settings/agents', $this->nav('agents', ['title' => 'Συνεργάτες', 'rows' => $rows, 'team' => $stats['team']]));
    }

    public function saveAgent(string $uid): void
    {
        $this->guard();
        $tid = $this->tid();
        $memberIds = array_map('intval', array_column(tenant_members(), 'id'));
        $uid = (int) $uid;
        if (!in_array($uid, $memberIds, true)) {
            abort(404);
        }
        $data = $this->validate([
            'status'     => 'required|in:' . implode(',', array_keys(Assign::STATUSES)),
            'away_until' => 'nullable|date',
            'max_open'   => 'nullable|integer|between:0,1000',
            'skills'     => 'nullable|max:500',
            'backup_id'  => 'nullable|integer',
            'signature'  => 'nullable|max:5000',
        ]);
        $shift = [];
        foreach (Hours::DAYS as $d => $_) {
            $from = (string) input("shift_from_$d", '');
            $to = (string) input("shift_to_$d", '');
            if (preg_match('/^\d{2}:\d{2}$/', $from) && preg_match('/^\d{2}:\d{2}$/', $to) && $from < $to) {
                $shift[(string) $d] = [$from, $to];
            }
        }
        $backup = (int) ($data['backup_id'] ?? 0);
        $skills = implode(', ', array_unique(array_filter(array_map(static fn ($s) => mb_strtolower(trim($s)), explode(',', (string) ($data['skills'] ?? ''))))));
        $before = Assign::agent($uid);
        db()->query('INSERT INTO ticket_agents (tenant_id, user_id, skills, max_open, status, away_until, backup_id, shift, signature, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE skills = VALUES(skills), max_open = VALUES(max_open), status = VALUES(status), away_until = VALUES(away_until), backup_id = VALUES(backup_id), shift = VALUES(shift), signature = VALUES(signature), updated_at = VALUES(updated_at)', [
            $tid, $uid, $skills ?: null, (int) ($data['max_open'] ?? 0), $data['status'],
            !empty($data['away_until']) ? date('Y-m-d H:i:s', (int) strtotime((string) $data['away_until'])) : null,
            $backup && $backup !== $uid && in_array($backup, $memberIds, true) ? $backup : null,
            $shift ? json_encode($shift) : null, $data['signature'] ?: null, now(),
        ]);
        $moved = 0;
        if ($data['status'] !== 'available' && $before['status'] === 'available' && input('handover') === '1') {
            $moved = Assign::handOver($uid, $backup ?: null);
        }
        Audit::log('tickets.agent_updated', 'Ρυθμίσεις συνεργάτη #' . $uid, 'user', $uid, ['status' => $data['status'], 'handed_over' => $moved]);
        Session::toast('success', 'Αποθηκεύτηκε.' . ($moved ? " Μεταφέρθηκαν {$moved} tickets." : ''));
        redirect('/settings/tickets/agents');
    }

    // ================================================================== email

    public function email(): void
    {
        $this->guard();
        $tid = $this->tid();
        $boxes = db()->all('SELECT * FROM ticket_mailboxes WHERE tenant_id = ? ORDER BY address', [$tid]);
        $senders = db()->all('SELECT * FROM ticket_senders WHERE tenant_id = ? ORDER BY kind, pattern', [$tid]);
        $values = [];
        foreach (Mailboxes::SETTINGS as $k => $_) {
            $values[$k] = Mailboxes::setting($k, $tid);
        }
        $recent = db()->all('SELECT s.*, t.number FROM ticket_mail_seen s JOIN ticket_mailboxes b ON b.id = s.mailbox_id AND b.tenant_id = ? LEFT JOIN tickets t ON t.id = s.ticket_id ORDER BY s.created_at DESC LIMIT 25', [$tid]);
        view('tickets/settings/email', $this->nav('email', [
            'title' => 'Email & mailbox', 'boxes' => $boxes, 'senders' => $senders, 'values' => $values, 'recent' => $recent, 'stats' => Mailboxes::stats($tid),
            'msConfigured' => \App\Integrations\Microsoft::configured(), 'fake' => Mailboxes::fake(),
        ]));
    }

    public function saveEmailSettings(): void
    {
        $this->guard();
        $input = [];
        $rules = [];
        foreach (Mailboxes::SETTINGS as $k => [$def, , $rule]) {
            $input[$k] = isset($_POST[$k]) ? trim((string) $_POST[$k]) : (str_contains($rule, 'in:0,1') ? '0' : $def);
            $rules[$k] = $rule;
        }
        $v = new Validator($input, $rules);
        if ($v->fails()) {
            Session::flash('_errors', $v->errors());
            Session::toast('error', 'Ελέγξτε τα πεδία.');
            back();
        }
        if (!str_contains($input['subject_format'], '{number}')) {
            Session::flash('_errors', ['subject_format' => 'Η μορφή θέματος πρέπει να περιέχει {number} για να συνδέονται οι απαντήσεις με το ticket.']);
            back();
        }
        $tid = $this->tid();
        foreach ($input as $k => $val) {
            if (Mailboxes::setting($k, $tid) !== $val) {
                \App\Core\Tenant::setSetting('tickets_mail_' . $k, $val, $tid);
            }
        }
        Session::toast('success', 'Οι ρυθμίσεις email αποθηκεύτηκαν.');
        redirect('/settings/tickets/email');
    }

    public function saveMailbox(string $id = '0'): void
    {
        $this->guard();
        $tid = $this->tid();
        $box = (int) $id ? Mailboxes::find((int) $id, $tid) : null;
        if ((int) $id && !$box) {
            abort(404);
        }
        $provider = (string) input('provider', 'graph');
        $rules = [
            'address'       => 'required|email|max:190',
            'name'          => 'nullable|max:120',
            'department_id' => 'nullable|integer',
            'provider'      => 'required|in:graph,imap',
            'poll_minutes'  => 'required|integer|between:1,1440',
            'after_import'  => 'required|in:read,keep',
            'type_id'       => 'nullable|integer',
            'priority_id'   => 'nullable|integer',
            'signature'     => 'nullable|max:2000',
            'auto_reply'    => 'required|in:default,off',
            'layout_id'     => 'nullable|integer',
        ];
        if ($provider === 'imap') {
            $rules += [
                'imap_host' => 'required|max:190', 'imap_port' => 'required|integer|between:1,65535', 'imap_secure' => 'required|in:ssl,tls,none',
                'imap_user' => 'required|max:190', 'imap_folder' => 'nullable|max:120',
                'smtp_host' => 'nullable|max:190', 'smtp_port' => 'nullable|integer|between:1,65535', 'smtp_secure' => 'nullable|in:ssl,tls,none', 'smtp_user' => 'nullable|max:190',
            ];
        }
        $data = $this->validate($rules);
        $address = mb_strtolower($data['address']);
        if (db()->value('SELECT 1 FROM ticket_mailboxes WHERE tenant_id = ? AND address = ? AND id <> ?', [$tid, $address, (int) ($box['id'] ?? 0)])) {
            $this->failField('address', 'Το mailbox υπάρχει ήδη.');
        }
        foreach (['imap_host', 'smtp_host'] as $h) {
            if (!empty($data[$h]) && !$this->safeHost((string) $data[$h])) {
                $this->failField($h, 'Μη επιτρεπτός διακομιστής (τοπική ή ιδιωτική διεύθυνση).');
            }
        }
        $row = [
            'address' => $address, 'name' => $data['name'] ?: null,
            'department_id' => !empty($data['department_id']) && Lists::one('departments', (int) $data['department_id']) ? (int) $data['department_id'] : null,
            'type_id' => !empty($data['type_id']) && Lists::one('types', (int) $data['type_id']) ? (int) $data['type_id'] : null,
            'priority_id' => !empty($data['priority_id']) && Lists::one('priorities', (int) $data['priority_id']) ? (int) $data['priority_id'] : null,
            // υπογραφή: απλό κείμενο (στην αποστολή γίνεται escape και αλλαγές γραμμής)
            'signature' => trim(strip_tags((string) ($data['signature'] ?? ''))) ?: null, 'auto_reply' => $data['auto_reply'],
            'layout_id' => !empty($data['layout_id']) && \App\Tickets\EmailLayouts::find((int) $data['layout_id'], $tid) ? (int) $data['layout_id'] : null,
            'provider' => $provider, 'poll_minutes' => (int) $data['poll_minutes'], 'after_import' => $data['after_import'],
            'create_tickets' => input('create_tickets', '1') === '1' ? 1 : 0, 'active' => input('active', '1') === '1' ? 1 : 0, 'updated_at' => now(),
        ];
        if ($provider === 'imap') {
            $row += [
                'imap_host' => $data['imap_host'], 'imap_port' => (int) $data['imap_port'], 'imap_secure' => $data['imap_secure'], 'imap_user' => $data['imap_user'],
                'imap_folder' => $data['imap_folder'] ?: 'INBOX', 'smtp_host' => $data['smtp_host'] ?: null, 'smtp_port' => (int) ($data['smtp_port'] ?: 587) ?: null,
                'smtp_secure' => $data['smtp_secure'] ?: 'tls', 'smtp_user' => $data['smtp_user'] ?: null,
            ];
            // Κωδικοί: αλλάζουν μόνο αν συμπληρωθούν (αποθηκεύονται κρυπτογραφημένοι)
            foreach (['imap_pass', 'smtp_pass'] as $p) {
                $val = (string) input($p, '');
                if ($val !== '') {
                    $row[$p] = Crypto::encrypt($val);
                }
            }
            if (!$box && empty($row['imap_pass'])) {
                $this->failField('imap_pass', 'Συμπληρώστε τον κωδικό IMAP.');
            }
        }
        if ($box) {
            db()->update('ticket_mailboxes', $row, 'id = ?', [$box['id']]);
            $bid = (int) $box['id'];
        } else {
            $bid = db()->insert('ticket_mailboxes', $row + ['tenant_id' => $tid, 'created_at' => now()]);
        }
        Audit::log($box ? 'tickets.mailbox_updated' : 'tickets.mailbox_created', "Mailbox tickets {$address}", null, null, ['mailbox_id' => $bid, 'provider' => $provider]);
        Session::toast('success', 'Το mailbox αποθηκεύτηκε. Πατήστε «Δοκιμή» για έλεγχο σύνδεσης.');
        redirect('/settings/tickets/email');
    }

    private function failField(string $field, string $message): never
    {
        Session::flash('_errors', [$field => $message]);
        Session::flash('_old', array_diff_key($_POST, ['_token' => 1, 'imap_pass' => 1, 'smtp_pass' => 1]));
        Session::toast('error', $message);
        back();
    }

    /** Όχι localhost / ιδιωτικές διευθύνσεις (εκτός τοπικής ανάπτυξης) */
    private function safeHost(string $host): bool
    {
        if (!preg_match('/^[a-z0-9.\-]+$/i', $host)) {
            return false;
        }
        if (config('app.env') === 'local') {
            return true;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return (bool) $ips;
    }

    public function mailboxAction(string $id): void
    {
        $this->guard();
        $box = Mailboxes::find((int) $id, $this->tid()) ?? abort(404);
        $action = (string) input('action', '');
        try {
            $msg = match ($action) {
                'test' => Mailboxes::test($box),
                'poll' => (static function () use ($box) {
                    [$in, $skip] = Mailboxes::poll($box);
                    return "Εισήχθησαν {$in} email" . ($skip ? ", αγνοήθηκαν {$skip} (αυτόματα, αποκλεισμένα ή διπλά)." : '.');
                })(),
                'toggle' => (static function () use ($box) {
                    $on = (int) $box['active'] ? 0 : 1;
                    db()->update('ticket_mailboxes', ['active' => $on, 'last_error' => $on ? $box['last_error'] : null, 'updated_at' => now()], 'id = ?', [$box['id']]);
                    Audit::log('tickets.mailbox_updated', ($on ? 'Ενεργοποίηση' : 'Απενεργοποίηση') . " mailbox tickets {$box['address']}", null, null, ['mailbox_id' => (int) $box['id'], 'active' => $on]);
                    return $on ? 'Το mailbox ενεργοποιήθηκε.' : 'Το mailbox απενεργοποιήθηκε: δεν ελέγχεται και οι απαντήσεις φεύγουν από το mailbox του τμήματος ή τις γενικές ρυθμίσεις.';
                })(),
                'delete' => (static function () use ($box) {
                    db()->query('DELETE FROM ticket_mail_seen WHERE mailbox_id = ?', [$box['id']]);
                    db()->query('DELETE FROM ticket_mailboxes WHERE id = ?', [$box['id']]);
                    db()->query('UPDATE tickets SET mailbox_id = NULL WHERE mailbox_id = ?', [$box['id']]);
                    Audit::log('tickets.mailbox_deleted', "Διαγραφή mailbox tickets {$box['address']}");
                    return 'Το mailbox αφαιρέθηκε. Τα tickets του μένουν.';
                })(),
                default => throw new \RuntimeException('Άγνωστη ενέργεια.'),
            };
            json(['ok' => true, 'message' => $msg]);
        } catch (Throwable $e) {
            json(['error' => $e->getMessage()], 422);
        }
    }

    // ================================================================== αρχείο email

    public const LOG_IN = ['imported' => ['Νέο ticket', '#10b981'], 'appended' => ['Απάντηση σε ticket', '#3b82f6'], 'duplicate' => ['Διπλό', '#94a3b8'],
        'blocked' => ['Αποκλεισμένος', '#ef4444'], 'auto' => ['Αυτόματο email', '#94a3b8'], 'bounce' => ['Επιστροφή (bounce)', '#f59e0b'], 'loop' => ['Βρόχος', '#f59e0b'],
        'limit' => ['Όριο αποστολέα', '#f59e0b'], 'rejected' => ['Απορρίφθηκε', '#ef4444'], 'error' => ['Σφάλμα', '#ef4444']];
    public const LOG_OUT = ['sent' => ['Στάλθηκε', '#10b981'], 'failed' => ['Απέτυχε', '#ef4444'], 'scheduled' => ['Προγραμματισμένο', '#3b82f6'], 'cancelled' => ['Ακυρώθηκε', '#94a3b8']];

    /** Όλα τα εισερχόμενα (ticket_mail_seen) και εξερχόμενα (ticket_messages) με φίλτρα */
    public function mailLog(): void
    {
        $this->guard();
        $tid = $this->tid();
        $f = [
            'dir' => in_array(input('dir'), ['in', 'out'], true) ? (string) input('dir') : '',
            'status' => (string) input('status', ''), 'box' => (int) input('box', 0), 'q' => trim((string) input('q', '')),
            'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('from')) ? (string) input('from') : '',
            'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('to')) ? (string) input('to') : '',
        ];
        $page = max(1, (int) input('page', 1));
        $per = 50;
        $parts = [];
        $params = [];
        if ($f['dir'] !== 'out' && ($f['status'] === '' || isset(self::LOG_IN[$f['status']]))) {
            $w = ['b.tenant_id = ?'];
            $p = [$tid];
            if ($f['status'] !== '') { $w[] = 's.result = ?'; $p[] = $f['status']; }
            if ($f['box']) { $w[] = 's.mailbox_id = ?'; $p[] = $f['box']; }
            if ($f['q'] !== '') { $w[] = '(s.from_email LIKE ? OR s.subject LIKE ? OR t.number = ?)'; array_push($p, '%' . $f['q'] . '%', '%' . $f['q'] . '%', $f['q']); }
            if ($f['from'] !== '') { $w[] = 's.created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
            if ($f['to'] !== '') { $w[] = 's.created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
            $parts[] = "SELECT 'in' AS dir, s.created_at AS at, s.mailbox_id, b.address AS box, s.from_email AS address, s.subject, s.result AS status, s.detail,
                    s.ticket_id, t.number, NULL AS msg_id, s.message_id FROM ticket_mail_seen s JOIN ticket_mailboxes b ON b.id = s.mailbox_id
                    LEFT JOIN tickets t ON t.id = s.ticket_id WHERE " . implode(' AND ', $w);
            $params = array_merge($params, $p);
        }
        if ($f['dir'] !== 'in' && ($f['status'] === '' || isset(self::LOG_OUT[$f['status']]))) {
            $w = ['m.tenant_id = ?', 'm.mail_status IS NOT NULL', 'm.deleted_at IS NULL'];
            $p = [$tid];
            if ($f['status'] !== '') { $w[] = 'm.mail_status = ?'; $p[] = $f['status']; }
            if ($f['box']) { $w[] = 'm.mailbox_id = ?'; $p[] = $f['box']; }
            if ($f['q'] !== '') { $w[] = '(m.to_list LIKE ? OR m.subject LIKE ? OR t.subject LIKE ? OR t.number = ?)'; array_push($p, '%' . $f['q'] . '%', '%' . $f['q'] . '%', '%' . $f['q'] . '%', $f['q']); }
            if ($f['from'] !== '') { $w[] = 'm.created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
            if ($f['to'] !== '') { $w[] = 'm.created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
            $parts[] = "SELECT 'out' AS dir, COALESCE(m.sent_at, m.scheduled_at, m.created_at) AS at, m.mailbox_id, b.address AS box, m.to_list AS address,
                    COALESCE(m.subject, t.subject) AS subject, m.mail_status AS status, m.mail_error AS detail, m.ticket_id, t.number, m.id AS msg_id, m.message_id
                    FROM ticket_messages m JOIN tickets t ON t.id = m.ticket_id AND t.deleted_at IS NULL LEFT JOIN ticket_mailboxes b ON b.id = m.mailbox_id
                    WHERE " . implode(' AND ', $w);
            $params = array_merge($params, $p);
        }
        $rows = [];
        $total = 0;
        if ($parts) {
            $sql = implode(' UNION ALL ', $parts);
            $total = (int) db()->value("SELECT COUNT(*) FROM ($sql) x", $params);
            $rows = db()->all("SELECT * FROM ($sql) x ORDER BY at DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per), $params);
        }
        $week = date('Y-m-d H:i:s', time() - 7 * 86400);
        $summary = [
            'in' => (int) db()->value("SELECT COUNT(*) FROM ticket_mail_seen s JOIN ticket_mailboxes b ON b.id = s.mailbox_id AND b.tenant_id = ? WHERE s.created_at >= ? AND s.result IN ('imported','appended')", [$tid, $week]),
            'skipped' => (int) db()->value("SELECT COUNT(*) FROM ticket_mail_seen s JOIN ticket_mailboxes b ON b.id = s.mailbox_id AND b.tenant_id = ? WHERE s.created_at >= ? AND s.result NOT IN ('imported','appended')", [$tid, $week]),
            'out' => (int) db()->value("SELECT COUNT(*) FROM ticket_messages WHERE tenant_id = ? AND mail_status = 'sent' AND created_at >= ?", [$tid, $week]),
            'failed' => (int) db()->value("SELECT COUNT(*) FROM ticket_messages m JOIN tickets t ON t.id = m.ticket_id AND t.deleted_at IS NULL WHERE m.tenant_id = ? AND m.mail_status = 'failed' AND m.deleted_at IS NULL", [$tid]),
        ];
        view('tickets/settings/maillog', $this->nav('maillog', [
            'title' => 'Αρχείο email', 'rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'filters' => $f, 'summary' => $summary,
            'boxes' => db()->all('SELECT id, address FROM ticket_mailboxes WHERE tenant_id = ? ORDER BY address', [$tid]),
        ]));
    }

    /** Επανάληψη αποστολής για επιλεγμένα (ή όλα τα) αποτυχημένα εξερχόμενα, έως 25 τη φορά */
    public function retryMail(): void
    {
        $this->guard();
        $tid = $this->tid();
        $ids = array_slice(array_filter(array_map('intval', (array) input('ids', []))), 0, 25);
        $sql = "SELECT m.* FROM ticket_messages m JOIN tickets t ON t.id = m.ticket_id AND t.deleted_at IS NULL
                WHERE m.tenant_id = ? AND m.mail_status = 'failed' AND m.kind IN ('reply','forward','system') AND m.deleted_at IS NULL";
        $rows = $ids
            ? db()->all($sql . ' AND m.id IN (' . implode(',', $ids) . ') ORDER BY m.id', [$tid])
            : (input('all') === '1' ? db()->all($sql . ' ORDER BY m.id DESC LIMIT 25', [$tid]) : []);
        $ok = 0;
        $fail = 0;
        foreach ($rows as $m) {
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$m['ticket_id']]);
            if ($t && \App\Tickets\Outbound::deliver($t, $m)) {
                $ok++;
            } else {
                $fail++;
            }
        }
        Audit::log('tickets.mail_retry', "Επανάληψη αποστολής email tickets: {$ok} στάλθηκαν, {$fail} απέτυχαν", null, null, ['messages' => array_column($rows, 'id')]);
        Session::toast($fail ? 'error' : 'success', $rows ? "Στάλθηκαν {$ok}" . ($fail ? ", απέτυχαν ξανά {$fail} (δείτε το σφάλμα)." : '.') : 'Δεν επιλέχθηκε κανένα αποτυχημένο email.');
        back();
    }

    public function saveSender(): void
    {
        $this->guard();
        $tid = $this->tid();
        if ($del = (int) input('delete', 0)) {
            db()->query('DELETE FROM ticket_senders WHERE id = ? AND tenant_id = ?', [$del, $tid]);
            redirect('/settings/tickets/email#senders');
        }
        $pattern = mb_strtolower(trim((string) input('pattern', '')));
        $kind = input('kind') === 'allow' ? 'allow' : 'block';
        if (!filter_var($pattern, FILTER_VALIDATE_EMAIL) && !preg_match('/^@[a-z0-9.\-]+\.[a-z]{2,}$/', $pattern)) {
            $this->failField('pattern', 'Δώστε email (user@example.com) ή domain (@example.com).');
        }
        db()->query('DELETE FROM ticket_senders WHERE tenant_id = ? AND pattern = ?', [$tid, $pattern]);
        db()->insert('ticket_senders', ['tenant_id' => $tid, 'pattern' => $pattern, 'kind' => $kind, 'note' => mb_substr(trim((string) input('note', '')), 0, 190) ?: null, 'created_at' => now()]);
        Audit::log('tickets.sender_saved', ($kind === 'block' ? 'Αποκλεισμός' : 'Αποδεκτός') . " αποστολέας {$pattern}");
        Session::toast('success', 'Αποθηκεύτηκε.');
        redirect('/settings/tickets/email#senders');
    }

    // ================================================================== πρότυπα

    public function templates(): void
    {
        $this->guard();
        $tid = $this->tid();
        $rows = db()->all('SELECT * FROM ticket_templates WHERE tenant_id = ? ORDER BY `key`, department_id, language', [$tid]);
        $macros = db()->all('SELECT m.*, u.name AS owner_name FROM ticket_macros m LEFT JOIN users u ON u.id = m.owner_id WHERE m.tenant_id = ? ORDER BY m.scope, m.sort, m.name', [$tid]);
        view('tickets/settings/templates', $this->nav('templates', ['title' => 'Πρότυπα email', 'rows' => $rows, 'macros' => $macros]));
    }

    public function saveTemplate(): void
    {
        $this->guard();
        $tid = $this->tid();
        $data = $this->validate([
            'key' => 'required|in:' . implode(',', array_keys(Templates::DEFAULTS)),
            'department_id' => 'nullable|integer',
            'language' => 'required|in:el,en',
            'subject' => 'required|max:255',
            'body' => 'required|max:20000',
        ]);
        $dep = !empty($data['department_id']) && Lists::one('departments', (int) $data['department_id']) ? (int) $data['department_id'] : null;
        $existing = db()->value('SELECT id FROM ticket_templates WHERE tenant_id = ? AND `key` = ? AND language = ? AND ' . ($dep ? 'department_id = ?' : 'department_id IS NULL'),
            array_merge([$tid, $data['key'], $data['language']], $dep ? [$dep] : []));
        $row = ['subject' => $data['subject'], 'body' => $data['body'], 'active' => input('active', '1') === '1' ? 1 : 0, 'updated_at' => now()];
        if ($existing) {
            db()->update('ticket_templates', $row, 'id = ?', [(int) $existing]);
        } else {
            db()->insert('ticket_templates', $row + ['tenant_id' => $tid, 'key' => $data['key'], 'department_id' => $dep, 'language' => $data['language']]);
        }
        Audit::log('tickets.template_saved', 'Πρότυπο email «' . Templates::DEFAULTS[$data['key']][0] . '»', null, null, ['department_id' => $dep, 'language' => $data['language']]);
        $bad = \App\Tickets\Vars::unknown($data['subject'] . ' ' . $data['body'], $tid);
        Session::toast($bad ? 'error' : 'success', 'Το πρότυπο αποθηκεύτηκε.' . ($bad ? ' Άγνωστες μεταβλητές (θα μείνουν κενές): {{' . implode('}}, {{', $bad) . '}}' : ''));
        redirect('/settings/tickets/templates');
    }

    public function resetTemplate(string $id): void
    {
        $this->guard();
        db()->query('DELETE FROM ticket_templates WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]);
        Session::toast('success', 'Επαναφέρθηκε η προεπιλογή.');
        redirect('/settings/tickets/templates');
    }
}

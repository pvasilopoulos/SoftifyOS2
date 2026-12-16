<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use App\Crm\CustomFields;
use App\Crm\Events;
use App\Crm\Lists;
use App\Crm\Tags;

/**
 * CRM REST API v1 — /api/v1/crm/*
 *
 * Αυθεντικοποίηση: "Authorization: Bearer <token>" (token δεμένο σε οργανισμό ή header "X-Tenant: <slug|id>").
 * Απαντήσεις: {data, meta} · 404 για εγγραφές εκτός οργανισμού/ορατότητας · 422 {errors} σε σφάλματα επικύρωσης.
 * Κάθε αλλαγή καταγράφεται (Audit) και εκπέμπει συμβάν (Events → αυτοματισμοί & webhooks) όπως η web εφαρμογή.
 */
final class CrmApiController extends CrmController
{
    private const INTS = ['id', 'company_id', 'contact_id', 'deal_id', 'owner_id', 'created_by', 'assigned_to', 'source_id', 'industry_id',
        'lost_reason_id', 'pipeline_id', 'stage_id', 'lead_score', 'employees', 'probability', 'position', 'duration_min',
        'automation_id', 'product_id', 'document_id', 'rotting_days', 'contacts_count'];
    private const FLOATS = ['amount', 'annual_revenue', 'price', 'cost', 'vat_rate', 'subtotal', 'discount_total', 'vat_total', 'total',
        'amount_paid', 'quantity', 'unit_price', 'discount_pct', 'line_net', 'line_vat', 'line_total'];
    private const BOOLS = ['do_not_contact', 'active', 'is_default'];
    private const HIDDEN = ['tenant_id', 'deleted_at'];

    private const CONTACT_RULES = [
        'first_name'     => 'required|max:100',
        'last_name'      => 'nullable|max:100',
        'email'          => 'nullable|email|max:190',
        'phone'          => 'nullable|max:40',
        'mobile'         => 'nullable|max:40',
        'job_title'      => 'nullable|max:100',
        'company_id'     => 'nullable|integer',
        'lifecycle'      => 'nullable|in:lead,prospect,customer,partner,inactive',
        'lead_score'     => 'nullable|between:0,100',
        'source_id'      => 'nullable|integer',
        'address'        => 'nullable|max:190',
        'city'           => 'nullable|max:100',
        'birthday'       => 'nullable|date',
        'notes'          => 'nullable|max:10000',
        'do_not_contact' => 'nullable|in:0,1',
        'owner_id'       => 'nullable|integer',
    ];

    private const COMPANY_RULES = [
        'name'           => 'required|max:190',
        'vat_number'     => 'nullable|max:30',
        'tax_office'     => 'nullable|max:100',
        'industry_id'    => 'nullable|integer',
        'source_id'      => 'nullable|integer',
        'email'          => 'nullable|email|max:190',
        'phone'          => 'nullable|max:40',
        'website'        => 'nullable|url|max:190',
        'address'        => 'nullable|max:190',
        'city'           => 'nullable|max:100',
        'postal_code'    => 'nullable|max:20',
        'country'        => 'nullable|max:80',
        'employees'      => 'nullable|integer',
        'annual_revenue' => 'nullable|numeric',
        'description'    => 'nullable|max:10000',
        'owner_id'       => 'nullable|integer',
    ];

    private const DEAL_RULES = [
        'title'          => 'required|max:190',
        'pipeline_id'    => 'nullable|integer',
        'stage_id'       => 'nullable|integer',
        'company_id'     => 'nullable|integer',
        'contact_id'     => 'nullable|integer',
        'amount'         => 'nullable|numeric',
        'currency'       => 'nullable|max:3',
        'probability'    => 'nullable|between:0,100',
        'expected_close' => 'nullable|date',
        'lost_reason_id' => 'nullable|integer',
        'lost_note'      => 'nullable|max:255',
        'source_id'      => 'nullable|integer',
        'priority'       => 'nullable|in:low,normal,high',
        'description'    => 'nullable|max:10000',
        'owner_id'       => 'nullable|integer',
    ];

    /** Πώς επαληθεύονται τα συσχετισμένα ids */
    private const RELATIONS = [
        'company_id'     => 'company',
        'contact_id'     => 'contact',
        'deal_id'        => 'deal',
        'owner_id'       => 'user',
        'assigned_to'    => 'user',
        'source_id'      => 'list:source',
        'industry_id'    => 'list:industry',
        'lost_reason_id' => 'list:lost_reason',
    ];

    private ?array $body = null;

    // =====================================================================
    // Επαφές
    // =====================================================================
    public function listContacts(): void
    {
        $where = ['c.tenant_id = ?', 'c.deleted_at IS NULL'];
        $params = [$this->tid()];
        $this->scoped($where, $params, 'c.owner_id');

        if (($q = $this->q()) !== null) {
            $where[] = "(CONCAT_WS(' ', c.first_name, c.last_name) LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.mobile LIKE ? OR co.name LIKE ?)";
            array_push($params, $q, $q, $q, $q, $q);
        }
        if (array_key_exists($lc = (string) input('lifecycle', ''), lifecycle_options())) {
            $where[] = 'c.lifecycle = ?';
            $params[] = $lc;
        }
        $this->filterInt($where, $params, 'c.company_id', 'company_id');
        $this->filterInt($where, $params, 'c.source_id', 'source_id');
        $this->filterOwner($where, $params, 'c.owner_id', 'owner_id');
        $this->filterTag($where, $params, 'contact', 'c.id');
        $this->filterUpdated($where, $params, 'c');

        $this->respondList(
            'contact',
            'FROM crm_contacts c LEFT JOIN crm_companies co ON co.id = c.company_id LEFT JOIN users u ON u.id = c.owner_id WHERE ' . implode(' AND ', $where),
            $params,
            'c.*, co.name AS company_name, u.name AS owner_name',
            ['created_at' => 'c.created_at', 'updated_at' => 'COALESCE(c.updated_at, c.created_at)', 'name' => 'c.first_name', 'last_activity_at' => 'c.last_activity_at', 'lead_score' => 'c.lead_score']
        );
    }

    public function showContact(string $id): void
    {
        $row = $this->findScoped('crm_contacts', (int) $id);
        json(['data' => $this->presentOne('contact', (int) $row['id'])]);
    }

    public function createContact(): void
    {
        $this->authorize('crm.contacts.create');
        $data = $this->check(self::CONTACT_RULES, false);
        $errors = [];
        $data = $this->relations($data, $errors);
        [$custom, $cfErrors] = $this->customInput('contact', null);
        $this->failIf($errors + $cfErrors);

        $data['lifecycle'] ??= 'lead';
        $data['lead_score'] = (int) ($data['lead_score'] ?? 0);
        $data['do_not_contact'] = (int) ($data['do_not_contact'] ?? 0);
        $data['email'] = $data['email'] ? mb_strtolower($data['email']) : null;
        if (!array_key_exists('owner_id', $this->body())) {
            $data['owner_id'] = $this->userId();
        }
        $data += ['tenant_id' => $this->tid(), 'created_by' => $this->userId(), 'created_at' => now()];

        $id = db()->insert('crm_contacts', $data);
        CustomFields::save('contact', $id, $custom);
        $this->syncTags('contact', $id);

        $name = trim($data['first_name'] . ' ' . ($data['last_name'] ?? ''));
        Audit::log('crm.contact_created', "Νέα επαφή: {$name}", 'contact', $id, $this->via());
        Events::emit('contact.created', 'contact', $id, $this->payload('contact', $id));
        json(['data' => $this->presentOne('contact', $id)], 201);
    }

    public function updateContact(string $id): void
    {
        $this->authorize('crm.contacts.edit');
        $before = $this->findScoped('crm_contacts', (int) $id);
        $data = $this->check(self::CONTACT_RULES, true);
        $errors = [];
        $data = $this->relations($data, $errors);
        [$custom, $cfErrors] = $this->customInput('contact', (int) $before['id']);
        $this->failIf($errors + $cfErrors);

        foreach (['lifecycle', 'lead_score', 'do_not_contact'] as $k) {
            if (array_key_exists($k, $data) && $data[$k] === null) {
                $data[$k] = $k === 'lifecycle' ? $before['lifecycle'] : 0;
            }
        }
        if (array_key_exists('email', $data) && $data['email']) {
            $data['email'] = mb_strtolower($data['email']);
        }
        $this->applyUpdate('contact', $before, $data, $custom, function (array $after) {
            return 'Ενημέρωση επαφής: ' . trim($after['first_name'] . ' ' . $after['last_name']);
        });
    }

    public function deleteContact(string $id): void
    {
        $this->authorize('crm.contacts.delete');
        $c = $this->findScoped('crm_contacts', (int) $id);
        db()->update('crm_contacts', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        Audit::log('crm.contact_deleted', 'Διαγραφή επαφής: ' . trim($c['first_name'] . ' ' . $c['last_name']), 'contact', $c['id'], $this->via());
        Events::emit('contact.deleted', 'contact', (int) $c['id'], $c);
        json(['data' => ['id' => (int) $c['id'], 'deleted' => true]]);
    }

    // =====================================================================
    // Πελάτες (crm_companies)
    // =====================================================================
    public function listCompanys(): void
    {
        $where = ['c.tenant_id = ?', 'c.deleted_at IS NULL'];
        $params = [$this->tid()];
        $this->scoped($where, $params, 'c.owner_id');

        if (($q = $this->q()) !== null) {
            $where[] = '(c.name LIKE ? OR c.vat_number LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.city LIKE ?)';
            array_push($params, $q, $q, $q, $q, $q);
        }
        $this->filterInt($where, $params, 'c.industry_id', 'industry_id');
        $this->filterInt($where, $params, 'c.source_id', 'source_id');
        $this->filterOwner($where, $params, 'c.owner_id', 'owner_id');
        $this->filterTag($where, $params, 'company', 'c.id');
        $this->filterUpdated($where, $params, 'c');
        if (($city = trim((string) input('city', ''))) !== '') {
            $where[] = 'c.city = ?';
            $params[] = $city;
        }

        $this->respondList(
            'company',
            'FROM crm_companies c LEFT JOIN users u ON u.id = c.owner_id WHERE ' . implode(' AND ', $where),
            $params,
            'c.*, u.name AS owner_name',
            ['created_at' => 'c.created_at', 'updated_at' => 'COALESCE(c.updated_at, c.created_at)', 'name' => 'c.name', 'annual_revenue' => 'c.annual_revenue', 'employees' => 'c.employees']
        );
    }

    public function showCompany(string $id): void
    {
        $row = $this->findScoped('crm_companies', (int) $id);
        json(['data' => $this->presentOne('company', (int) $row['id'])]);
    }

    public function createCompany(): void
    {
        $this->authorize('crm.companies.create');
        $data = $this->check(self::COMPANY_RULES, false);
        $errors = [];
        $data = $this->relations($data, $errors);
        [$custom, $cfErrors] = $this->customInput('company', null);
        $this->failIf($errors + $cfErrors);

        $data = $this->normalizeCompany($data);
        if (!array_key_exists('owner_id', $this->body())) {
            $data['owner_id'] = $this->userId();
        }
        if (!array_key_exists('country', $this->body())) {
            unset($data['country']); // προεπιλογή της βάσης
        }
        $data += ['tenant_id' => $this->tid(), 'created_by' => $this->userId(), 'created_at' => now()];

        $id = db()->insert('crm_companies', $data);
        CustomFields::save('company', $id, $custom);
        $this->syncTags('company', $id);

        Audit::log('crm.company_created', "Νέος πελάτης: {$data['name']}", 'company', $id, $this->via());
        Events::emit('company.created', 'company', $id, $this->payload('company', $id));
        json(['data' => $this->presentOne('company', $id)], 201);
    }

    public function updateCompany(string $id): void
    {
        $this->authorize('crm.companies.edit');
        $before = $this->findScoped('crm_companies', (int) $id);
        $data = $this->check(self::COMPANY_RULES, true);
        $errors = [];
        $data = $this->relations($data, $errors);
        [$custom, $cfErrors] = $this->customInput('company', (int) $before['id']);
        $this->failIf($errors + $cfErrors);

        $data = $this->normalizeCompany($data);
        $this->applyUpdate('company', $before, $data, $custom, static fn (array $after) => 'Ενημέρωση πελάτη: ' . $after['name']);
    }

    public function deleteCompany(string $id): void
    {
        $this->authorize('crm.companies.delete');
        $c = $this->findScoped('crm_companies', (int) $id);
        db()->update('crm_companies', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$c['id'], $this->tid()]);
        Audit::log('crm.company_deleted', 'Διαγραφή πελάτη: ' . $c['name'], 'company', $c['id'], $this->via());
        Events::emit('company.deleted', 'company', (int) $c['id'], $c);
        json(['data' => ['id' => (int) $c['id'], 'deleted' => true]]);
    }

    // =====================================================================
    // Ευκαιρίες
    // =====================================================================
    public function listDeals(): void
    {
        $where = ['d.tenant_id = ?', 'd.deleted_at IS NULL'];
        $params = [$this->tid()];
        $this->scoped($where, $params, 'd.owner_id');

        if (($q = $this->q()) !== null) {
            $where[] = '(d.title LIKE ? OR co.name LIKE ?)';
            array_push($params, $q, $q);
        }
        if (in_array($st = (string) input('status', ''), ['open', 'won', 'lost'], true)) {
            $where[] = 'd.status = ?';
            $params[] = $st;
        }
        if (in_array($pr = (string) input('priority', ''), ['low', 'normal', 'high'], true)) {
            $where[] = 'd.priority = ?';
            $params[] = $pr;
        }
        foreach (['pipeline_id', 'stage_id', 'company_id', 'contact_id', 'source_id'] as $f) {
            $this->filterInt($where, $params, "d.{$f}", $f);
        }
        $this->filterOwner($where, $params, 'd.owner_id', 'owner_id');
        $this->filterTag($where, $params, 'deal', 'd.id');
        $this->filterUpdated($where, $params, 'd');

        $this->respondList(
            'deal',
            self::DEAL_FROM . ' WHERE ' . implode(' AND ', $where),
            $params,
            self::DEAL_SELECT,
            ['created_at' => 'd.created_at', 'updated_at' => 'COALESCE(d.updated_at, d.created_at)', 'amount' => 'd.amount', 'expected_close' => 'd.expected_close', 'title' => 'd.title']
        );
    }

    public function showDeal(string $id): void
    {
        $row = $this->findScoped('crm_deals', (int) $id);
        json(['data' => $this->presentOne('deal', (int) $row['id'])]);
    }

    public function createDeal(): void
    {
        $this->authorize('crm.deals.create');
        $data = $this->check(self::DEAL_RULES, false);
        $errors = [];
        $data = $this->relations($data, $errors);
        [$custom, $cfErrors] = $this->customInput('deal', null);

        $stage = $this->resolveStage($data['stage_id'] ?? null, $data['pipeline_id'] ?? null, null, $errors);
        $this->failIf($errors + $cfErrors);

        $data = $this->normalizeDeal($data, $errors);
        $this->failIf($errors);
        $now = now();
        $data['pipeline_id'] = (int) $stage['pipeline_id'];
        $data['stage_id'] = (int) $stage['id'];
        $data['status'] = $stage['kind'];
        $data['closed_at'] = $stage['kind'] === 'open' ? null : $now;
        $data['stage_changed_at'] = $now;
        $data['amount'] ??= 0;
        $data['currency'] ??= (string) tenant_setting('currency', 'EUR');
        $data['priority'] ??= 'normal';
        if (!array_key_exists('owner_id', $this->body())) {
            $data['owner_id'] = $this->userId();
        }
        $data += ['tenant_id' => $this->tid(), 'created_by' => $this->userId(), 'created_at' => $now];

        $id = db()->insert('crm_deals', $data);
        CustomFields::save('deal', $id, $custom);
        $this->syncTags('deal', $id);

        Audit::log('crm.deal_created', "Νέα ευκαιρία: {$data['title']}", 'deal', $id, $this->via());
        Events::emit('deal.created', 'deal', $id, $this->payload('deal', $id));
        json(['data' => $this->presentOne('deal', $id)], 201);
    }

    public function updateDeal(string $id): void
    {
        $this->authorize('crm.deals.edit');
        $before = $this->findScoped('crm_deals', (int) $id);
        $data = $this->check(self::DEAL_RULES, true);
        $errors = [];
        $data = $this->relations($data, $errors);
        [$custom, $cfErrors] = $this->customInput('deal', (int) $before['id']);

        $stage = null;
        $wantsStage = isset($data['stage_id']) && (int) $data['stage_id'] !== (int) $before['stage_id'];
        $wantsPipeline = isset($data['pipeline_id']) && (int) $data['pipeline_id'] !== (int) $before['pipeline_id'];
        if ($wantsStage || $wantsPipeline) {
            $stage = $this->resolveStage($data['stage_id'] ?? null, $data['pipeline_id'] ?? null, null, $errors);
        }
        unset($data['stage_id'], $data['pipeline_id']);
        $data = $this->normalizeDeal($data, $errors);
        $this->failIf($errors + $cfErrors);

        foreach (['amount' => 0, 'priority' => 'normal', 'currency' => $before['currency']] as $k => $default) {
            if (array_key_exists($k, $data) && $data[$k] === null) {
                $data[$k] = $default;
            }
        }
        if ($stage && (int) $stage['id'] !== (int) $before['stage_id']) {
            $data += $this->stageColumns($stage, $before);
        }

        $this->applyUpdate('deal', $before, $data, $custom, static fn (array $after) => 'Ενημέρωση ευκαιρίας: ' . $after['title']);
    }

    /** POST /deals/{id}/move {stage_id, lost_reason_id?, lost_note?} */
    public function moveDeal(string $id): void
    {
        $this->authorize('crm.deals.edit');
        $before = $this->findScoped('crm_deals', (int) $id);
        $data = $this->check(['stage_id' => 'required|integer', 'lost_reason_id' => 'nullable|integer', 'lost_note' => 'nullable|max:255'], false);
        $errors = [];
        $stage = db()->first('SELECT * FROM crm_stages WHERE id = ? AND tenant_id = ?', [(int) $data['stage_id'], $this->tid()]);
        if (!$stage) {
            $errors['stage_id'] = 'Το στάδιο δεν υπάρχει σε αυτόν τον οργανισμό.';
        }
        if ($data['lost_reason_id'] !== null && !Lists::valid('lost_reason', $data['lost_reason_id'])) {
            $errors['lost_reason_id'] = 'Μη έγκυρος λόγος απώλειας.';
        }
        $this->failIf($errors);

        if ((int) $stage['id'] === (int) $before['stage_id']) {
            json(['data' => $this->presentOne('deal', (int) $before['id']), 'meta' => ['changed' => false]]);
        }
        $update = $this->stageColumns($stage, $before);
        if ($stage['kind'] === 'lost') {
            if ($data['lost_reason_id'] !== null) {
                $update['lost_reason_id'] = (int) $data['lost_reason_id'];
            }
            if ($data['lost_note'] !== null) {
                $update['lost_note'] = $data['lost_note'];
            }
        }
        db()->update('crm_deals', $update, 'id = ? AND tenant_id = ?', [$before['id'], $this->tid()]);
        $changes = Audit::diff($before, $update, ['pipeline_id', 'stage_id', 'status', 'lost_reason_id', 'lost_note']);
        $this->afterStageChange($before, $stage, $changes);
        json(['data' => $this->presentOne('deal', (int) $before['id']), 'meta' => ['changed' => true]]);
    }

    public function deleteDeal(string $id): void
    {
        $this->authorize('crm.deals.delete');
        $d = $this->findScoped('crm_deals', (int) $id);
        db()->update('crm_deals', ['deleted_at' => now()], 'id = ? AND tenant_id = ?', [$d['id'], $this->tid()]);
        Audit::log('crm.deal_deleted', 'Διαγραφή ευκαιρίας: ' . $d['title'], 'deal', $d['id'], $this->via());
        Events::emit('deal.deleted', 'deal', (int) $d['id'], $d);
        json(['data' => ['id' => (int) $d['id'], 'deleted' => true]]);
    }

    // =====================================================================
    // Δραστηριότητες
    // =====================================================================
    public function listActivities(): void
    {
        $where = ['a.tenant_id = ?'];
        $params = [$this->tid()];
        $this->scoped($where, $params, 'a.assigned_to', 'a.created_by');

        $status = (string) input('status', '');
        $done = input('done');
        if ($status === 'open' || $done === '0' || $done === 'false') {
            $where[] = 'a.done_at IS NULL';
        } elseif ($status === 'done' || $done === '1' || $done === 'true') {
            $where[] = 'a.done_at IS NOT NULL';
        }
        if (array_key_exists($type = (string) input('type', ''), activity_types())) {
            $where[] = 'a.type = ?';
            $params[] = $type;
        }
        foreach (['contact_id', 'company_id', 'deal_id'] as $f) {
            $this->filterInt($where, $params, "a.{$f}", $f);
        }
        $this->filterOwner($where, $params, 'a.assigned_to', 'assigned_to');
        foreach (['due_from' => '>=', 'due_to' => '<='] as $key => $op) {
            if (($v = trim((string) input($key, ''))) !== '') {
                $ts = strtotime($v);
                if ($ts === false) {
                    $this->failIf([$key => 'Μη έγκυρη ημερομηνία.']);
                }
                $where[] = "a.due_at {$op} ?";
                $params[] = $key === 'due_to' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v . ' 23:59:59' : date('Y-m-d H:i:s', $ts);
            }
        }
        $this->filterUpdated($where, $params, 'a');

        $this->respondList(
            'activity',
            'FROM crm_activities a LEFT JOIN users u ON u.id = a.assigned_to WHERE ' . implode(' AND ', $where),
            $params,
            'a.*, u.name AS assigned_name',
            ['due_at' => 'a.due_at', 'created_at' => 'a.created_at', 'updated_at' => 'COALESCE(a.updated_at, a.created_at)', 'done_at' => 'a.done_at'],
            'a.done_at IS NOT NULL, a.due_at IS NULL, a.due_at ASC, a.id DESC'
        );
    }

    public function showActivity(string $id): void
    {
        $a = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        json(['data' => $this->presentOne('activity', (int) $a['id'])]);
    }

    public function createActivity(): void
    {
        $this->authorize('crm.activities.create');
        $data = $this->check([
            'type'         => 'required|in:' . implode(',', array_keys(activity_types())),
            'subject'      => 'required|max:190',
            'body'         => 'nullable|max:5000',
            'due_at'       => 'nullable|datetime',
            'duration_min' => 'nullable|between:1,1440',
            'priority'     => 'nullable|in:low,normal,high',
            'assigned_to'  => 'nullable|integer',
            'contact_id'   => 'nullable|integer',
            'company_id'   => 'nullable|integer',
            'deal_id'      => 'nullable|integer',
            'done'         => 'nullable|in:0,1',
        ], false);
        $errors = [];
        $data = $this->relations($data, $errors);
        $this->failIf($errors);

        $tid = $this->tid();
        $contactId = $data['contact_id'];
        $companyId = $data['company_id'];
        $dealId = $data['deal_id'];
        if ($contactId && !$companyId) {
            $companyId = ((int) db()->value('SELECT company_id FROM crm_contacts WHERE id = ? AND tenant_id = ?', [$contactId, $tid])) ?: null;
        }
        if ($dealId && (!$companyId || !$contactId)) {
            $deal = db()->first('SELECT company_id, contact_id FROM crm_deals WHERE id = ? AND tenant_id = ?', [$dealId, $tid]);
            $companyId ??= $deal && $deal['company_id'] ? (int) $deal['company_id'] : null;
            $contactId ??= $deal && $deal['contact_id'] ? (int) $deal['contact_id'] : null;
        }
        $isNote = $data['type'] === 'note';
        $row = [
            'tenant_id'    => $tid,
            'type'         => $data['type'],
            'subject'      => $data['subject'],
            'body'         => $data['body'],
            'contact_id'   => $contactId,
            'company_id'   => $companyId,
            'deal_id'      => $dealId,
            'due_at'       => $data['due_at'] ? date('Y-m-d H:i:s', strtotime($data['due_at'])) : null,
            'duration_min' => $data['duration_min'] ? (int) $data['duration_min'] : null,
            'priority'     => $data['priority'] ?? 'normal',
            'assigned_to'  => array_key_exists('assigned_to', $this->body()) ? $data['assigned_to'] : $this->userId(),
            'done_at'      => $isNote || $data['done'] === '1' ? now() : null,
            'created_by'   => $this->userId(),
            'created_at'   => now(),
        ];
        $id = db()->insert('crm_activities', $row);
        $this->touchContact($contactId);

        Audit::log('crm.activity_created', ($isNote ? 'Σημείωση: ' : 'Δραστηριότητα: ') . $data['subject'], 'activity', $id, $this->via());
        Events::emit('activity.created', 'activity', $id, ['id' => $id] + $row);
        if ($row['done_at'] && !$isNote) {
            Events::emit('activity.completed', 'activity', $id, ['id' => $id] + $row);
        }
        json(['data' => $this->presentOne('activity', $id)], 201);
    }

    public function completeActivity(string $id): void
    {
        $this->authorize('crm.activities.edit');
        $a = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        if ($a['done_at']) {
            json(['data' => $this->presentOne('activity', (int) $a['id']), 'meta' => ['changed' => false]]);
        }
        $done = now();
        db()->update('crm_activities', ['done_at' => $done], 'id = ? AND tenant_id = ?', [$a['id'], $this->tid()]);
        $this->touchContact($a['contact_id'] ? (int) $a['contact_id'] : null);
        Audit::log('crm.activity_completed', 'Ολοκληρώθηκε: ' . $a['subject'], 'activity', $a['id'], $this->via());
        Events::emit('activity.completed', 'activity', (int) $a['id'], array_merge($a, ['done_at' => $done]));
        json(['data' => $this->presentOne('activity', (int) $a['id']), 'meta' => ['changed' => true]]);
    }

    // =====================================================================
    // Προϊόντα, προσφορές, τιμολόγια, pipelines (μόνο ανάγνωση)
    // =====================================================================
    public function listProducts(): void
    {
        $where = ['p.tenant_id = ?'];
        $params = [$this->tid()];
        if (($q = $this->q()) !== null) {
            $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.description LIKE ?)';
            array_push($params, $q, $q, $q);
        }
        if (in_array($type = (string) input('type', ''), ['product', 'service', 'subscription'], true)) {
            $where[] = 'p.type = ?';
            $params[] = $type;
        }
        $active = (string) input('active', '1');
        if ($active !== 'all') {
            $where[] = 'p.active = ?';
            $params[] = in_array($active, ['0', 'false'], true) ? 0 : 1;
        }
        $this->filterUpdated($where, $params, 'p');
        $this->respondList(
            'product',
            'FROM crm_products p WHERE ' . implode(' AND ', $where),
            $params,
            'p.*',
            ['name' => 'p.name', 'price' => 'p.price', 'created_at' => 'p.created_at', 'updated_at' => 'COALESCE(p.updated_at, p.created_at)'],
            'p.name ASC'
        );
    }

    public function listQuotes(): void
    {
        $this->listDocuments('quote');
    }

    public function listInvoices(): void
    {
        $this->listDocuments('invoice');
    }

    public function showQuote(string $id): void
    {
        $this->showDocument('quote', (int) $id);
    }

    public function showInvoice(string $id): void
    {
        $this->showDocument('invoice', (int) $id);
    }

    public function listPipelines(): void
    {
        $tid = $this->tid();
        $pipelines = db()->all('SELECT id, name, is_default, position, created_at FROM crm_pipelines WHERE tenant_id = ? ORDER BY is_default DESC, position, id', [$tid]);
        $stages = [];
        foreach (db()->all('SELECT id, pipeline_id, name, color, probability, kind, rotting_days, position FROM crm_stages WHERE tenant_id = ? ORDER BY position, id', [$tid]) as $s) {
            $stages[(int) $s['pipeline_id']][] = $this->cast($s);
        }
        json([
            'data' => array_map(fn ($p) => $this->cast($p) + ['stages' => $stages[(int) $p['id']] ?? []], $pipelines),
            'meta' => ['total' => count($pipelines)],
        ]);
    }

    // =====================================================================
    // Έγγραφα
    // =====================================================================
    private function listDocuments(string $type): void
    {
        $where = ['d.tenant_id = ?', 'd.type = ?', 'd.deleted_at IS NULL'];
        $params = [$this->tid(), $type];
        $this->scoped($where, $params, 'd.owner_id');
        if (($q = $this->q()) !== null) {
            $where[] = '(d.number LIKE ? OR d.title LIKE ? OR co.name LIKE ?)';
            array_push($params, $q, $q, $q);
        }
        if (array_key_exists($st = (string) input('status', ''), document_statuses($type))) {
            $where[] = 'd.status = ?';
            $params[] = $st;
        }
        foreach (['company_id', 'contact_id', 'deal_id'] as $f) {
            $this->filterInt($where, $params, "d.{$f}", $f);
        }
        $this->filterOwner($where, $params, 'd.owner_id', 'owner_id');
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $op) {
            if (($v = trim((string) input($key, ''))) !== '') {
                if (strtotime($v) === false) {
                    $this->failIf([$key => 'Μη έγκυρη ημερομηνία.']);
                }
                $where[] = "d.issue_date {$op} ?";
                $params[] = date('Y-m-d', strtotime($v));
            }
        }
        $this->filterUpdated($where, $params, 'd');
        $this->respondList(
            $type,
            'FROM crm_documents d LEFT JOIN crm_companies co ON co.id = d.company_id
             LEFT JOIN crm_contacts ct ON ct.id = d.contact_id LEFT JOIN users u ON u.id = d.owner_id WHERE ' . implode(' AND ', $where),
            $params,
            "d.*, co.name AS company_name, TRIM(CONCAT_WS(' ', ct.first_name, ct.last_name)) AS contact_name, u.name AS owner_name",
            ['issue_date' => 'd.issue_date', 'total' => 'd.total', 'number' => 'd.number', 'created_at' => 'd.created_at', 'updated_at' => 'COALESCE(d.updated_at, d.created_at)'],
            'd.issue_date DESC, d.id DESC'
        );
    }

    private function showDocument(string $type, int $id): void
    {
        $doc = $this->findScoped('crm_documents', $id);
        if ($doc['type'] !== $type) {
            abort(404, 'Η εγγραφή δεν βρέθηκε ή δεν έχετε πρόσβαση.');
        }
        $row = db()->first(
            "SELECT d.*, co.name AS company_name, TRIM(CONCAT_WS(' ', ct.first_name, ct.last_name)) AS contact_name, u.name AS owner_name
             FROM crm_documents d LEFT JOIN crm_companies co ON co.id = d.company_id
             LEFT JOIN crm_contacts ct ON ct.id = d.contact_id LEFT JOIN users u ON u.id = d.owner_id
             WHERE d.id = ? AND d.tenant_id = ?",
            [$doc['id'], $this->tid()]
        );
        // Γραμμές: μόνο μέσω του ελεγμένου εγγράφου
        $items = db()->all('SELECT * FROM crm_document_items WHERE document_id = ? ORDER BY position, id', [$doc['id']]);
        json(['data' => $this->cast($row) + [
            'status_label' => document_statuses($type)[$row['status']][0] ?? $row['status'],
            'balance'      => round((float) $row['total'] - (float) $row['amount_paid'], 2),
            'items'        => array_map(fn ($i) => $this->cast($i), $items),
        ]]);
    }

    // =====================================================================
    // Κοινή λογική ενημέρωσης
    // =====================================================================
    private const DEAL_SELECT = "d.*, s.name AS stage_name, s.kind AS stage_kind, p.name AS pipeline_name, co.name AS company_name,
        TRIM(CONCAT_WS(' ', ct.first_name, ct.last_name)) AS contact_name, u.name AS owner_name";
    private const DEAL_FROM = 'FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id JOIN crm_pipelines p ON p.id = d.pipeline_id
        LEFT JOIN crm_companies co ON co.id = d.company_id LEFT JOIN crm_contacts ct ON ct.id = d.contact_id LEFT JOIN users u ON u.id = d.owner_id';

    private const TABLES = ['contact' => 'crm_contacts', 'company' => 'crm_companies', 'deal' => 'crm_deals'];

    /**
     * Μερική ενημέρωση (μόνο τα πεδία που στάλθηκαν) + custom fields + ετικέτες, με Audit & Events.
     * Για ευκαιρίες, αν άλλαξε στάδιο εκπέμπονται επιπλέον deal.stage_changed / deal.won / deal.lost.
     */
    private function applyUpdate(string $entity, array $before, array $data, ?array $custom, callable $describe): never
    {
        $tid = $this->tid();
        $id = (int) $before['id'];
        $table = self::TABLES[$entity];
        if ($data) {
            db()->update($table, $data, 'id = ? AND tenant_id = ?', [$id, $tid]);
        }
        $changes = Audit::diff($before, $data, array_keys($data));
        if ($custom !== null) {
            $changes += CustomFields::save($entity, $id, $custom);
        }
        if (array_key_exists('tags', $this->body())) {
            $old = Tags::names($entity, $id);
            $this->syncTags($entity, $id);
            $new = Tags::names($entity, $id);
            if ($old != $new) {
                $changes['tags'] = ['from' => implode(', ', $old), 'to' => implode(', ', $new)];
            }
        }

        $after = db()->first("SELECT * FROM `{$table}` WHERE id = ? AND tenant_id = ?", [$id, $tid]);
        $stageChanged = $entity === 'deal' && isset($changes['stage_id']);
        if ($changes) {
            Audit::log("crm.{$entity}_updated", $describe($after), $entity, $id, ['changes' => $changes] + $this->via());
            Events::emit("{$entity}.updated", $entity, $id, $this->payload($entity, $id), $changes);
        }
        if ($stageChanged) {
            $stage = db()->first('SELECT * FROM crm_stages WHERE id = ? AND tenant_id = ?', [$after['stage_id'], $tid]);
            $this->afterStageChange($before, $stage, $changes, false);
        }
        json(['data' => $this->presentOne($entity, $id), 'meta' => ['changed' => (bool) $changes]]);
    }

    /** Στήλες που αλλάζουν όταν μια ευκαιρία μετακινείται σε στάδιο (ίδια σημασιολογία με το pipeline board) */
    private function stageColumns(array $stage, array $before): array
    {
        $now = now();
        $kind = (string) $stage['kind'];
        return [
            'pipeline_id'      => (int) $stage['pipeline_id'],
            'stage_id'         => (int) $stage['id'],
            'status'           => $kind,
            'closed_at'        => $kind === 'open' ? null : ($before['status'] === $kind && $before['closed_at'] ? $before['closed_at'] : $now),
            'stage_changed_at' => $now,
        ];
    }

    /** Audit + deal.stage_changed (+ deal.won / deal.lost) */
    private function afterStageChange(array $before, array $stage, array $changes, bool $audit = true): void
    {
        $id = (int) $before['id'];
        $from = db()->value('SELECT name FROM crm_stages WHERE id = ? AND tenant_id = ?', [$before['stage_id'], $this->tid()]);
        if ($audit) {
            Audit::log('crm.deal_stage_changed', "Ευκαιρία «{$before['title']}»: {$from} → {$stage['name']}", 'deal', $id, ['changes' => $changes] + $this->via());
        }
        $payload = $this->payload('deal', $id) + ['previous_stage_id' => (int) $before['stage_id'], 'previous_stage_name' => $from];
        Events::emit('deal.stage_changed', 'deal', $id, $payload, $changes);
        if ($stage['kind'] !== $before['status'] && in_array($stage['kind'], ['won', 'lost'], true)) {
            if ($audit) {
                Audit::log("crm.deal_{$stage['kind']}", ($stage['kind'] === 'won' ? 'Κερδήθηκε: ' : 'Χάθηκε: ') . $before['title'], 'deal', $id, $this->via());
            }
            Events::emit("deal.{$stage['kind']}", 'deal', $id, $payload, $changes);
        }
    }

    /**
     * Επιλογή σταδίου: stage_id (πρέπει να ανήκει στον οργανισμό και στο pipeline_id αν δόθηκε),
     * αλλιώς το πρώτο ανοιχτό στάδιο του pipeline_id ή του προεπιλεγμένου pipeline.
     */
    private function resolveStage(mixed $stageId, mixed $pipelineId, ?array $unused, array &$errors): ?array
    {
        $tid = $this->tid();
        if ($pipelineId !== null && !db()->value('SELECT 1 FROM crm_pipelines WHERE id = ? AND tenant_id = ?', [(int) $pipelineId, $tid])) {
            $errors['pipeline_id'] = 'Το pipeline δεν υπάρχει σε αυτόν τον οργανισμό.';
            return null;
        }
        if ($stageId !== null) {
            $stage = db()->first('SELECT * FROM crm_stages WHERE id = ? AND tenant_id = ?', [(int) $stageId, $tid]);
            if (!$stage) {
                $errors['stage_id'] = 'Το στάδιο δεν υπάρχει σε αυτόν τον οργανισμό.';
                return null;
            }
            if ($pipelineId !== null && (int) $stage['pipeline_id'] !== (int) $pipelineId) {
                $errors['stage_id'] = 'Το στάδιο δεν ανήκει στο pipeline που δόθηκε.';
                return null;
            }
            return $stage;
        }
        $pid = $pipelineId !== null ? (int) $pipelineId
            : (int) db()->value('SELECT id FROM crm_pipelines WHERE tenant_id = ? ORDER BY is_default DESC, position, id LIMIT 1', [$tid]);
        $stage = db()->first(
            "SELECT * FROM crm_stages WHERE tenant_id = ? AND pipeline_id = ? ORDER BY kind = 'open' DESC, position, id LIMIT 1",
            [$tid, $pid]
        );
        if (!$stage) {
            $errors['stage_id'] = 'Δεν βρέθηκε στάδιο. Ορίστε pipeline με στάδια.';
        }
        return $stage;
    }

    private function normalizeCompany(array $data): array
    {
        if (array_key_exists('email', $data) && $data['email']) {
            $data['email'] = mb_strtolower($data['email']);
        }
        if (array_key_exists('annual_revenue', $data)) {
            $data['annual_revenue'] = $data['annual_revenue'] === null ? null : parse_decimal($data['annual_revenue']);
        }
        if (array_key_exists('employees', $data) && $data['employees'] !== null) {
            $data['employees'] = max(0, (int) $data['employees']);
        }
        return $data;
    }

    private function normalizeDeal(array $data, array &$errors): array
    {
        if (array_key_exists('amount', $data) && $data['amount'] !== null) {
            $data['amount'] = round(parse_decimal($data['amount']), 2);
            if ($data['amount'] < 0) {
                $errors['amount'] = 'Το ποσό δεν μπορεί να είναι αρνητικό.';
            }
        }
        if (array_key_exists('currency', $data) && $data['currency'] !== null) {
            $data['currency'] = strtoupper((string) $data['currency']);
            if (!preg_match('/^[A-Z]{3}$/', $data['currency'])) {
                $errors['currency'] = 'Κωδικός νομίσματος ISO 4217 (π.χ. EUR).';
            }
        }
        if (array_key_exists('probability', $data) && $data['probability'] !== null) {
            $data['probability'] = (int) $data['probability'];
        }
        if (array_key_exists('expected_close', $data) && $data['expected_close'] !== null) {
            $data['expected_close'] = date('Y-m-d', strtotime((string) $data['expected_close']));
        }
        return $data;
    }

    // =====================================================================
    // Είσοδος / επικύρωση
    // =====================================================================
    /** Σώμα αιτήματος (JSON ή form), με κανονικοποίηση boolean/αριθμών σε strings */
    private function body(): array
    {
        if ($this->body !== null) {
            return $this->body;
        }
        $data = $_POST;
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!$data && str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'json')) {
            $raw = trim((string) file_get_contents('php://input'));
            if ($raw !== '' && !is_array(json_decode($raw, true))) {
                json(['error' => 'Μη έγκυρο JSON στο σώμα του αιτήματος.'], 400);
            }
        }
        if (!$data && !in_array($method, ['GET', 'POST', 'HEAD'], true)) {
            $raw = (string) file_get_contents('php://input');
            if (str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'json')) {
                $data = json_decode($raw, true) ?: [];
            } else {
                parse_str($raw, $data);
            }
        }
        unset($data['_token'], $data['_method']);
        foreach ($data as $k => $v) {
            $data[$k] = match (true) {
                is_bool($v)                 => $v ? '1' : '0',
                is_int($v) || is_float($v)  => (string) $v,
                default                     => $v,
            };
        }
        return $this->body = $data;
    }

    /** Επικύρωση· σε μερική ενημέρωση ελέγχονται μόνο τα πεδία που στάλθηκαν */
    private function check(array $rules, bool $partial): array
    {
        $body = $this->body();
        if ($partial) {
            $rules = array_intersect_key($rules, $body);
        }
        // Μη βαθμωτές τιμές σε απλά πεδία → σφάλμα
        $errors = [];
        foreach (array_keys($rules) as $k) {
            if (isset($body[$k]) && !is_scalar($body[$k])) {
                $errors[$k] = 'Αναμενόταν απλή τιμή.';
            }
        }
        $v = new Validator($body, $rules);
        $this->failIf($v->errors() + $errors);
        return $v->validated();
    }

    /** Έλεγχος ότι κάθε συσχετισμένο id ανήκει στον οργανισμό */
    private function relations(array $data, array &$errors): array
    {
        foreach (self::RELATIONS as $key => $kind) {
            if (!array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }
            $value = $data[$key];
            $resolved = match ($kind) {
                'company' => $this->activeRelated('crm_companies', $value),
                'contact' => $this->activeRelated('crm_contacts', $value),
                'deal'    => $this->activeRelated('crm_deals', $value),
                'user'    => $this->memberOrNull($value),
                default   => Lists::valid(substr($kind, 5), $value),
            };
            if ($resolved === null) {
                $errors[$key] = $kind === 'user' ? 'Ο χρήστης δεν είναι μέλος του οργανισμού.' : 'Η εγγραφή δεν υπάρχει σε αυτόν τον οργανισμό.';
            } else {
                $data[$key] = $resolved;
            }
        }
        return $data;
    }

    private function activeRelated(string $table, mixed $id): ?int
    {
        $id = (int) $id;
        return $id > 0 && db()->value("SELECT 1 FROM `{$table}` WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL", [$id, $this->tid()]) ? $id : null;
    }

    /**
     * Custom fields από το αντικείμενο "custom" {field_key: value}.
     * Σε ενημέρωση συγχωνεύονται με τις υπάρχουσες τιμές ώστε να μη χάνονται όσα δεν στάλθηκαν.
     * @return array{0: ?array, 1: array} [input για CustomFields::save (null = καμία αλλαγή), errors]
     */
    private function customInput(string $entity, ?int $id): array
    {
        $body = $this->body();
        $given = array_key_exists('custom', $body);
        if ($given && $body['custom'] !== null && !is_array($body['custom'])) {
            return [null, ['custom' => 'Το "custom" πρέπει να είναι αντικείμενο {field_key: τιμή}.']];
        }
        if ($id !== null && !$given) {
            return [null, []];
        }
        $provided = is_array($body['custom'] ?? null) ? $body['custom'] : [];
        $fields = [];
        foreach (CustomFields::fields($entity) as $f) {
            $fields[$f['field_key']] = $f;
        }
        $errors = [];
        foreach (array_keys($provided) as $k) {
            if (!isset($fields[$k])) {
                $errors['custom.' . $k] = 'Άγνωστο πεδίο.';
            }
        }

        $input = [];
        if ($id !== null) {
            foreach (CustomFields::values($entity, $id) as $k => $v) {
                if (isset($fields[$k])) {
                    $input[$k] = $fields[$k]['type'] === 'multiselect' ? ($v === null || $v === '' ? [] : explode(',', $v)) : $v;
                }
            }
        }
        foreach ($provided as $k => $v) {
            if (!isset($fields[$k])) {
                continue;
            }
            $type = $fields[$k]['type'];
            if ($type === 'multiselect') {
                $v = is_array($v) ? array_map(static fn ($x) => trim((string) $x), $v) : ($v === null || $v === '' ? [] : array_map('trim', explode(',', (string) $v)));
            } elseif ($type === 'checkbox') {
                $v = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? '1' : '';
            } elseif (is_array($v)) {
                $errors['custom.' . $k] = 'Αναμενόταν απλή τιμή.';
                continue;
            } else {
                $v = $v === null ? '' : (is_bool($v) ? ($v ? '1' : '0') : (string) $v);
            }
            $input[$k] = $v;
        }

        foreach (CustomFields::validate($entity, $input) as $k => $msg) {
            $key = 'custom.' . substr($k, 3);
            // Σε μερική ενημέρωση αναφέρουμε μόνο σφάλματα πεδίων που στάλθηκαν
            if ($id === null || array_key_exists(substr($k, 3), $provided)) {
                $errors[$key] = $msg;
            }
        }
        return [$input, $errors];
    }

    private function syncTags(string $entity, int $id): void
    {
        $body = $this->body();
        if (!array_key_exists('tags', $body)) {
            return;
        }
        $tags = $body['tags'];
        Tags::sync($entity, $id, is_array($tags) ? array_map('strval', array_filter($tags, 'is_scalar')) : (string) $tags);
    }

    private function failIf(array $errors): void
    {
        if ($errors) {
            json(['error' => 'Τα δεδομένα δεν είναι έγκυρα.', 'errors' => $errors], 422);
        }
    }

    private function via(): array
    {
        return ['via' => Auth::viaToken() ? 'api_token' : 'api'];
    }

    private function touchContact(?int $contactId): void
    {
        if ($contactId) {
            db()->query('UPDATE crm_contacts SET last_activity_at = ? WHERE id = ? AND tenant_id = ?', [now(), $contactId, $this->tid()]);
        }
    }

    // =====================================================================
    // Φίλτρα λιστών
    // =====================================================================
    private function q(): ?string
    {
        $q = trim((string) input('q', ''));
        return $q === '' ? null : '%' . addcslashes($q, '%_\\') . '%';
    }

    private function scoped(array &$where, array &$params, string $col, ?string $alt = null): void
    {
        [$s, $p] = $this->scope($col, $alt);
        $where[] = $s;
        array_push($params, ...$p);
    }

    private function filterInt(array &$where, array &$params, string $col, string $key): void
    {
        if (($v = (int) input($key, 0)) > 0) {
            $where[] = "{$col} = ?";
            $params[] = $v;
        }
    }

    /** owner_id=<id> | me | none */
    private function filterOwner(array &$where, array &$params, string $col, string $key): void
    {
        $v = (string) input($key, '');
        if ($v === 'me') {
            $where[] = "{$col} = ?";
            $params[] = $this->userId();
        } elseif ($v === 'none') {
            $where[] = "{$col} IS NULL";
        } elseif ((int) $v > 0) {
            $where[] = "{$col} = ?";
            $params[] = (int) $v;
        }
    }

    private function filterTag(array &$where, array &$params, string $type, string $idCol): void
    {
        if (($tag = trim((string) input('tag', ''))) !== '') {
            [$s, $p] = Tags::filterSql($type, $idCol, $tag);
            $where[] = $s;
            array_push($params, ...$p);
        }
    }

    private function filterUpdated(array &$where, array &$params, string $alias): void
    {
        if (($v = trim((string) input('updated_since', ''))) !== '') {
            $ts = strtotime($v);
            if ($ts === false) {
                $this->failIf(['updated_since' => 'Μη έγκυρη ημερομηνία (π.χ. 2026-01-31T10:00:00Z).']);
            }
            $where[] = "COALESCE({$alias}.updated_at, {$alias}.created_at) >= ?";
            $params[] = date('Y-m-d H:i:s', $ts);
        }
    }

    /** Σελιδοποιημένη λίστα: ?page, ?per_page (≤100), ?sort=<πεδίο>, ?dir=asc|desc */
    private function respondList(string $entity, string $from, array $params, string $select, array $sorts, string $defaultOrder = ''): never
    {
        $sortKey = (string) input('sort', '');
        $dir = strtolower((string) input('dir', 'desc')) === 'asc' ? 'ASC' : 'DESC';
        if (str_starts_with($sortKey, '-')) {
            $sortKey = substr($sortKey, 1);
            $dir = 'DESC';
        }
        $alias = explode('.', explode(' ', trim($select))[0])[0];
        $order = isset($sorts[$sortKey]) ? "{$sorts[$sortKey]} {$dir}, {$alias}.id {$dir}" : ($defaultOrder ?: "{$alias}.id DESC");
        $page = $this->paginate($from, $params, $select, $order, (int) input('per_page', 25));

        $ids = array_map('intval', array_column($page['items'], 'id'));
        $tags = in_array($entity, ['contact', 'company', 'deal'], true) ? Tags::forEntities($entity, $ids) : [];
        $custom = in_array($entity, ['contact', 'company', 'deal'], true) ? CustomFields::valuesFor($entity, $ids) : [];

        json([
            'data' => array_map(fn ($r) => $this->present($entity, $r, $tags, $custom), $page['items']),
            'meta' => ['total' => $page['total'], 'page' => $page['page'], 'pages' => $page['pages'], 'per_page' => $page['perPage']],
        ]);
    }

    // =====================================================================
    // Παρουσίαση
    // =====================================================================
    private function fetch(string $entity, int $id): ?array
    {
        $tid = $this->tid();
        return match ($entity) {
            'contact'  => db()->first('SELECT c.*, co.name AS company_name, u.name AS owner_name FROM crm_contacts c
                                       LEFT JOIN crm_companies co ON co.id = c.company_id LEFT JOIN users u ON u.id = c.owner_id
                                       WHERE c.id = ? AND c.tenant_id = ?', [$id, $tid]),
            'company'  => db()->first('SELECT c.*, u.name AS owner_name,
                                       (SELECT COUNT(*) FROM crm_contacts x WHERE x.company_id = c.id AND x.tenant_id = c.tenant_id AND x.deleted_at IS NULL) AS contacts_count
                                       FROM crm_companies c LEFT JOIN users u ON u.id = c.owner_id WHERE c.id = ? AND c.tenant_id = ?', [$id, $tid]),
            'deal'     => db()->first('SELECT ' . self::DEAL_SELECT . ' ' . self::DEAL_FROM . ' WHERE d.id = ? AND d.tenant_id = ?', [$id, $tid]),
            'activity' => db()->first('SELECT a.*, u.name AS assigned_name FROM crm_activities a LEFT JOIN users u ON u.id = a.assigned_to WHERE a.id = ? AND a.tenant_id = ?', [$id, $tid]),
            default    => null,
        };
    }

    private function presentOne(string $entity, int $id): array
    {
        $row = $this->fetch($entity, $id) ?? abort(404, 'Η εγγραφή δεν βρέθηκε.');
        $tags = in_array($entity, ['contact', 'company', 'deal'], true) ? Tags::forEntities($entity, [$id]) : [];
        $custom = in_array($entity, ['contact', 'company', 'deal'], true) ? CustomFields::valuesFor($entity, [$id]) : [];
        return $this->present($entity, $row, $tags, $custom);
    }

    private function present(string $entity, array $r, array $tags, array $custom): array
    {
        $id = (int) $r['id'];
        $out = $this->cast($r);
        switch ($entity) {
            case 'contact':
                $out = ['id' => $id, 'name' => trim($r['first_name'] . ' ' . $r['last_name'])] + $out;
                $out['source'] = Lists::label($r['source_id']);
                break;
            case 'company':
                $out['industry'] = Lists::label($r['industry_id']);
                $out['source'] = Lists::label($r['source_id']);
                break;
            case 'deal':
                $out['source'] = Lists::label($r['source_id']);
                $out['lost_reason'] = Lists::label($r['lost_reason_id']);
                $out['weighted_amount'] = round((float) $r['amount'] * ($r['probability'] ?? 0) / 100, 2);
                break;
            case 'activity':
                $out['type_label'] = activity_types()[$r['type']][0] ?? $r['type'];
                $out['is_done'] = $r['done_at'] !== null;
                $out['is_overdue'] = $r['done_at'] === null && $r['due_at'] !== null && strtotime($r['due_at']) < time();
                break;
            case 'product':
                if (!can('crm.products.manage')) {
                    unset($out['cost']); // το κόστος μόνο για διαχειριστές τιμοκαταλόγου
                }
                break;
            case 'quote':
            case 'invoice':
                $out['status_label'] = document_statuses($entity)[$r['status']][0] ?? $r['status'];
                $out['balance'] = round((float) $r['total'] - (float) $r['amount_paid'], 2);
                break;
        }
        if (in_array($entity, ['contact', 'company', 'deal'], true)) {
            $out['tags'] = array_column($tags[$id] ?? [], 'name');
            $out['custom'] = $this->customOut($entity, $custom[$id] ?? []);
        }
        return $out;
    }

    private function customOut(string $entity, array $values): array|object
    {
        $out = [];
        foreach (CustomFields::fields($entity) as $f) {
            $v = $values[$f['field_key']] ?? null;
            $out[$f['field_key']] = match ($f['type']) {
                'number'      => $v === null || $v === '' ? null : (float) $v,
                'checkbox'    => $v === '1',
                'multiselect' => $v === null || $v === '' ? [] : explode(',', $v),
                default       => $v,
            };
        }
        return $out ?: new \stdClass();
    }

    private function cast(array $row): array
    {
        foreach (self::HIDDEN as $h) {
            unset($row[$h]);
        }
        foreach ($row as $k => $v) {
            if ($v === null) {
                continue;
            }
            if (in_array($k, self::INTS, true)) {
                $row[$k] = (int) $v;
            } elseif (in_array($k, self::FLOATS, true)) {
                $row[$k] = (float) $v;
            } elseif (in_array($k, self::BOOLS, true)) {
                $row[$k] = (bool) $v;
            }
        }
        return $row;
    }

    /** Δεδομένα για αυτοματισμούς / webhooks (ίδια μορφή με τους web controllers) */
    private function payload(string $entity, int $id): array
    {
        $row = $this->fetch($entity, $id) ?? [];
        if ($entity === 'contact') {
            $row['name'] = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        }
        if (in_array($entity, ['contact', 'company', 'deal'], true)) {
            $row['tags'] = Tags::names($entity, $id);
            $row['custom'] = CustomFields::values($entity, $id);
        }
        return $row;
    }
}

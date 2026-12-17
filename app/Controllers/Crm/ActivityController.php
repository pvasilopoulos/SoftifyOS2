<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\Events;
use App\Crm\Scope;

/**
 * Δραστηριότητες: κλήσεις, συναντήσεις, email, εργασίες, προθεσμίες, σημειώσεις.
 * store / toggle / destroy χρησιμοποιούνται από το κοινό panel (crm/partials/activity_panel).
 */
final class ActivityController extends CrmController
{
    public function store(): void
    {
        $data = $this->validate([
            'type'         => 'required|in:call,meeting,email,task,deadline,note',
            'subject'      => 'required|max:190',
            'body'         => 'nullable|max:5000',
            'due_at'       => 'nullable|datetime',
            'duration_min' => 'nullable|integer',
            'priority'     => 'nullable|in:low,normal,high',
            'assigned_to'  => 'nullable|integer',
            'contact_id'   => 'nullable|integer',
            'company_id'   => 'nullable|integer',
            'branch_id'    => 'nullable|integer',
            'deal_id'      => 'nullable|integer',
        ]);

        $tid = $this->tid();
        $contactId = $this->relatedOrNull('crm_contacts', $data['contact_id']);
        $companyId = $this->relatedOrNull('crm_companies', $data['company_id']);
        $dealId = $this->relatedOrNull('crm_deals', $data['deal_id']);
        if ($contactId && !$companyId) {
            $companyId = ((int) db()->value('SELECT company_id FROM crm_contacts WHERE id = ?', [$contactId])) ?: null;
        }
        $branchIn = $data['branch_id'] ?? null;
        if ($dealId) {
            $deal = db()->first('SELECT company_id, contact_id, branch_id FROM crm_deals WHERE id = ?', [$dealId]);
            $companyId ??= $deal['company_id'] ? (int) $deal['company_id'] : null;
            $contactId ??= $deal['contact_id'] ? (int) $deal['contact_id'] : null;
            // Υποκατάστημα της ευκαιρίας, αν δεν δόθηκε άλλο
            $branchIn = $branchIn ?: $deal['branch_id'];
        }
        $isNote = $data['type'] === 'note';

        $row = [
            'tenant_id'    => $tid,
            'type'         => $data['type'],
            'subject'      => $data['subject'],
            'body'         => $data['body'],
            'contact_id'   => $contactId,
            'company_id'   => $companyId,
            'branch_id'    => $this->branchOf($companyId, $branchIn),
            'deal_id'      => $dealId,
            'due_at'       => $data['due_at'] ? date('Y-m-d H:i:s', strtotime($data['due_at'])) : null,
            'duration_min' => $data['duration_min'] ? (int) $data['duration_min'] : null,
            'priority'     => $data['priority'] ?? 'normal',
            'assigned_to'  => $this->memberOrNull($data['assigned_to']) ?? $this->userId(),
            'done_at'      => $isNote || !empty($_POST['done']) ? now() : null,
            'created_by'   => $this->userId(),
            'created_at'   => now(),
        ];
        $id = db()->insert('crm_activities', $row);
        $this->touch($contactId);

        Audit::log('crm.activity_created', ($isNote ? 'Σημείωση: ' : 'Δραστηριότητα: ') . $data['subject'], 'activity', $id);
        Events::emit('activity.created', 'activity', $id, ['id' => $id] + $row);
        if ($row['done_at'] && !$isNote) {
            Events::emit('activity.completed', 'activity', $id, ['id' => $id] + $row);
        }

        if (is_ajax()) {
            json(['ok' => true, 'id' => $id, 'message' => 'Αποθηκεύτηκε']);
        }
        Session::toast('success', $isNote ? 'Η σημείωση προστέθηκε.' : 'Η δραστηριότητα προστέθηκε.');
        back();
    }

    /** Ολοκλήρωση / επαναφορά */
    public function toggle(string $id): void
    {
        $a = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        $done = $a['done_at'] ? null : now();
        db()->update('crm_activities', ['done_at' => $done], 'id = ? AND tenant_id = ?', [$a['id'], $this->tid()]);
        if ($done) {
            $this->touch($a['contact_id'] ? (int) $a['contact_id'] : null);
            Audit::log('crm.activity_completed', 'Ολοκληρώθηκε: ' . $a['subject'], 'activity', $a['id']);
            Events::emit('activity.completed', 'activity', (int) $a['id'], array_merge($a, ['done_at' => $done]));
        }
        if (is_ajax()) {
            json(['ok' => true, 'done' => (bool) $done, 'message' => $done ? 'Ολοκληρώθηκε' : 'Άνοιξε ξανά']);
        }
        Session::toast('success', $done ? 'Ολοκληρώθηκε.' : 'Άνοιξε ξανά.');
        back();
    }

    public function destroy(string $id): void
    {
        $a = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        db()->delete('crm_activities', 'id = ? AND tenant_id = ?', [$a['id'], $this->tid()]);
        Audit::log('crm.activity_deleted', 'Διαγραφή: ' . $a['subject'], 'activity', $a['id']);
        if (is_ajax()) {
            json(['ok' => true, 'message' => 'Διαγράφηκε']);
        }
        Session::toast('success', 'Διαγράφηκε.');
        back();
    }

    // ================================================================== Σελίδες: λίστα, επεξεργασία, ημερολόγιο

    public const TABS = [
        'today'   => 'Σήμερα',
        'overdue' => 'Ληξιπρόθεσμες',
        'week'    => 'Επόμενες 7 ημέρες',
        'nodate'  => 'Χωρίς ημερομηνία',
        'done'    => 'Ολοκληρωμένες',
        'all'     => 'Όλες',
    ];

    /** Στήλες για το partial crm/partials/activity_item (με showLinks) */
    public const ROW_SELECT = "a.*, u.name AS assigned_name, u.email AS assigned_email, au.name AS automation_name,
        d.title AS deal_title, co.name AS company_name,
        NULLIF(TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))), '') AS contact_name";

    public const ROW_JOINS = 'LEFT JOIN users u ON u.id = a.assigned_to
        LEFT JOIN crm_automations au ON au.id = a.automation_id AND au.tenant_id = a.tenant_id
        LEFT JOIN crm_deals d ON d.id = a.deal_id AND d.tenant_id = a.tenant_id
        LEFT JOIN crm_contacts c ON c.id = a.contact_id AND c.tenant_id = a.tenant_id
        LEFT JOIN crm_companies co ON co.id = a.company_id AND co.tenant_id = a.tenant_id';

    private const WEEKDAYS = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];
    private const MONTHS_GEN = [1 => 'Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];

    public function index(): void
    {
        [$where, $params, $filters] = $this->listFilters();
        $conds = $this->tabConditions($filters['type'] === 'note');
        $tab = (string) input('tab', 'today');
        if (!isset($conds[$tab])) {
            $tab = 'today';
        }
        $from = 'FROM crm_activities a ' . self::ROW_JOINS . ' WHERE ' . implode(' AND ', $where);

        // Μετρήσεις ανά καρτέλα (ίδια φίλτρα, χωρίς το φίλτρο καρτέλας)
        $sel = [];
        $selParams = [];
        foreach ($conds as $k => [$cs, $cp]) {
            $sel[] = "COALESCE(SUM(CASE WHEN {$cs} THEN 1 ELSE 0 END), 0) AS `{$k}`";
            array_push($selParams, ...$cp);
        }
        $counts = array_map('intval', db()->first('SELECT ' . implode(', ', $sel) . " {$from}", [...$selParams, ...$params]) ?? []);

        [$cs, $cp] = $conds[$tab];
        $order = match ($tab) {
            'nodate' => 'a.created_at DESC, a.id DESC',
            'done'   => 'a.done_at DESC, a.id DESC',
            'all'    => 'a.done_at IS NOT NULL, a.due_at IS NULL, a.due_at ASC, a.done_at DESC, a.id DESC',
            default  => 'a.due_at ASC, a.id ASC',
        };
        $page = $this->paginate("{$from} AND {$cs}", [...$params, ...$cp], self::ROW_SELECT, $order, (int) input('per_page', 30));

        // Ομαδοποίηση ανά ημέρα
        $groups = [];
        foreach ($page['items'] as $a) {
            if ($tab === 'done') {
                $key = substr((string) $a['done_at'], 0, 10);
            } elseif ($a['done_at']) {
                $key = 'done';
            } else {
                $key = $a['due_at'] ? substr((string) $a['due_at'], 0, 10) : 'nodate';
            }
            $groups[$key] ??= [
                'label'   => self::dayLabel($key),
                'overdue' => $key !== 'done' && $key !== 'nodate' && $tab !== 'done' && $key < date('Y-m-d'),
                'items'   => [],
            ];
            $groups[$key]['items'][] = $a;
        }

        view('crm/activities/index', [
            'title'      => 'Δραστηριότητες',
            'tab'        => $tab,
            'counts'     => $counts,
            'groups'     => $groups,
            'page'       => $page,
            'filters'    => $filters,
            'scopeLabel' => Scope::label(),
        ]);
    }

    public function edit(string $id): void
    {
        $a = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        $tid = $this->tid();
        view('crm/activities/edit', [
            'title'   => 'Επεξεργασία δραστηριότητας',
            'a'       => $a,
            'contact' => $a['contact_id'] ? db()->first("SELECT id, TRIM(CONCAT(first_name, ' ', COALESCE(last_name, ''))) AS name FROM crm_contacts WHERE id = ? AND tenant_id = ?", [$a['contact_id'], $tid]) : null,
            'company' => $a['company_id'] ? db()->first('SELECT id, name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$a['company_id'], $tid]) : null,
            'branchId' => (int) old('branch_id', $a['branch_id'] ?? 0),
            'branches' => $a['company_id'] ? $this->companyBranches((int) $a['company_id']) : [],
            'deal'    => $a['deal_id'] ? db()->first('SELECT id, title AS name FROM crm_deals WHERE id = ? AND tenant_id = ?', [$a['deal_id'], $tid]) : null,
            'creator' => $a['created_by'] ? db()->first('SELECT id, name, email FROM users WHERE id = ?', [$a['created_by']]) : null,
            'return'  => self::safeReturn((string) input('return', '')),
        ]);
    }

    public function update(string $id): void
    {
        $before = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        $data = $this->validate([
            'type'         => 'required|in:call,meeting,email,task,deadline,note',
            'subject'      => 'required|max:190',
            'body'         => 'nullable|max:5000',
            'due_at'       => 'nullable|datetime',
            'duration_min' => 'nullable|integer',
            'priority'     => 'nullable|in:low,normal,high',
            'outcome'      => 'nullable|max:190',
            'assigned_to'  => 'nullable|integer',
            'contact_id'   => 'nullable|integer',
            'company_id'   => 'nullable|integer',
            'branch_id'    => 'nullable|integer',
            'deal_id'      => 'nullable|integer',
        ]);

        $isNote = $data['type'] === 'note';
        $done = $isNote || !empty($_POST['done']);
        $contactId = $this->relatedOrNull('crm_contacts', $data['contact_id']);
        $row = [
            'type'         => $data['type'],
            'subject'      => $data['subject'],
            'body'         => $data['body'] ?: null,
            'contact_id'   => $contactId,
            'company_id'   => $companyIdU = $this->relatedOrNull('crm_companies', $data['company_id']),
            'branch_id'    => $this->branchOf($companyIdU, $data['branch_id'] ?? null),
            'deal_id'      => $this->relatedOrNull('crm_deals', $data['deal_id']),
            'due_at'       => $data['due_at'] ? date('Y-m-d H:i:s', strtotime($data['due_at'])) : null,
            'duration_min' => $data['duration_min'] ? max(0, min(65535, (int) $data['duration_min'])) : null,
            'priority'     => $data['priority'] ?: 'normal',
            'outcome'      => ($data['outcome'] ?? '') !== '' ? $data['outcome'] : null,
            'assigned_to'  => $this->memberOrNull($data['assigned_to']),
            'done_at'      => $done ? ($before['done_at'] ?: now()) : null,
        ];
        db()->update('crm_activities', $row, 'id = ? AND tenant_id = ?', [$before['id'], $this->tid()]);

        $changes = Audit::diff($before, $row, array_keys($row));
        if ($changes) {
            Audit::log('crm.activity_updated', 'Ενημέρωση δραστηριότητας: ' . $row['subject'], 'activity', $before['id'], ['changes' => $changes]);
        }
        if ($row['assigned_to'] && (int) $row['assigned_to'] !== (int) $before['assigned_to'] && !$row['done_at'] && !$isNote) {
            \App\Notifications\Sources::activityAssigned((int) $row['assigned_to'], (int) $before['id'], array_merge($before, $row));
        }
        if (!$before['done_at'] && $row['done_at'] && !$isNote) {
            $this->touch($contactId);
            Audit::log('crm.activity_completed', 'Ολοκληρώθηκε: ' . $row['subject'], 'activity', $before['id']);
            Events::emit('activity.completed', 'activity', (int) $before['id'], array_merge($before, $row), $changes);
        }

        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect(self::safeReturn((string) input('return', '')) ?: '/crm/activities');
    }

    /**
     * Μαζικές ενέργειες (tab δραστηριοτήτων πελάτη). JSON.
     * do: complete | reopen | postpone (days | monday) | assign (assigned_to) | delete
     */
    public function bulk(): void
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))))), 0, 500);
        $do = (string) ($_POST['do'] ?? '');
        if (!$ids || !in_array($do, ['complete', 'reopen', 'postpone', 'assign', 'delete'], true)) {
            json(['ok' => false, 'error' => 'Δεν επιλέχθηκαν δραστηριότητες.'], 422);
        }
        if (!can($do === 'delete' ? 'crm.activities.delete' : 'crm.activities.edit')) {
            json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'], 403);
        }
        $tid = $this->tid();
        [$scopeSql, $scopeParams] = Scope::sql('assigned_to', 'created_by');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = db()->all("SELECT * FROM crm_activities WHERE tenant_id = ? AND id IN ({$in}) AND {$scopeSql}", [$tid, ...$ids, ...$scopeParams]);
        $assignee = null;
        if ($do === 'assign' && !($assignee = $this->memberOrNull($_POST['assigned_to'] ?? null))) {
            json(['ok' => false, 'error' => 'Επιλέξτε χρήστη.'], 422);
        }
        $n = 0;
        db()->transaction(function () use ($rows, $do, $tid, $assignee, &$n) {
            foreach ($rows as $a) {
                $id = (int) $a['id'];
                $where = ['id = ? AND tenant_id = ?', [$id, $tid]];
                switch ($do) {
                    case 'complete':
                    case 'reopen':
                        if ($a['type'] === 'note' || ($do === 'complete') === (bool) $a['done_at']) {
                            continue 2;
                        }
                        $done = $do === 'complete' ? now() : null;
                        db()->update('crm_activities', ['done_at' => $done], ...$where);
                        if ($done) {
                            $this->touch($a['contact_id'] ? (int) $a['contact_id'] : null);
                            Audit::log('crm.activity_completed', 'Ολοκληρώθηκε (μαζικά): ' . $a['subject'], 'activity', $id);
                            Events::emit('activity.completed', 'activity', $id, array_merge($a, ['done_at' => $done]));
                        }
                        break;
                    case 'postpone':
                        if ($a['done_at'] || $a['type'] === 'note') {
                            continue 2;
                        }
                        $days = (string) ($_POST['days'] ?? '1');
                        $base = $a['due_at'] ? max(strtotime((string) $a['due_at']), strtotime('today ' . date('H:i', strtotime((string) $a['due_at'])))) : strtotime('today 09:00');
                        $ts = $days === 'monday'
                            ? strtotime('next monday ' . date('H:i', $base), $base)
                            : strtotime('+' . max(1, min(365, (int) $days)) . ' days', $base);
                        $due = date('Y-m-d H:i:s', $ts);
                        db()->update('crm_activities', ['due_at' => $due], ...$where);
                        Audit::log('crm.activity_updated', 'Αναβολή: ' . $a['subject'], 'activity', $id, ['changes' => ['due_at' => ['from' => $a['due_at'], 'to' => $due]]]);
                        break;
                    case 'assign':
                        if ((int) $a['assigned_to'] === $assignee) {
                            continue 2;
                        }
                        db()->update('crm_activities', ['assigned_to' => $assignee], ...$where);
                        Audit::log('crm.activity_updated', 'Ανάθεση: ' . $a['subject'], 'activity', $id, ['changes' => ['assigned_to' => ['from' => $a['assigned_to'], 'to' => $assignee]]]);
                        if (!$a['done_at'] && $a['type'] !== 'note') {
                            \App\Notifications\Sources::activityAssigned($assignee, $id, $a);
                        }
                        break;
                    case 'delete':
                        db()->delete('crm_activities', ...$where);
                        Audit::log('crm.activity_deleted', 'Διαγραφή (μαζικά): ' . $a['subject'], 'activity', $id);
                        break;
                }
                $n++;
            }
        });
        $msg = [
            'complete' => 'Ολοκληρώθηκαν', 'reopen' => 'Άνοιξαν ξανά', 'postpone' => 'Αναβλήθηκαν',
            'assign' => 'Ανατέθηκαν', 'delete' => 'Διαγράφηκαν',
        ][$do] . ": {$n}";
        json(['ok' => true, 'count' => $n, 'message' => $msg]);
    }

    /** Μεταφορά σε άλλη ημέρα (drag & drop ημερολογίου). JSON {due_at: 'Y-m-d' | 'Y-m-d H:i'} */
    public function reschedule(string $id): void
    {
        $a = $this->findScoped('crm_activities', (int) $id, 'assigned_to', false, 'created_by');
        $raw = trim((string) ($_POST['due_at'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            // Διατήρηση της ώρας της δραστηριότητας
            $raw .= ' ' . ($a['due_at'] ? date('H:i:s', strtotime($a['due_at'])) : '09:00:00');
        }
        $ts = preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T]\d{2}:\d{2}(:\d{2})?$/', $raw, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? strtotime($raw)
            : false;
        if ($ts === false) {
            json(['error' => 'Μη έγκυρη ημερομηνία.'], 422);
        }
        $due = date('Y-m-d H:i:s', $ts);
        db()->update('crm_activities', ['due_at' => $due], 'id = ? AND tenant_id = ?', [$a['id'], $this->tid()]);
        if ((string) $a['due_at'] !== $due) {
            Audit::log('crm.activity_updated', 'Αλλαγή ημερομηνίας: ' . $a['subject'], 'activity', $a['id'], ['changes' => ['due_at' => ['from' => $a['due_at'], 'to' => $due]]]);
        }
        json(['ok' => true, 'id' => (int) $a['id'], 'due_at' => $due, 'message' => 'Μεταφέρθηκε: ' . self::dayLabel(date('Y-m-d', $ts)) . ' ' . date('H:i', $ts)]);
    }

    public function calendar(): void
    {
        [, , $assignee] = $this->assigneeFilter('all');
        view('crm/calendar/index', [
            'title'      => 'Ημερολόγιο',
            'assignee'   => $assignee,
            'scopeLabel' => Scope::label(),
        ]);
    }

    /** JSON δραστηριοτήτων για το ημερολόγιο: ?start=YYYY-MM-DD&end=YYYY-MM-DD[&assignee=me|all|id][&type=] */
    public function feed(): void
    {
        $start = self::parseDate((string) input('start', ''));
        $end = self::parseDate((string) input('end', ''));
        if (!$start || !$end || $end < $start || $start->diff($end)->days > 62) {
            json(['error' => 'Μη έγκυρο διάστημα ημερομηνιών.'], 422);
        }

        $where = ['a.tenant_id = ?', 'a.due_at >= ?', 'a.due_at < ?'];
        $params = [$this->tid(), $start->format('Y-m-d 00:00:00'), $end->modify('+1 day')->format('Y-m-d 00:00:00')];
        [$s, $p] = $this->scope('a.assigned_to', 'a.created_by');
        $where[] = $s;
        array_push($params, ...$p);
        [$as, $ap] = $this->assigneeFilter('all');
        $where[] = $as;
        array_push($params, ...$ap);
        $types = activity_types();
        if (isset($types[$type = (string) input('type', '')])) {
            $where[] = 'a.type = ?';
            $params[] = $type;
        }

        $rows = db()->all(
            'SELECT ' . self::ROW_SELECT . ' FROM crm_activities a ' . self::ROW_JOINS . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.due_at, a.id LIMIT 1500',
            $params
        );

        $canEdit = can('crm.activities.edit');
        $canDeals = can('crm.deals.view');
        $canContacts = can('crm.contacts.view');
        $canCompanies = can('crm.companies.view');
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $url = null;
            $related = null;
            if ($r['deal_id'] && $canDeals) {
                [$url, $related] = [url("/crm/deals/{$r['deal_id']}"), $r['deal_title']];
            } elseif ($r['contact_id'] && $canContacts) {
                [$url, $related] = [url("/crm/contacts/{$r['contact_id']}"), $r['contact_name']];
            } elseif ($r['company_id'] && $canCompanies) {
                [$url, $related] = [url("/crm/companies/{$r['company_id']}"), $r['company_name']];
            }
            $out[] = [
                'id'            => $id,
                'type'          => $r['type'],
                'type_label'    => $types[$r['type']][0] ?? $r['type'],
                'subject'       => $r['subject'],
                'body'          => $r['body'] ? mb_strimwidth((string) $r['body'], 0, 280, '…') : null,
                'due_at'        => $r['due_at'],
                'duration_min'  => $r['duration_min'] !== null ? (int) $r['duration_min'] : null,
                'done'          => $r['done_at'] !== null,
                'priority'      => $r['priority'],
                'color'         => $types[$r['type']][2] ?? '#64748b',
                'assigned_name' => $r['assigned_name'],
                'related'       => $related,
                'url'           => $url ?? ($canEdit ? url("/crm/activities/{$id}/edit") : null),
                'edit_url'      => $canEdit ? url("/crm/activities/{$id}/edit", ['return' => '/crm/calendar']) : null,
                'toggle_url'    => $canEdit && $r['type'] !== 'note' ? url("/crm/activities/{$id}/toggle") : null,
                'reschedule_url' => $canEdit ? url("/crm/activities/{$id}/reschedule") : null,
            ];
        }
        json(['data' => $out, 'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')]);
    }

    /** «Σήμερα · Τρίτη 16 Δεκεμβρίου» κ.λπ. για κλειδί Y-m-d (ή nodate/done) */
    public static function dayLabel(string $key): string
    {
        if ($key === 'nodate') {
            return 'Χωρίς ημερομηνία';
        }
        if ($key === 'done') {
            return 'Ολοκληρωμένες';
        }
        $ts = strtotime($key);
        if ($ts === false) {
            return $key;
        }
        $diff = (int) round(($ts - strtotime('today')) / 86400);
        $label = self::WEEKDAYS[(int) date('w', $ts)] . ' ' . date('j', $ts) . ' ' . self::MONTHS_GEN[(int) date('n', $ts)]
            . (date('Y', $ts) !== date('Y') ? ' ' . date('Y', $ts) : '');
        $prefix = match ($diff) {
            0       => 'Σήμερα · ',
            1       => 'Αύριο · ',
            -1      => 'Χθες · ',
            default => '',
        };
        return $prefix . $label;
    }

    /**
     * Φίλτρο υπευθύνου: me (δικές μου), all (όλες οι ορατές) ή id μέλους.
     * @return array{0: string, 1: array, 2: string}
     */
    private function assigneeFilter(string $default): array
    {
        $v = (string) input('assignee', '');
        $v = $v === '' ? $default : $v;
        $me = $this->userId();
        if ($v === 'me') {
            return ['(a.assigned_to = ? OR (a.assigned_to IS NULL AND a.created_by = ?))', [$me, $me], 'me'];
        }
        if (ctype_digit($v) && ($uid = $this->memberOrNull($v))) {
            return ['a.assigned_to = ?', [$uid], (string) $uid];
        }
        return ['1=1', [], 'all'];
    }

    /** WHERE της λίστας (χωρίς καρτέλα) */
    private function listFilters(): array
    {
        $where = ['a.tenant_id = ?'];
        $params = [$this->tid()];
        [$s, $p] = $this->scope('a.assigned_to', 'a.created_by');
        $where[] = $s;
        array_push($params, ...$p);

        [$as, $ap, $assignee] = $this->assigneeFilter('me');
        $where[] = $as;
        array_push($params, ...$ap);

        $type = (string) input('type', '');
        if (isset(activity_types()[$type])) {
            $where[] = 'a.type = ?';
            $params[] = $type;
        } else {
            $type = '';
        }
        $priority = (string) input('priority', '');
        if (in_array($priority, ['low', 'normal', 'high'], true)) {
            $where[] = 'a.priority = ?';
            $params[] = $priority;
        } else {
            $priority = '';
        }
        $q = trim((string) input('q', ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $where[] = "(a.subject LIKE ? OR CONCAT_WS(' ', c.first_name, c.last_name) LIKE ? OR co.name LIKE ? OR d.title LIKE ?)";
            array_push($params, $like, $like, $like, $like);
        }
        return [$where, $params, compact('assignee', 'type', 'priority', 'q')];
    }

    /** @return array<string, array{0: string, 1: array}> */
    private function tabConditions(bool $includeNotes): array
    {
        $today = date('Y-m-d 00:00:00');
        $tomorrow = date('Y-m-d 00:00:00', strtotime('+1 day'));
        $weekEnd = date('Y-m-d 00:00:00', strtotime('+8 days'));
        return [
            'today'   => ['(a.done_at IS NULL AND a.due_at >= ? AND a.due_at < ?)', [$today, $tomorrow]],
            'overdue' => ['(a.done_at IS NULL AND a.due_at < ?)', [now()]],
            'week'    => ['(a.done_at IS NULL AND a.due_at >= ? AND a.due_at < ?)', [$tomorrow, $weekEnd]],
            'nodate'  => ['(a.done_at IS NULL AND a.due_at IS NULL)', []],
            'done'    => ['(a.done_at IS NOT NULL' . ($includeNotes ? '' : " AND a.type <> 'note'") . ')', []],
            'all'     => ['1=1', []],
        ];
    }

    private static function parseDate(string $v): ?\DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $d : null;
    }

    /** Μόνο εσωτερικά paths του CRM για επιστροφή μετά την αποθήκευση */
    private static function safeReturn(string $path): string
    {
        return preg_match('#^/crm(/[A-Za-z0-9/_\-]*)?(\?[A-Za-z0-9_\-=&%.+\[\]]*)?$#', $path) ? $path : '';
    }

    private function touch(?int $contactId): void
    {
        if ($contactId) {
            db()->query('UPDATE crm_contacts SET last_activity_at = ? WHERE id = ? AND tenant_id = ?', [now(), $contactId, $this->tid()]);
        }
    }
}

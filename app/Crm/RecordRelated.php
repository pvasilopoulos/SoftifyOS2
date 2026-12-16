<?php
declare(strict_types=1);

namespace App\Crm;

/**
 * Σχετικές εγγραφές για τις ενότητες «Σχετικές εγγραφές» των διατάξεων σελίδας
 * (π.χ. ανοιχτές ευκαιρίες ή ανεξόφλητα τιμολόγια ενός πελάτη).
 *
 * Κάθε λίστα ελέγχει το δικαίωμα προβολής της και την ορατότητα (Scope) όπως οι κανονικές λίστες,
 * και η ίδια η εγγραφή ελέγχεται ότι ανήκει στον οργανισμό και φαίνεται στον χρήστη.
 */
final class RecordRelated
{
    /** σχέση => [ετικέτα, εικονίδιο, φίλτρα, οντότητες όπου υπάρχει] */
    public const RELS = [
        'contacts'   => ['Επαφές', 'users', ['all' => 'Όλες'], ['company']],
        'deals'      => ['Ευκαιρίες', 'target', ['open' => 'Ανοιχτές', 'won' => 'Κερδισμένες', 'lost' => 'Χαμένες', 'all' => 'Όλες'], ['company', 'contact', 'branch']],
        'branches'   => ['Υποκαταστήματα', 'map-pin', ['all' => 'Όλα'], ['company']],
        'documents'  => ['Προσφορές & τιμολόγια', 'receipt', ['all' => 'Όλα', 'quote' => 'Προσφορές', 'invoice' => 'Τιμολόγια', 'unpaid' => 'Ανεξόφλητα τιμολόγια'], ['company', 'contact', 'deal', 'branch']],
        'activities' => ['Δραστηριότητες', 'check-square', ['open' => 'Ανοιχτές', 'overdue' => 'Καθυστερημένες', 'done' => 'Ολοκληρωμένες', 'all' => 'Όλες'], ['company', 'contact', 'deal', 'branch']],
    ];
    private const FK = ['company' => 'company_id', 'contact' => 'contact_id', 'deal' => 'deal_id', 'branch' => 'branch_id'];
    private const PERM = ['contacts' => 'crm.contacts.view', 'deals' => 'crm.deals.view', 'branches' => 'crm.companies.view', 'activities' => 'crm.activities.view'];

    /** Οι σχέσεις που μπορεί να βάλει ο χρήστης σε αυτή τη σελίδα (για τον επεξεργαστή) */
    public static function available(string $entity): array
    {
        $out = [];
        foreach (self::RELS as $k => [$label, $icon, $filters, $entities]) {
            if (in_array($entity, $entities, true) && self::allowed($k)) {
                $out[] = ['key' => $k, 'label' => $label, 'icon' => $icon, 'filters' => $filters];
            }
        }
        return $out;
    }

    private static function allowed(string $rel): bool
    {
        if ($rel === 'documents') {
            return can_any(['crm.quotes.view', 'crm.invoices.view']);
        }
        return can(self::PERM[$rel]);
    }

    /** Η εγγραφή ανήκει στον οργανισμό και ο χρήστης τη βλέπει */
    public static function canSeeRecord(string $entity, int $id): bool
    {
        $tid = \App\Core\Tenant::id();
        $row = match ($entity) {
            'company' => db()->first('SELECT owner_id FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $tid]),
            'contact' => db()->first('SELECT owner_id FROM crm_contacts WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $tid]),
            'deal'    => db()->first('SELECT owner_id FROM crm_deals WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$id, $tid]),
            'branch'  => db()->first('SELECT co.owner_id FROM crm_branches b JOIN crm_companies co ON co.id = b.company_id WHERE b.id = ? AND b.tenant_id = ? AND b.deleted_at IS NULL', [$id, $tid]),
            default   => null,
        };
        return $row !== null && Scope::canSee($row['owner_id'] ?? null);
    }

    /**
     * @return array{rows: list<array{title: string, sub: string, right: string, url: ?string, icon: string, tone: string}>, total: int}
     */
    public static function rows(string $entity, int $id, string $rel, string $filter, int $limit): array
    {
        $def = self::RELS[$rel] ?? null;
        if (!$def || !in_array($entity, $def[3], true) || !self::allowed($rel) || !isset($def[2][$filter])) {
            return ['rows' => [], 'total' => 0];
        }
        $limit = max(1, min(50, $limit));
        $tid = \App\Core\Tenant::id();
        $fk = self::FK[$entity];
        $rows = [];

        if ($rel === 'contacts') {
            [$s, $p] = Scope::sql('c.owner_id');
            $where = "c.tenant_id = ? AND c.{$fk} = ? AND c.deleted_at IS NULL AND {$s}";
            $total = (int) db()->value("SELECT COUNT(*) FROM crm_contacts c WHERE {$where}", [$tid, $id, ...$p]);
            foreach (db()->all("SELECT c.id, c.first_name, c.last_name, c.job_title, c.email, c.mobile, c.phone FROM crm_contacts c WHERE {$where} ORDER BY c.first_name, c.last_name LIMIT {$limit}", [$tid, $id, ...$p]) as $r) {
                $rows[] = self::row(trim($r['first_name'] . ' ' . $r['last_name']), implode(' · ', array_filter([$r['job_title'], $r['email']])), (string) ($r['mobile'] ?: $r['phone']), url('/crm/contacts/' . $r['id']), 'user');
            }
        } elseif ($rel === 'deals') {
            [$s, $p] = Scope::sql('d.owner_id');
            $where = "d.tenant_id = ? AND d.{$fk} = ? AND d.deleted_at IS NULL AND {$s}" . ($filter !== 'all' ? ' AND d.status = ?' : '');
            $params = [$tid, $id, ...$p, ...($filter !== 'all' ? [$filter] : [])];
            $total = (int) db()->value("SELECT COUNT(*) FROM crm_deals d WHERE {$where}", $params);
            foreach (db()->all("SELECT d.id, d.title, d.amount, d.currency, d.status, d.expected_close, s.name AS stage FROM crm_deals d LEFT JOIN crm_stages s ON s.id = d.stage_id WHERE {$where} ORDER BY d.status = 'open' DESC, d.created_at DESC LIMIT {$limit}", $params) as $r) {
                $sub = $r['status'] === 'open' ? ($r['stage'] ?? '') . ($r['expected_close'] ? ' · κλείσιμο ' . format_date($r['expected_close'], 'd/m/Y') : '') : ($r['status'] === 'won' ? 'Κερδισμένη' : 'Χαμένη');
                $rows[] = self::row((string) $r['title'], $sub, money($r['amount'], $r['currency']), url('/crm/deals/' . $r['id']), 'target', $r['status'] === 'won' ? 'success' : ($r['status'] === 'lost' ? 'muted' : ''));
            }
        } elseif ($rel === 'branches') {
            $where = "b.tenant_id = ? AND b.{$fk} = ? AND b.deleted_at IS NULL";
            $total = (int) db()->value("SELECT COUNT(*) FROM crm_branches b WHERE {$where}", [$tid, $id]);
            foreach (db()->all("SELECT b.id, b.name, b.city, b.address, b.is_headquarters FROM crm_branches b WHERE {$where} ORDER BY b.is_headquarters DESC, b.name LIMIT {$limit}", [$tid, $id]) as $r) {
                $rows[] = self::row((string) $r['name'], implode(', ', array_filter([$r['address'], $r['city']])), $r['is_headquarters'] ? 'Έδρα' : '', url('/crm/branches/' . $r['id']), 'map-pin');
            }
        } elseif ($rel === 'documents') {
            $types = array_values(array_filter(['quote', 'invoice'], static fn ($t) => can("crm.{$t}s.view")));
            if (in_array($filter, ['quote', 'invoice'], true)) {
                $types = array_values(array_intersect($types, [$filter]));
            } elseif ($filter === 'unpaid') {
                $types = array_values(array_intersect($types, ['invoice']));
            }
            if (!$types) {
                return ['rows' => [], 'total' => 0];
            }
            [$s, $p] = Scope::sql('owner_id');
            $where = "tenant_id = ? AND {$fk} = ? AND deleted_at IS NULL AND type IN (" . implode(',', array_fill(0, count($types), '?')) . ") AND {$s}"
                . ($filter === 'unpaid' ? " AND status IN ('issued', 'partially_paid', 'overdue')" : '');
            $params = [$tid, $id, ...$types, ...$p];
            $total = (int) db()->value("SELECT COUNT(*) FROM crm_documents WHERE {$where}", $params);
            foreach (db()->all("SELECT id, type, number, title, status, total, amount_paid, currency, issue_date, due_date FROM crm_documents WHERE {$where} ORDER BY issue_date DESC, id DESC LIMIT {$limit}", $params) as $r) {
                $st = document_statuses($r['type'])[$r['status']] ?? [$r['status'], 'muted'];
                $sub = ($r['type'] === 'quote' ? 'Προσφορά' : 'Τιμολόγιο') . ' · ' . $st[0] . ($r['issue_date'] ? ' · ' . format_date($r['issue_date'], 'd/m/Y') : '');
                $rows[] = self::row(trim($r['number'] . ($r['title'] ? ' — ' . $r['title'] : '')), $sub, money($r['total'], $r['currency']), url('/crm/' . $r['type'] . 's/' . $r['id']), $r['type'] === 'quote' ? 'file' : 'receipt', $st[1] === 'danger' ? 'danger' : ($st[1] === 'success' ? 'success' : ''));
            }
        } else {
            [$s, $p] = Scope::sql('a.assigned_to', 'a.created_by');
            $cond = match ($filter) {
                'open'    => ' AND a.done_at IS NULL',
                'overdue' => ' AND a.done_at IS NULL AND a.due_at < NOW()',
                'done'    => ' AND a.done_at IS NOT NULL',
                default   => '',
            };
            $order = match ($filter) {
                'open', 'overdue' => 'a.due_at IS NULL, a.due_at',
                'done'            => 'a.done_at DESC',
                default           => 'COALESCE(a.done_at, a.due_at, a.created_at) DESC',
            };
            $where = "a.tenant_id = ? AND a.{$fk} = ? AND {$s}{$cond}";
            $total = (int) db()->value("SELECT COUNT(*) FROM crm_activities a WHERE {$where}", [$tid, $id, ...$p]);
            $types = activity_types();
            $canEdit = can('crm.activities.edit');
            foreach (db()->all("SELECT a.id, a.type, a.subject, a.due_at, a.done_at FROM crm_activities a WHERE {$where} ORDER BY {$order} LIMIT {$limit}", [$tid, $id, ...$p]) as $r) {
                $late = !$r['done_at'] && $r['due_at'] && $r['due_at'] < date('Y-m-d H:i:s');
                $when = $r['done_at'] ? 'Έγινε ' . format_date($r['done_at']) : ($r['due_at'] ? format_date($r['due_at']) : 'Χωρίς προθεσμία');
                $rows[] = self::row((string) ($r['subject'] ?: ($types[$r['type']][0] ?? 'Δραστηριότητα')), ($types[$r['type']][0] ?? '') . ' · ' . $when, '', $canEdit ? url('/crm/activities/' . $r['id'] . '/edit') : null, $types[$r['type']][1] ?? 'check-square', $late ? 'danger' : ($r['done_at'] ? 'muted' : ''));
            }
        }
        return ['rows' => $rows, 'total' => $total];
    }

    private static function row(string $title, string $sub, string $right, ?string $url, string $icon, string $tone = ''): array
    {
        return ['title' => $title !== '' ? $title : '—', 'sub' => $sub, 'right' => $right, 'url' => $url, 'icon' => $icon, 'tone' => $tone];
    }
}

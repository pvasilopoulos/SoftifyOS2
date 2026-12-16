<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/** Δραστηριότητες και ιστορικό αλλαγών για τη σελίδα μιας εγγραφής */
final class Timeline
{
    /**
     * @param string $entity contact | company | deal
     * @return array{open: array, done: array}
     */
    public static function activities(string $entity, int $id): array
    {
        $col = ['contact' => 'a.contact_id', 'company' => 'a.company_id', 'deal' => 'a.deal_id'][$entity];
        [$scopeSql, $scopeParams] = Scope::sql('a.assigned_to', 'a.created_by');
        $rows = db()->all(
            "SELECT a.*, u.name AS assigned_name, u.email AS assigned_email, cu.name AS creator_name,
                    au.name AS automation_name, d.title AS deal_title,
                    TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS contact_name
             FROM crm_activities a
             LEFT JOIN users u ON u.id = a.assigned_to
             LEFT JOIN users cu ON cu.id = a.created_by
             LEFT JOIN crm_automations au ON au.id = a.automation_id
             LEFT JOIN crm_deals d ON d.id = a.deal_id
             LEFT JOIN crm_contacts c ON c.id = a.contact_id
             WHERE a.tenant_id = ? AND {$col} = ? AND {$scopeSql}
             ORDER BY a.done_at IS NOT NULL, CASE WHEN a.done_at IS NULL THEN a.due_at END IS NULL, a.due_at, a.done_at DESC, a.id DESC
             LIMIT 200",
            [Tenant::id(), $id, ...$scopeParams]
        );
        $out = ['open' => [], 'done' => []];
        foreach ($rows as $r) {
            $out[$r['done_at'] ? 'done' : 'open'][] = $r;
        }
        return $out;
    }

    /** Ιστορικό αλλαγών από το audit log */
    public static function history(string $entity, int $id, int $limit = 50): array
    {
        return db()->all(
            'SELECT l.*, u.name AS user_name, u.email AS user_email FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id
             WHERE l.tenant_id = ? AND l.entity_type = ? AND l.entity_id = ? ORDER BY l.id DESC LIMIT ' . (int) $limit,
            [Tenant::id(), $entity, (string) $id]
        );
    }
}

<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Δραστηριότητες ενός πελάτη για το tab «Δραστηριότητες»: όλες οι εγγραφές (με την ορατότητα του χρήστη),
 * στατιστικά, ρυθμός ανά μήνα και λίστες για τα φίλτρα.
 */
final class ActivityInsights
{
    /** Τύποι που μετρούν ως «επαφή» με τον πελάτη */
    public const TOUCH = ['call', 'meeting', 'email'];

    public static function forCompany(int $companyId, int $limit = 2000): array
    {
        $tid = (int) Tenant::id();
        [$scopeSql, $scopeParams] = Scope::sql('a.assigned_to', 'a.created_by');
        $rows = db()->all(
            "SELECT a.id, a.type, a.subject, a.body, a.contact_id, a.deal_id, a.branch_id, a.due_at, a.duration_min, a.priority,
                    a.outcome, a.done_at, a.assigned_to, a.created_by, a.created_at, a.updated_at,
                    u.name AS assigned_name, u.email AS assigned_email, cu.name AS creator_name, au.name AS automation_name,
                    d.title AS deal_title, b.name AS branch_name,
                    TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))) AS contact_name
             FROM crm_activities a
             LEFT JOIN users u ON u.id = a.assigned_to
             LEFT JOIN users cu ON cu.id = a.created_by
             LEFT JOIN crm_automations au ON au.id = a.automation_id
             LEFT JOIN crm_deals d ON d.id = a.deal_id
             LEFT JOIN crm_branches b ON b.id = a.branch_id
             LEFT JOIN crm_contacts c ON c.id = a.contact_id
             WHERE a.tenant_id = ? AND a.company_id = ? AND {$scopeSql}
             ORDER BY a.done_at IS NOT NULL, a.due_at IS NULL, a.due_at, a.done_at DESC, a.id DESC
             LIMIT " . $limit,
            [$tid, $companyId, ...$scopeParams]
        );

        $now = time();
        $today = strtotime('today');
        $stats = ['total' => count($rows), 'open' => 0, 'overdue' => 0, 'today' => 0, 'week' => 0, 'done30' => 0, 'notes' => 0,
                  'last_touch' => null, 'next_due' => null, 'on_time' => null, 'per_month' => 0.0, 'minutes90' => 0];
        $byType = $byUser = [];
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -{$i} months"))] = ['done' => 0, 'created' => 0];
        }
        $dueDone = $dueOnTime = 0;
        $last6 = 0;
        $since6 = strtotime('first day of -5 months 00:00');

        foreach ($rows as &$r) {
            $isNote = $r['type'] === 'note';
            $due = $r['due_at'] ? strtotime((string) $r['due_at']) : null;
            $done = $r['done_at'] ? strtotime((string) $r['done_at']) : null;
            $r['status'] = match (true) {
                $isNote                        => 'note',
                $done !== null                 => 'done',
                $due !== null && $due < $now   => 'overdue',
                $due !== null && $due < $today + 86400 => 'today',
                default                        => 'upcoming',
            };
            $byType[$r['type']] = ($byType[$r['type']] ?? 0) + 1;
            if ($r['assigned_to']) {
                $byUser[(int) $r['assigned_to']] ??= ['name' => (string) $r['assigned_name'], 'email' => (string) $r['assigned_email'], 'open' => 0, 'done' => 0];
                $byUser[(int) $r['assigned_to']][$done !== null || $isNote ? 'done' : 'open']++;
            }
            if ($isNote) {
                $stats['notes']++;
            } elseif ($done === null) {
                $stats['open']++;
                $stats['overdue'] += $r['status'] === 'overdue' ? 1 : 0;
                $stats['today'] += $r['status'] === 'today' ? 1 : 0;
                $stats['week'] += $due !== null && $due >= $now && $due < strtotime('+7 days', $today) ? 1 : 0;
                if ($due !== null && $due >= $now && ($stats['next_due'] === null || $due < strtotime($stats['next_due']))) {
                    $stats['next_due'] = $r['due_at'];
                }
            } else {
                $stats['done30'] += $done >= strtotime('-30 days', $now) ? 1 : 0;
                if ($due !== null) {
                    $dueDone++;
                    $dueOnTime += $done <= strtotime(date('Y-m-d 23:59:59', $due)) ? 1 : 0;
                }
                if (in_array($r['type'], self::TOUCH, true) && ($stats['last_touch'] === null || $done > strtotime($stats['last_touch']))) {
                    $stats['last_touch'] = $r['done_at'];
                }
                if ($done >= strtotime('-90 days', $now) && $r['duration_min']) {
                    $stats['minutes90'] += (int) $r['duration_min'];
                }
            }
            $created = strtotime((string) $r['created_at']);
            $mk = date('Y-m', $created);
            if (isset($months[$mk])) {
                $months[$mk]['created']++;
            }
            $doneOrNote = $done ?? ($isNote ? $created : null);
            if ($doneOrNote !== null) {
                $dk = date('Y-m', $doneOrNote);
                if (isset($months[$dk])) {
                    $months[$dk]['done']++;
                }
                $last6 += $doneOrNote >= $since6 ? 1 : 0;
            }
        }
        unset($r);
        $stats['on_time'] = $dueDone ? (int) round(100 * $dueOnTime / $dueDone) : null;
        $stats['per_month'] = round($last6 / 6, 1);
        $stats['days_since_touch'] = $stats['last_touch'] ? (int) floor(($today - strtotime(date('Y-m-d', strtotime($stats['last_touch'])))) / 86400) : null;
        arsort($byType);
        uasort($byUser, static fn ($a, $b) => ($b['open'] + $b['done']) <=> ($a['open'] + $a['done']));

        $pick = static function (string $idCol, string $nameCol) use ($rows): array {
            $out = [];
            foreach ($rows as $r) {
                if ($r[$idCol] && $r[$nameCol] !== null && $r[$nameCol] !== '') {
                    $out[(int) $r[$idCol]] = (string) $r[$nameCol];
                }
            }
            asort($out);
            return $out;
        };

        return [
            'rows'     => $rows,
            'stats'    => $stats,
            'byType'   => $byType,
            'byUser'   => $byUser,
            'months'   => $months,
            'contacts' => $pick('contact_id', 'contact_name'),
            'deals'    => $pick('deal_id', 'deal_title'),
            'branches' => $pick('branch_id', 'branch_name'),
        ];
    }
}

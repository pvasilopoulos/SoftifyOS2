<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Gate;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        $uid = (int) $user['id'];
        $resolved = Gate::resolve($uid);
        $data = [
            'title'    => 'Πίνακας ελέγχου',
            'resolved' => $resolved,
            'stats'    => null,
            'chart'    => [],
            'recent'   => [],
            'roles'    => [],
        ];

        if (can('dashboard.view')) {
            $data['stats'] = db()->first(
                "SELECT
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL) AS total,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'active') AS active,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'pending') AS pending,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'suspended') AS suspended,
                    (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND created_at >= ?) AS new_month,
                    (SELECT COUNT(*) FROM roles) AS roles,
                    (SELECT COUNT(*) FROM permissions) AS permissions,
                    (SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE revoked_at IS NULL AND last_activity >= ?) AS online,
                    (SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND created_at >= ?) AS failed_24h",
                [date('Y-m-d H:i:s', strtotime('-30 days')), date('Y-m-d H:i:s', strtotime('-15 minutes')), date('Y-m-d H:i:s', strtotime('-24 hours'))]
            );

            // Συνδέσεις 14 ημερών
            $rows = db()->all(
                'SELECT DATE(created_at) AS d, SUM(success = 1) AS ok, SUM(success = 0) AS fail
                 FROM login_attempts WHERE created_at >= ? GROUP BY DATE(created_at)',
                [date('Y-m-d 00:00:00', strtotime('-13 days'))]
            );
            $byDay = array_column($rows, null, 'd');
            $days = ['Κυρ', 'Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ'];
            for ($i = 13; $i >= 0; $i--) {
                $ts = strtotime("-{$i} days");
                $d = date('Y-m-d', $ts);
                $data['chart'][] = [
                    'label' => $days[(int) date('w', $ts)] . ' ' . date('j/n', $ts),
                    'ok'    => (int) ($byDay[$d]['ok'] ?? 0),
                    'fail'  => (int) ($byDay[$d]['fail'] ?? 0),
                ];
            }

            $data['roles'] = db()->all(
                'SELECT r.label, r.color, COUNT(u.id) AS total FROM roles r
                 LEFT JOIN user_roles ur ON ur.role_id = r.id AND (ur.expires_at IS NULL OR ur.expires_at > ?)
                 LEFT JOIN users u ON u.id = ur.user_id AND u.deleted_at IS NULL
                 GROUP BY r.id ORDER BY r.level DESC',
                [now()]
            );
        }

        if (can('audit.view')) {
            $data['recent'] = db()->all(
                'SELECT a.*, u.name AS user_name, u.email AS user_email FROM audit_logs a
                 LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8'
            );
        } else {
            $data['recent'] = db()->all(
                'SELECT a.*, u.name AS user_name, u.email AS user_email FROM audit_logs a
                 LEFT JOIN users u ON u.id = a.user_id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 8',
                [$uid]
            );
        }

        view('dashboard/index', $data);
    }
}

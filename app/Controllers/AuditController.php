<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;

final class AuditController extends Controller
{
    public function index(): void
    {
        [$from, $params] = $this->filters();
        $page = $this->paginate($from, $params, 'a.*, u.name AS user_name, u.email AS user_email, i.name AS impersonator_name', 'a.id DESC', 25);

        view('audit/index', [
            'title'   => 'Καταγραφή ενεργειών',
            'page'    => $page,
            'actions' => array_column(db()->all('SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action'),
            'users'   => db()->all('SELECT DISTINCT u.id, u.name FROM audit_logs a JOIN users u ON u.id = a.user_id ORDER BY u.name'),
        ]);
    }

    public function export(): void
    {
        [$from, $params] = $this->filters();
        $rows = db()->all("SELECT a.*, u.email AS user_email, i.email AS impersonator_email {$from} ORDER BY a.id DESC LIMIT 50000", $params);
        Audit::log('audit.exported', 'Εξαγωγή ' . count($rows) . ' εγγραφών καταγραφής');

        $this->csv('audit-' . date('Ymd-His') . '.csv',
            ['ID', 'Ημερομηνία', 'Χρήστης', 'Impersonator', 'Ενέργεια', 'Περιγραφή', 'Οντότητα', 'IP', 'Λεπτομέρειες'],
            (static function () use ($rows) {
                foreach ($rows as $r) {
                    yield [
                        $r['id'], $r['created_at'], $r['user_email'], $r['impersonator_email'], $r['action'],
                        $r['description'], trim(($r['entity_type'] ?? '') . ' #' . ($r['entity_id'] ?? ''), ' #'), $r['ip'], $r['meta'],
                    ];
                }
            })()
        );
    }

    /** @return array{0: string, 1: array} */
    private function filters(): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($user = (int) input('user', 0)) {
            $where[] = 'a.user_id = ?';
            $params[] = $user;
        }
        if ($action = (string) input('action', '')) {
            if (str_ends_with($action, '.*')) {
                $where[] = 'a.action LIKE ?';
                $params[] = substr($action, 0, -1) . '%';
            } else {
                $where[] = 'a.action = ?';
                $params[] = $action;
            }
        }
        if (($fromDate = (string) input('from', '')) && strtotime($fromDate)) {
            $where[] = 'a.created_at >= ?';
            $params[] = date('Y-m-d 00:00:00', strtotime($fromDate));
        }
        if (($toDate = (string) input('to', '')) && strtotime($toDate)) {
            $where[] = 'a.created_at <= ?';
            $params[] = date('Y-m-d 23:59:59', strtotime($toDate));
        }
        if (($q = trim((string) input('q', ''))) !== '') {
            $where[] = '(a.description LIKE ? OR a.ip LIKE ? OR a.action LIKE ?)';
            $like = '%' . addcslashes($q, '%_') . '%';
            array_push($params, $like, $like, $like);
        }
        if ($entity = (string) input('entity', '')) {
            $where[] = 'a.entity_type = ?';
            $params[] = $entity;
            if ($eid = (string) input('entity_id', '')) {
                $where[] = 'a.entity_id = ?';
                $params[] = $eid;
            }
        }
        return [
            'FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN users i ON i.id = a.impersonator_id WHERE ' . implode(' AND ', $where),
            $params,
        ];
    }
}

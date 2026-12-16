<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Gate;

/**
 * REST API v1 — αυθεντικοποίηση με "Authorization: Bearer sft_..." ή με session.
 */
final class ApiController extends Controller
{
    public function me(): void
    {
        $user = $this->user();
        $r = Gate::resolve((int) $user['id']);
        json([
            'data' => $this->present($user) + [
                'roles'       => array_values(array_map(static fn ($x) => ['name' => $x['role']['name'], 'label' => $x['role']['label'], 'inherited' => !$x['direct']], $r['roles'])),
                'permissions' => array_keys(array_diff_key($r['allow'], $r['deny'])),
                'denied'      => array_keys($r['deny']),
            ],
        ]);
    }

    public function users(): void
    {
        $where = ['deleted_at IS NULL'];
        $params = [];
        if (($q = trim((string) input('q', ''))) !== '') {
            $where[] = '(name LIKE ? OR email LIKE ?)';
            $like = '%' . addcslashes($q, '%_') . '%';
            array_push($params, $like, $like);
        }
        if (in_array($status = (string) input('status', ''), ['active', 'pending', 'suspended'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $page = $this->paginate('FROM users WHERE ' . implode(' AND ', $where), $params, '*', 'id ASC', (int) input('per_page', 25));
        $roles = $this->rolesFor(array_column($page['items'], 'id'));

        json([
            'data' => array_map(fn ($u) => $this->present($u) + ['roles' => $roles[(int) $u['id']] ?? []], $page['items']),
            'meta' => ['total' => $page['total'], 'page' => $page['page'], 'pages' => $page['pages'], 'per_page' => $page['perPage']],
        ]);
    }

    public function showUser(string $id): void
    {
        $u = db()->first('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$u) {
            json(['error' => 'Not found'], 404);
        }
        $r = Gate::resolve((int) $u['id']);
        json(['data' => $this->present($u) + [
            'roles'       => $this->rolesFor([(int) $u['id']])[(int) $u['id']] ?? [],
            'permissions' => array_keys(array_diff_key($r['allow'], $r['deny'])),
        ]]);
    }

    public function roles(): void
    {
        json(['data' => db()->all('SELECT id, name, label, description, color, level, parent_id, is_system FROM roles ORDER BY level DESC')]);
    }

    /** GET /api/v1/can?permission=users.edit */
    public function can(): void
    {
        $perm = (string) input('permission', '');
        json(['permission' => $perm, 'allowed' => $perm !== '' && can($perm)]);
    }

    /** Αναζήτηση για το command palette */
    public function search(): void
    {
        $q = trim((string) input('q', ''));
        $results = [];
        if (mb_strlen($q) >= 2) {
            $like = '%' . addcslashes($q, '%_') . '%';
            if (can('users.view')) {
                foreach (db()->all('SELECT id, name, email FROM users WHERE deleted_at IS NULL AND (name LIKE ? OR email LIKE ? OR username LIKE ?) ORDER BY name LIMIT 6', [$like, $like, $like]) as $u) {
                    $results[] = ['type' => 'Χρήστης', 'title' => $u['name'], 'subtitle' => $u['email'], 'url' => url("/users/{$u['id']}")];
                }
            }
            if (can('roles.view')) {
                foreach (db()->all('SELECT id, label, name FROM roles WHERE label LIKE ? OR name LIKE ? LIMIT 4', [$like, $like]) as $r) {
                    $results[] = ['type' => 'Ρόλος', 'title' => $r['label'], 'subtitle' => $r['name'], 'url' => url("/roles/{$r['id']}/edit")];
                }
            }
            if (can('permissions.view')) {
                foreach (db()->all('SELECT name, label FROM permissions WHERE label LIKE ? OR name LIKE ? LIMIT 4', [$like, $like]) as $p) {
                    $results[] = ['type' => 'Δικαίωμα', 'title' => $p['label'], 'subtitle' => $p['name'], 'url' => url('/permissions', ['q' => $p['name']])];
                }
            }
            // CRM του τρέχοντος οργανισμού, με τους ίδιους κανόνες ορατότητας
            if ($tid = \App\Core\Tenant::id()) {
                $crm = [
                    ['crm.contacts.view', 'Επαφή', 'crm_contacts', "CONCAT(first_name, ' ', last_name)", 'COALESCE(email, phone, \'\')', ['first_name', 'last_name', 'email', 'phone', 'mobile'], '/crm/contacts/'],
                    ['crm.companies.view', 'Πελάτης', 'crm_companies', 'name', 'COALESCE(city, vat_number, \'\')', ['name', 'vat_number', 'email'], '/crm/companies/'],
                    ['crm.deals.view', 'Ευκαιρία', 'crm_deals', 'title', "CONCAT(FORMAT(amount, 2, 'el_GR'), ' ', currency)", ['title'], '/crm/deals/'],
                ];
                foreach ($crm as [$perm, $type, $table, $title, $sub, $cols, $path]) {
                    if (!can($perm)) {
                        continue;
                    }
                    [$scopeSql, $scopeParams] = \App\Crm\Scope::sql('owner_id');
                    $or = implode(' OR ', array_map(static fn ($c) => "{$c} LIKE ?", $cols));
                    $rows = db()->all(
                        "SELECT id, {$title} AS t, {$sub} AS s FROM {$table} WHERE tenant_id = ? AND deleted_at IS NULL AND {$scopeSql} AND ({$or}) ORDER BY id DESC LIMIT 5",
                        array_merge([$tid], $scopeParams, array_fill(0, count($cols), $like))
                    );
                    foreach ($rows as $r) {
                        $results[] = ['type' => $type, 'title' => $r['t'], 'subtitle' => $r['s'], 'url' => url($path . $r['id'])];
                    }
                }
                if (can('crm.quotes.view') || can('crm.invoices.view')) {
                    [$scopeSql, $scopeParams] = \App\Crm\Scope::sql('owner_id');
                    $types = array_values(array_filter(['quote', 'invoice'], static fn ($t) => can("crm.{$t}s.view")));
                    $rows = db()->all(
                        'SELECT id, type, number, title FROM crm_documents WHERE tenant_id = ? AND deleted_at IS NULL AND type IN (' . implode(',', array_fill(0, count($types), '?')) . ") AND {$scopeSql} AND (number LIKE ? OR title LIKE ?) ORDER BY id DESC LIMIT 4",
                        array_merge([$tid], $types, $scopeParams, [$like, $like])
                    );
                    foreach ($rows as $r) {
                        $results[] = ['type' => $r['type'] === 'quote' ? 'Προσφορά' : 'Τιμολόγιο', 'title' => $r['number'], 'subtitle' => $r['title'] ?? '', 'url' => url("/crm/{$r['type']}s/{$r['id']}")];
                    }
                }
            }
        }
        json(['data' => $results]);
    }

    private function present(array $u): array
    {
        return [
            'id'            => (int) $u['id'],
            'uuid'          => $u['uuid'],
            'name'          => $u['name'],
            'email'         => $u['email'],
            'username'      => $u['username'],
            'status'        => $u['status'],
            'job_title'     => $u['job_title'],
            'two_factor'    => (bool) $u['totp_enabled'],
            'last_login_at' => $u['last_login_at'],
            'created_at'    => $u['created_at'],
        ];
    }

    private function rolesFor(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (db()->all(
            'SELECT ur.user_id, r.name, r.label, ur.expires_at FROM user_roles ur JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id IN (' . Database::in($ids) . ') AND (ur.expires_at IS NULL OR ur.expires_at > ?)',
            [...$ids, now()]
        ) as $r) {
            $out[(int) $r['user_id']][] = ['name' => $r['name'], 'label' => $r['label'], 'expires_at' => $r['expires_at']];
        }
        return $out;
    }
}

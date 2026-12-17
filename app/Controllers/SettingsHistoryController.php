<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Locale;
use App\Core\SecurityPolicy;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Tenant;
use Throwable;

/**
 * Ρυθμίσεις → Ιστορικό αλλαγών: κάθε αλλαγή ρύθμισης (πλατφόρμας ή οργανισμού) από το audit,
 * με «Επαναφορά» της προηγούμενης τιμής.
 */
final class SettingsHistoryController extends Controller
{
    private const TABLES = ['settings', 'tenant_settings'];
    /** Δεν επαναφέρονται από εδώ (απαιτούν ειδικό έλεγχο στη δική τους σελίδα) */
    private const LOCKED = ['uploads_storage_root', 'app_key'];
    private const SECRET = '/pass(word)?|secret|token|api_?key|totp|recovery|_hash$/i';

    public const LABELS = [
        'app_name' => 'Όνομα εφαρμογής', 'allow_registration' => 'Εγγραφή χρηστών', 'registration_approval' => 'Έγκριση εγγραφών',
        'default_role' => 'Προεπιλεγμένος ρόλος', 'session_idle_minutes' => 'Λήξη συνεδρίας (λεπτά)', 'password_min_length' => 'Ελάχιστο μήκος κωδικού',
        'login_max_attempts' => 'Μέγιστες προσπάθειες σύνδεσης', 'lockout_minutes' => 'Κλείδωμα (λεπτά)', 'audit_retention_days' => 'Διατήρηση audit (ημέρες)',
        'allow_tenant_signup' => 'Δημιουργία οργανισμών', 'webhooks_allow_private' => 'Webhooks σε ιδιωτικά δίκτυα',
        'brand_color' => 'Βασικό χρώμα', 'brand_theme' => 'Προεπιλεγμένο θέμα', 'brand_logo' => 'Λογότυπο', 'brand_favicon' => 'Favicon',
        'brand_login_title' => 'Τίτλος σελίδας σύνδεσης', 'brand_login_subtitle' => 'Υπότιτλος σελίδας σύνδεσης',
        'timezone' => 'Ζώνη ώρας', 'date_format' => 'Μορφή ημερομηνίας', 'time_format' => 'Μορφή ώρας', 'number_format' => 'Μορφή αριθμών',
        'security_policy' => 'Πολιτικές ασφαλείας', 'uploads_policy' => 'Κανόνες ανεβάσματος',
    ];

    public function index(): void
    {
        $platform = can('settings.view');
        $tid = (int) Tenant::id();
        $org = $tid && can('org.settings');
        $scope = (string) input('scope', '');
        $q = mb_strtolower(trim((string) input('q', '')));

        $where = [];
        $params = [];
        if ($platform && $scope !== 'org') {
            $where[] = "(a.entity_type = 'settings' OR a.meta LIKE ?)";
            $params[] = '%"table":"settings"%';
        }
        if ($org && $scope !== 'platform') {
            $where[] = "(a.tenant_id = ? AND (a.entity_type = 'tenant_settings' OR a.meta LIKE ?))";
            array_push($params, $tid, '%"table":"tenant_settings"%');
        }
        $entries = [];
        if ($where) {
            $rows = db()->all(
                'SELECT a.id, a.tenant_id, a.entity_type, a.description, a.meta, a.created_at, u.name AS user_name
                 FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                 WHERE ' . implode(' OR ', $where) . ' ORDER BY a.id DESC LIMIT 400',
                $params
            );
            foreach ($rows as $r) {
                foreach ($this->changes($r) as $c) {
                    if ($c['table'] === 'settings' && !$platform || $c['table'] === 'tenant_settings' && (!$org || (int) $r['tenant_id'] !== $tid)) {
                        continue;
                    }
                    if ($q !== '' && !str_contains(mb_strtolower($c['key'] . ' ' . $this->label($c['key'])), $q)) {
                        continue;
                    }
                    $entries[] = $c + [
                        'audit_id' => (int) $r['id'], 'at' => $r['created_at'], 'user' => $r['user_name'],
                        'label' => $this->label($c['key']),
                        'restorable' => $this->restorable($c) && ($c['table'] === 'settings' ? can('settings.edit') : $org),
                        'current' => $this->current($c['table'], $c['key'], $tid),
                    ];
                    if (count($entries) >= 200) {
                        break 2;
                    }
                }
            }
        }
        view('settings/history', [
            'title' => 'Ιστορικό ρυθμίσεων', 'entries' => $entries, 'scope' => $scope, 'q' => $q,
            'platform' => $platform, 'org' => $org, 'tenantName' => $tid ? (string) (Tenant::current()['name'] ?? '') : '',
        ]);
    }

    /** POST /settings/history/{id}/restore */
    public function restore(string $id): void
    {
        $key = (string) input('key', '');
        $table = (string) input('table', '');
        $row = db()->first('SELECT id, tenant_id, entity_type, meta FROM audit_logs WHERE id = ?', [(int) $id]);
        $change = null;
        foreach ($row ? $this->changes($row) : [] as $c) {
            if ($c['key'] === $key && $c['table'] === $table) {
                $change = $c;
            }
        }
        if (!$change || !$this->restorable($change)) {
            Session::toast('error', 'Αυτή η αλλαγή δεν μπορεί να επαναφερθεί από εδώ.');
            redirect('/settings/history');
        }
        $tid = (int) Tenant::id();
        if ($table === 'settings' ? !can('settings.edit') : (!$tid || !can('org.settings') || (int) $row['tenant_id'] !== $tid)) {
            abort(403);
        }

        [$base, $sub] = array_pad(explode('.', $key, 2), 2, null);
        $from = $change['from'];
        if ($sub === null) {
            $value = $from === null ? null : (is_bool($from) ? ($from ? '1' : '0') : (string) $from);
        } else {
            // Τιμή μέσα σε ρύθμιση JSON (π.χ. security_policy.pw_expiry)
            $cur = $table === 'settings' ? Settings::get($base) : Tenant::setting($base, null, $tid);
            $data = is_string($cur) && $cur !== '' ? (json_decode($cur, true) ?: []) : [];
            if ($from === null) {
                unset($data[$sub]);
            } else {
                $decoded = is_string($from) && $from !== '' && ($from[0] === '{' || $from[0] === '[') ? json_decode($from, true) : null;
                $data[$sub] = $decoded ?? $from;
            }
            $value = (string) json_encode($data, JSON_UNESCAPED_UNICODE);
            $key = $base;
        }
        if ($table === 'settings') {
            Settings::set($key, $value);
        } else {
            Tenant::setSetting($key, $value, $tid);
        }
        SecurityPolicy::flush();
        Locale::flush();
        try {
            \App\Files\UploadPolicy::flush();
        } catch (Throwable) {
        }
        Session::toast('success', 'Επαναφέρθηκε η τιμή «' . $this->label($change['key']) . '».');
        redirect('/settings/history' . (input('q') ? '?q=' . rawurlencode((string) input('q')) : ''));
    }

    /** Οι αλλαγές ρυθμίσεων μιας εγγραφής audit: [table, key, from, to] */
    private function changes(array $r): array
    {
        $meta = json_decode((string) $r['meta'], true) ?: [];
        $groups = [];
        if (in_array($r['entity_type'], self::TABLES, true) && !empty($meta['changes'])) {
            $groups[] = [$r['entity_type'], $meta['changes']];
        }
        foreach ((array) ($meta['related'] ?? []) as $rel) {
            if (in_array($rel['table'] ?? '', self::TABLES, true) && !empty($rel['changes'])) {
                $groups[] = [$rel['table'], $rel['changes']];
            }
        }
        $out = [];
        foreach ($groups as [$table, $changes]) {
            foreach ((array) $changes as $k => $v) {
                if (is_array($v) && array_key_exists('to', $v)) {
                    $out[] = ['table' => $table, 'key' => (string) $k, 'from' => $v['from'] ?? null, 'to' => $v['to']];
                }
            }
        }
        return $out;
    }

    private function restorable(array $c): bool
    {
        $base = explode('.', $c['key'], 2)[0];
        $from = $c['from'];
        return !in_array($base, self::LOCKED, true)
            && !preg_match(self::SECRET, $c['key'])
            && !(is_string($from) && ($from === '••••' || str_ends_with($from, '…')));
    }

    private function current(string $table, string $key, int $tid): mixed
    {
        [$base, $sub] = array_pad(explode('.', $key, 2), 2, null);
        try {
            $v = $table === 'settings' ? Settings::get($base) : ($tid ? Tenant::setting($base, null, $tid) : null);
        } catch (Throwable) {
            return null;
        }
        if ($sub === null) {
            return $v;
        }
        $data = is_string($v) && $v !== '' ? (json_decode($v, true) ?: []) : [];
        $x = $data[$sub] ?? null;
        return is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE) : $x;
    }

    private function label(string $key): string
    {
        [$base, $sub] = array_pad(explode('.', $key, 2), 2, null);
        $l = self::LABELS[$base] ?? $base;
        return $sub !== null ? $l . ' › ' . $sub : $l;
    }
}

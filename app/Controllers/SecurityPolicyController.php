<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\SecurityPolicy;
use App\Core\Session;
use App\Core\Settings;

/**
 * Ρυθμίσεις → Πολιτικές ασφαλείας: κωδικοί, 2FA ανά ρόλο, πρόσβαση ανά ρόλο (IP / ωράριο),
 * συντήρηση και μπάρα ανακοίνωσης. Προβολή: settings.view, αλλαγές: settings.edit.
 */
final class SecurityPolicyController extends Controller
{
    public function index(): void
    {
        $policy = SecurityPolicy::get();
        $roles = db()->all('SELECT id, name, label, color, scope FROM roles ORDER BY level DESC');
        // Χρήστες χωρίς 2FA ανά ρόλο (για τους ρόλους με υποχρεωτικό 2FA)
        $missing = [];
        foreach ($roles as $r) {
            $missing[$r['name']] = (int) db()->value(
                "SELECT COUNT(DISTINCT u.id) FROM users u
                 LEFT JOIN user_roles ur ON ur.user_id = u.id AND ur.role_id = ?
                 LEFT JOIN tenant_users tu ON tu.user_id = u.id AND tu.role_id = ?
                 WHERE u.deleted_at IS NULL AND u.status = 'active' AND u.totp_enabled = 0
                   AND (ur.user_id IS NOT NULL OR tu.user_id IS NOT NULL)",
                [$r['id'], $r['id']]
            );
        }
        view('settings/security-policy', [
            'title'     => 'Πολιτικές ασφαλείας',
            'policy'    => $policy,
            'roles'     => $roles,
            'missing'   => $missing,
            'minLength' => (int) setting('password_min_length', 8),
            'myIp'      => request_ip(),
            'readonly'  => !can('settings.edit'),
        ]);
    }

    /** POST /settings/security-policy/{section} */
    public function save(string $section): void
    {
        $p = SecurityPolicy::get();
        $errors = [];
        $back = '/settings/security-policy#' . $section;

        switch ($section) {
            case 'passwords':
                $min = (int) input('password_min_length', 8);
                if ($min < 6 || $min > 64) {
                    $errors['password_min_length'] = 'Από 6 έως 64 χαρακτήρες.';
                } else {
                    Settings::set('password_min_length', (string) $min);
                }
                foreach (['pw_upper', 'pw_lower', 'pw_symbol', 'pw_common'] as $k) {
                    $p[$k] = !empty($_POST[$k]);
                }
                $p['pw_expiry'] = max(0, min(730, (int) input('pw_expiry', 0)));
                $p['pw_history'] = max(0, min(24, (int) input('pw_history', 0)));
                break;

            case 'tfa':
                $valid = array_column(db()->all('SELECT name FROM roles'), 'name');
                $roles = array_values(array_intersect((array) ($_POST['tfa_roles'] ?? []), $valid));
                if ($roles && !$p['tfa_roles']) {
                    $p['tfa_since'] = now();   // η περίοδος χάριτος ξεκινά τώρα
                } elseif (!$roles) {
                    $p['tfa_since'] = '';
                } elseif (array_diff($roles, $p['tfa_roles'])) {
                    $p['tfa_since'] = $p['tfa_since'] ?: now();
                }
                $p['tfa_roles'] = $roles;
                $p['tfa_grace'] = max(0, min(90, (int) input('tfa_grace', 7)));
                break;

            case 'access':
                $valid = array_column(db()->all('SELECT name FROM roles'), 'name');
                $access = [];
                foreach ((array) ($_POST['access'] ?? []) as $role => $r) {
                    if (!in_array($role, $valid, true) || $role === 'super_admin' || empty($r['on'])) {
                        continue;
                    }
                    $ips = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) ($r['ips'] ?? '')) ?: [])));
                    foreach ($ips as $ip) {
                        if (!SecurityPolicy::validCidr($ip)) {
                            $errors['access'] = "Μη έγκυρη διεύθυνση «{$ip}» στον ρόλο {$role}. Γράψτε IP (π.χ. 85.72.10.4) ή δίκτυο (π.χ. 85.72.10.0/24).";
                        }
                    }
                    $days = array_values(array_intersect(array_map('intval', (array) ($r['days'] ?? [])), array_keys(SecurityPolicy::DAYS)));
                    $from = preg_match('/^\d{2}:\d{2}$/', (string) ($r['from'] ?? '')) ? (string) $r['from'] : '00:00';
                    $to = preg_match('/^\d{2}:\d{2}$/', (string) ($r['to'] ?? '')) ? (string) $r['to'] : '23:59';
                    if (!empty($r['hours_on']) && !$days) {
                        $errors['access'] = "Επιλέξτε τουλάχιστον μία ημέρα για τον ρόλο {$role}.";
                    }
                    $rule = ['ips' => array_slice($ips, 0, 50)];
                    if (!empty($r['hours_on'])) {
                        $rule += ['days' => $days, 'from' => $from, 'to' => $to];
                    }
                    if ($rule['ips'] || !empty($rule['days'])) {
                        $access[$role] = $rule;
                    }
                }
                if (!$errors) {
                    // Προστασία: ο χρήστης που αποθηκεύει δεν πρέπει να κλειδώσει τον εαυτό του έξω
                    $lockedOut = SecurityPolicy::accessDenied((int) Auth::id(), null, null, $access);
                    if ($lockedOut) {
                        $errors['access'] = 'Οι κανόνες δεν αποθηκεύτηκαν: με αυτούς θα αποκλειόσασταν εσείς (' . $lockedOut . ')';
                    }
                }
                $p['access'] = $access;
                break;

            case 'maintenance':
                $ips = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) input('maintenance_ips', '')) ?: [])));
                foreach ($ips as $ip) {
                    if (!SecurityPolicy::validCidr($ip)) {
                        $errors['maintenance_ips'] = "Μη έγκυρη διεύθυνση «{$ip}».";
                    }
                }
                $p['maintenance'] = [
                    'on'      => !empty($_POST['maintenance_on']),
                    'message' => mb_substr(trim((string) input('maintenance_message', '')), 0, 300),
                    'until'   => $this->dateTime((string) input('maintenance_until', '')),
                    'ips'     => array_slice($ips, 0, 50),
                ];
                $link = trim((string) input('banner_link', ''));
                if ($link !== '' && !preg_match('#^(https?://[^\s<>"]+|/[^\s<>"]*)$#i', $link)) {
                    $errors['banner_link'] = 'Ο σύνδεσμος πρέπει να ξεκινά με https:// ή /.';
                    $link = '';
                }
                $text = mb_substr(trim((string) input('banner_text', '')), 0, 240);
                $level = (string) input('banner_level', 'info');
                $level = isset(SecurityPolicy::LEVELS[$level]) ? $level : 'info';
                $p['banner'] = [
                    'on'    => !empty($_POST['banner_on']) && $text !== '',
                    'text'  => $text,
                    'level' => $level,
                    'link'  => $link,
                    'until' => $this->dateTime((string) input('banner_until', '')),
                    // νέο αναγνωριστικό όταν αλλάζει το κείμενο: εμφανίζεται ξανά σε όσους την είχαν κλείσει
                    'id'    => substr(sha1($text . '|' . $level . '|' . $link), 0, 10),
                ];
                break;

            default:
                abort(404);
        }

        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', $_POST);
            Session::toast('error', (string) reset($errors));
            redirect($back);
        }
        SecurityPolicy::save($p);
        Session::toast('success', 'Η πολιτική αποθηκεύτηκε.');
        redirect($back);
    }

    private function dateTime(string $v): string
    {
        $t = $v !== '' ? strtotime($v) : false;
        return $t ? date('Y-m-d H:i:s', $t) : '';
    }
}

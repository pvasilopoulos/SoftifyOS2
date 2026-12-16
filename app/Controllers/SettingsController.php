<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Settings;

final class SettingsController extends Controller
{
    private const RULES = [
        'app_name'              => 'required|max:60',
        'allow_registration'    => 'required|in:0,1',
        'registration_approval' => 'required|in:0,1',
        'default_role'          => 'required|slug',
        'session_idle_minutes'  => 'required|between:0,1440',
        'password_min_length'   => 'required|between:6,64',
        'login_max_attempts'    => 'required|between:1,50',
        'lockout_minutes'       => 'required|between:1,1440',
        'audit_retention_days'  => 'required|between:7,3650',
        'allow_tenant_signup'   => 'required|in:0,1',
        'webhooks_allow_private' => 'required|in:0,1',
    ];

    /** Προεπιλογές εφαρμογής (για σήμανση «αλλαγμένο» και επαναφορά) */
    public const DEFAULTS = [
        'app_name' => 'SoftifyOS', 'allow_registration' => '0', 'registration_approval' => '1', 'default_role' => 'user',
        'session_idle_minutes' => '60', 'password_min_length' => '8', 'login_max_attempts' => '5', 'lockout_minutes' => '15',
        'audit_retention_days' => '365', 'allow_tenant_signup' => '0', 'webhooks_allow_private' => '0',
    ];

    /**
     * Κέντρο ρυθμίσεων: ένας κατάλογος με όλες τις ρυθμίσεις της εφαρμογής (όσες επιτρέπονται στον χρήστη)
     * και, για όσους έχουν settings.view, οι ρυθμίσεις συστήματος.
     */
    public function index(): void
    {
        $system = can('settings.view');
        if (!$system) {
            view('settings/index', ['title' => 'Ρυθμίσεις', 'system' => false, 'settings' => [], 'readonly' => true, 'health' => [], 'last' => null, 'roles' => [], 'stats' => [], 'env' => []]);
            return;
        }
        $settings = Settings::all() + self::DEFAULTS;
        view('settings/index', [
            'title'    => 'Ρυθμίσεις',
            'system'   => true,
            'settings' => $settings,
            'defaults' => self::DEFAULTS,
            'health'   => $this->health($settings),
            'last'     => db()->first(
                "SELECT a.created_at, a.meta, u.name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                 WHERE a.action = 'settings.updated' ORDER BY a.id DESC LIMIT 1"
            ),
            'roles'    => db()->all('SELECT name, label FROM roles ORDER BY level'),
            'readonly' => !can('settings.edit'),
            'stats'    => db()->first(
                'SELECT (SELECT COUNT(*) FROM audit_logs) AS audit, (SELECT COUNT(*) FROM login_attempts) AS attempts,
                        (SELECT COUNT(*) FROM user_sessions WHERE revoked_at IS NOT NULL) AS dead_sessions'
            ),
            'env' => [
                'PHP'        => PHP_VERSION,
                'MySQL'      => (string) db()->value('SELECT VERSION()'),
                'Ζώνη ώρας'  => date_default_timezone_get(),
                'HTTPS'      => is_https() ? 'Ναι' : 'Όχι',
            ],
        ]);
    }

    /** Έλεγχος ασφαλείας: [κατάσταση ok|warn|bad, τίτλος, εξήγηση, ενότητα] */
    private function health(array $s): array
    {
        $min = (int) $s['password_min_length'];
        $idle = (int) $s['session_idle_minutes'];
        return [
            [is_https() ? 'ok' : 'warn', 'HTTPS', is_https() ? 'Η σύνδεση είναι κρυπτογραφημένη.' : 'Η εφαρμογή δεν τρέχει με HTTPS — απαραίτητο στην παραγωγή.', 'system'],
            [$min >= 10 ? 'ok' : ($min >= 8 ? 'warn' : 'bad'), 'Μήκος κωδικού', $min >= 10 ? "Τουλάχιστον {$min} χαρακτήρες." : "{$min} χαρακτήρες — προτείνονται 10 ή περισσότεροι.", 'security'],
            [$idle > 0 && $idle <= 120 ? 'ok' : 'warn', 'Λήξη αδράνειας', $idle === 0 ? 'Οι συνεδρίες δεν λήγουν ποτέ λόγω αδράνειας.' : "Μετά από {$idle} λεπτά αδράνειας.", 'security'],
            [(int) $s['login_max_attempts'] <= 10 ? 'ok' : 'warn', 'Προστασία brute force', 'Κλείδωμα μετά από ' . (int) $s['login_max_attempts'] . ' αποτυχίες για ' . (int) $s['lockout_minutes'] . ' λεπτά.', 'security'],
            [$s['allow_registration'] === '1' && $s['registration_approval'] !== '1' ? 'warn' : 'ok', 'Εγγραφές',
                $s['allow_registration'] !== '1' ? 'Μόνο οι διαχειριστές δημιουργούν λογαριασμούς.' : ($s['registration_approval'] === '1' ? 'Δημόσια εγγραφή με έγκριση.' : 'Δημόσια εγγραφή χωρίς έγκριση — οποιοσδήποτε αποκτά πρόσβαση.'), 'registration'],
            [$s['webhooks_allow_private'] === '1' ? 'bad' : 'ok', 'Webhooks', $s['webhooks_allow_private'] === '1' ? 'Επιτρέπονται ιδιωτικές διευθύνσεις (κίνδυνος SSRF).' : 'Μόνο δημόσιες διευθύνσεις.', 'integrations'],
        ];
    }

    /** Λήψη των ρυθμίσεων συστήματος ως JSON (αντίγραφο / σύγκριση περιβαλλόντων) */
    public function export(): void
    {
        $data = array_intersect_key(Settings::all() + self::DEFAULTS, self::DEFAULTS);
        Audit::log('settings.exported', 'Εξαγωγή ρυθμίσεων', 'settings');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="softify-settings-' . date('Ymd') . '.json"');
        echo json_encode(['exported_at' => date('c'), 'settings' => $data], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function update(): void
    {
        $post = $_POST;
        foreach (['allow_registration', 'registration_approval', 'allow_tenant_signup', 'webhooks_allow_private'] as $flag) {
            $post[$flag] = !empty($post[$flag]) ? '1' : '0';
        }
        $data = $this->validate(self::RULES, $post);
        if (!db()->value('SELECT COUNT(*) FROM roles WHERE name = ?', [$data['default_role']])) {
            Session::flash('_errors', ['default_role' => 'Ο ρόλος δεν υπάρχει.']);
            back();
        }
        $before = Settings::all();
        foreach ($data as $key => $value) {
            Settings::set($key, (string) $value);
        }
        $changes = Audit::diff($before, $data, array_keys($data));
        if ($changes) {
            Audit::log('settings.updated', 'Αλλαγή ρυθμίσεων', 'settings', null, $changes);
        }
        Session::toast('success', $changes ? 'Οι ρυθμίσεις αποθηκεύτηκαν (' . count($changes) . ' αλλαγ' . (count($changes) === 1 ? 'ή' : 'ές') . ').' : 'Δεν υπήρχαν αλλαγές.');
        redirect('/settings' . (preg_match('/^[a-z-]{2,30}$/', (string) ($_POST['_section'] ?? '')) ? '#' . $_POST['_section'] : ''));
    }

    /** Καθαρισμός παλιών δεδομένων (audit, login attempts, ανενεργές συνεδρίες) */
    public function purge(): void
    {
        $days = max(7, (int) setting('audit_retention_days', 365));
        $cut = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $audit = db()->delete('audit_logs', 'created_at < ?', [$cut]);
        $attempts = db()->delete('login_attempts', 'created_at < ?', [date('Y-m-d H:i:s', strtotime('-30 days'))]);
        $sessions = db()->delete('user_sessions', 'revoked_at IS NOT NULL OR last_activity < ?', [date('Y-m-d H:i:s', strtotime('-30 days'))]);
        db()->delete('remember_tokens', 'expires_at < ?', [now()]);
        Audit::log('settings.purged', 'Καθαρισμός παλιών δεδομένων', 'settings', null, compact('audit', 'attempts', 'sessions'));
        Session::toast('success', "Διαγράφηκαν: {$audit} καταγραφές, {$attempts} προσπάθειες σύνδεσης, {$sessions} συνεδρίες.");
        redirect('/settings');
    }
}

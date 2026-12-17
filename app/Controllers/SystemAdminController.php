<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Crypto;
use App\Core\Modules;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Tenant;
use App\Core\Validator;
use App\Mail\Mailer;
use Throwable;

/**
 * Ρυθμίσεις φάση 3: αποστολή email, ενότητες οργανισμού, εισαγωγή ρυθμίσεων, κατάσταση συστήματος.
 */
final class SystemAdminController extends Controller
{
    // ------------------------------------------------------------------ Email

    /** GET /settings/mail */
    public function mail(): void
    {
        view('settings/mail', [
            'title'    => 'Αποστολή email',
            'c'        => Mailer::config(),
            'hasPass'  => Settings::get('smtp_password', '') !== '',
            'accounts' => db()->all(
                "SELECT u.id, u.name, o.email FROM oauth_accounts o JOIN users u ON u.id = o.user_id
                 WHERE o.provider = 'microsoft' AND o.refresh_token IS NOT NULL AND u.deleted_at IS NULL ORDER BY u.name"
            ),
            'log'      => db()->all('SELECT * FROM mail_log ORDER BY id DESC LIMIT 15'),
            'readonly' => !can('settings.edit'),
        ]);
    }

    /** POST /settings/mail */
    public function saveMail(): void
    {
        $data = $this->validate([
            'mail_driver'       => 'required|in:' . implode(',', array_keys(Mailer::DRIVERS)),
            'mail_from_address' => 'nullable|email|max:190',
            'mail_from_name'    => 'nullable|max:80',
            'smtp_host'         => 'nullable|max:190',
            'smtp_port'         => 'nullable|between:1,65535',
            'smtp_encryption'   => 'required|in:' . implode(',', array_keys(Mailer::ENCRYPTIONS)),
            'smtp_username'     => 'nullable|max:190',
            'mail_ms_user'      => 'nullable|integer',
            'app_url'           => 'nullable|url|max:190',
        ]);
        $errors = [];
        if ($data['mail_driver'] !== 'off' && $data['mail_driver'] !== 'microsoft' && empty($data['mail_from_address'])) {
            $errors['mail_from_address'] = 'Συμπληρώστε τη διεύθυνση αποστολέα.';
        }
        if ($data['mail_driver'] === 'smtp' && (empty($data['smtp_host']) || preg_match('/[^a-z0-9.\-]/i', (string) $data['smtp_host']))) {
            $errors['smtp_host'] = 'Συμπληρώστε έγκυρο διακομιστή (π.χ. mail.softify.gr).';
        }
        if ($data['mail_driver'] === 'microsoft' && !db()->value(
            "SELECT COUNT(*) FROM oauth_accounts WHERE provider = 'microsoft' AND user_id = ? AND refresh_token IS NOT NULL",
            [(int) ($data['mail_ms_user'] ?? 0)]
        )) {
            $errors['mail_ms_user'] = 'Επιλέξτε συνδεδεμένο λογαριασμό Microsoft.';
        }
        if (!empty($data['app_url']) && !preg_match('#^https?://#i', (string) $data['app_url'])) {
            $errors['app_url'] = 'Η διεύθυνση ξεκινά με https://';
        }
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', $_POST);
            redirect('/settings/mail');
        }
        foreach ($data as $k => $v) {
            Settings::set($k, trim((string) $v));
        }
        $pass = (string) ($_POST['smtp_password'] ?? '');
        if (!empty($_POST['smtp_password_clear'])) {
            Settings::set('smtp_password', '');
        } elseif ($pass !== '') {
            Settings::set('smtp_password', (string) Crypto::encrypt($pass));
        }
        Session::toast('success', 'Οι ρυθμίσεις email αποθηκεύτηκαν.');
        redirect('/settings/mail');
    }

    /** POST /settings/mail/test */
    public function testMail(): void
    {
        $to = trim((string) input('to', ''));
        if ($to === '') {
            $to = (string) (Auth::user()['email'] ?? '');
        }
        $html = Mailer::template('Δοκιμαστικό email', [
            'Αν διαβάζετε αυτό το μήνυμα, η αποστολή email του ' . e((string) setting('app_name', 'SoftifyOS')) . ' λειτουργεί.',
            'Τρόπος αποστολής: <strong>' . e(Mailer::DRIVERS[Mailer::config()['mail_driver']][0]) . '</strong> · ' . e(date('d/m/Y H:i')),
        ]);
        $err = Mailer::send($to, 'Δοκιμαστικό email', $html, null, 'test');
        Audit::log('settings.mail_test', 'Δοκιμαστικό email προς ' . $to . ($err ? ' (αποτυχία)' : ''), 'settings', null, ['error' => $err]);
        $err ? Session::toast('error', 'Αποτυχία: ' . $err) : Session::toast('success', "Το δοκιμαστικό email στάλθηκε στο {$to}.");
        redirect('/settings/mail');
    }

    // ------------------------------------------------------------------ Ενότητες

    /** GET /settings/modules */
    public function modules(): void
    {
        view('settings/modules', [
            'title'    => 'Ενότητες εφαρμογής',
            'disabled' => Modules::disabled(),
            'org'      => Tenant::current(),
        ]);
    }

    /** POST /settings/modules */
    public function saveModules(): void
    {
        $on = array_map('strval', (array) ($_POST['on'] ?? []));
        $disabled = array_values(array_diff(array_keys(Modules::ALL), $on));
        Modules::save((int) Tenant::id(), $disabled);
        Session::toast('success', $disabled
            ? 'Απενεργοποιήθηκαν: ' . implode(', ', array_map(static fn ($m) => Modules::ALL[$m][0], $disabled)) . '.'
            : 'Όλες οι ενότητες είναι ενεργές.');
        redirect('/settings/modules');
    }

    // ------------------------------------------------------------------ Εισαγωγή ρυθμίσεων

    /** GET /settings/import — φόρτωση αρχείου ή προεπισκόπηση αλλαγών */
    public function import(): void
    {
        $pending = Session::get('settings_import');
        $diff = [];
        if (is_array($pending)) {
            $current = Settings::all() + SettingsController::DEFAULTS;
            foreach ($pending['data'] as $k => $v) {
                $from = (string) ($current[$k] ?? '');
                if ($from !== (string) $v) {
                    $diff[$k] = ['from' => $from, 'to' => (string) $v];
                }
            }
        }
        view('settings/import', [
            'title'   => 'Εισαγωγή ρυθμίσεων',
            'pending' => is_array($pending) ? $pending : null,
            'diff'    => $diff,
        ]);
    }

    /** POST /settings/import — ανάγνωση και έλεγχος του αρχείου, χωρίς αλλαγές ακόμη */
    public function upload(): void
    {
        $f = $_FILES['file'] ?? null;
        $fail = static function (string $msg): never {
            Session::toast('error', $msg);
            redirect('/settings/import');
        };
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $fail('Επιλέξτε αρχείο ρυθμίσεων (.json).');
        }
        if ($f['size'] > 200 * 1024) {
            $fail('Το αρχείο είναι πολύ μεγάλο για αρχείο ρυθμίσεων.');
        }
        $json = json_decode((string) file_get_contents($f['tmp_name']), true);
        $settings = is_array($json) ? ($json['settings'] ?? null) : null;
        if (!is_array($settings)) {
            $fail('Το αρχείο δεν είναι εξαγωγή ρυθμίσεων του SoftifyOS.');
        }
        $known = array_intersect_key($settings, SettingsController::DEFAULTS);
        $data = [];
        foreach ($known as $k => $v) {
            if (!is_scalar($v)) {
                $fail("Μη έγκυρη τιμή για «{$k}».");
            }
            $data[$k] = (string) $v;
        }
        $v = new Validator(array_merge(Settings::all() + SettingsController::DEFAULTS, $data), SettingsController::RULES);
        if ($v->fails()) {
            $first = $v->errors();
            $fail('Μη έγκυρη τιμή στο αρχείο: ' . array_key_first($first) . ' — ' . reset($first));
        }
        if (isset($data['default_role']) && !db()->value('SELECT COUNT(*) FROM roles WHERE name = ?', [$data['default_role']])) {
            $fail("Ο ρόλος «{$data['default_role']}» του αρχείου δεν υπάρχει εδώ.");
        }
        Session::set('settings_import', [
            'data'     => $data,
            'file'     => mb_substr((string) $f['name'], 0, 120),
            'exported' => is_string($json['exported_at'] ?? null) ? mb_substr($json['exported_at'], 0, 40) : '',
            'ignored'  => array_slice(array_keys(array_diff_key($settings, SettingsController::DEFAULTS)), 0, 30),
        ]);
        redirect('/settings/import');
    }

    /** POST /settings/import/apply */
    public function applyImport(): void
    {
        $pending = Session::get('settings_import');
        Session::set('settings_import', null);
        if (!is_array($pending) || isset($_POST['cancel'])) {
            redirect('/settings/import');
        }
        $pick = array_flip(array_map('strval', (array) ($_POST['keys'] ?? [])));
        $data = array_intersect_key($pending['data'], $pick);
        if (!$data) {
            Session::toast('info', 'Δεν επιλέχθηκε καμία αλλαγή.');
            redirect('/settings/import');
        }
        $before = Settings::all();
        foreach ($data as $k => $v) {
            Settings::set($k, $v);
        }
        Audit::log('settings.imported', 'Εισαγωγή ρυθμίσεων από αρχείο (' . count($data) . ')', 'settings', null, [
            'file' => $pending['file'], 'changes' => \App\Core\Audit::diff($before, $data, array_keys($data)),
        ]);
        Session::toast('success', 'Εφαρμόστηκαν ' . count($data) . ' ρυθμίσεις από το αρχείο.');
        redirect('/settings');
    }

    // ------------------------------------------------------------------ Κατάσταση συστήματος

    /** GET /settings/status */
    public function status(): void
    {
        $cronAt = (int) Settings::get('notifications_cron_at', 0);
        $db = db()->first(
            'SELECT SUM(data_length + index_length) AS size, COUNT(*) AS tables FROM information_schema.tables WHERE table_schema = DATABASE()'
        );
        $biggest = db()->all(
            'SELECT table_name AS name, table_rows AS `rows`, data_length + index_length AS size FROM information_schema.tables
             WHERE table_schema = DATABASE() ORDER BY size DESC LIMIT 6'
        );
        // Αρχεία εγγραφών και chat: στον φάκελο αποθήκευσης (ρύθμιση «Αρχεία & ανεβάσματα»), αλλιώς storage/
        $root = \App\Files\UploadPolicy::writeRoot();
        $custom = $root !== \App\Files\UploadPolicy::defaultRoot();
        $dirs = [['label' => 'Αρχεία εγγραφών & chat', 'path' => $custom ? $root . '/files' : 'storage/files'] + $this->dirSize($root . '/files')];
        foreach (['branding' => 'Λογότυπα & favicon', 'logs' => 'Αρχεία καταγραφής'] as $d => $label) {
            $dirs[] = ['label' => $label, 'path' => 'storage/' . $d] + $this->dirSize(BASE_PATH . '/storage/' . $d);
        }
        $disk = @disk_free_space($root);

        view('settings/status', [
            'title'   => 'Κατάσταση συστήματος',
            'cron'    => ['at' => $cronAt, 'late' => !$cronAt || $cronAt < time() - 15 * 60],
            'db'      => $db + ['version' => (string) db()->value('SELECT VERSION()')],
            'biggest' => $biggest,
            'dirs'    => $dirs,
            'disk'    => $disk === false ? null : (int) $disk,
            'php'     => [
                'version'  => PHP_VERSION,
                'sapi'     => PHP_SAPI,
                'memory'   => ini_get('memory_limit'),
                'upload'   => ini_get('upload_max_filesize'),
                'post'     => ini_get('post_max_size'),
                'ext'      => array_map(static fn ($e) => [$e, extension_loaded($e)], ['pdo_mysql', 'sodium', 'gd', 'fileinfo', 'mbstring', 'curl', 'openssl', 'zip', 'intl']),
            ],
            'mail'    => [
                'driver' => Mailer::DRIVERS[Mailer::config()['mail_driver']][0],
                'failed' => (int) db()->value('SELECT COUNT(*) FROM mail_log WHERE status = ? AND created_at > ?', ['failed', date('Y-m-d H:i:s', time() - 7 * 86400)]),
                'sent'   => (int) db()->value('SELECT COUNT(*) FROM mail_log WHERE status = ? AND created_at > ?', ['sent', date('Y-m-d H:i:s', time() - 7 * 86400)]),
            ],
            'errors'  => $this->recentErrors(BASE_PATH . '/storage/logs/app.log', 12),
        ]);
    }

    /** Μέγεθος και πλήθος αρχείων φακέλου (με όριο για να μην αργεί) */
    private function dirSize(string $dir): array
    {
        $size = $count = 0;
        if (!is_dir($dir)) {
            return ['size' => 0, 'count' => 0, 'missing' => true];
        }
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                    if (++$count >= 50000) {
                        break;
                    }
                }
            }
        } catch (Throwable) {
        }
        return ['size' => $size, 'count' => $count, 'missing' => false];
    }

    /** Τελευταία σφάλματα από το app.log: μόνο η πρώτη γραμμή κάθε εγγραφής (χωρίς stack trace) */
    private function recentErrors(string $file, int $max): array
    {
        if (!is_file($file)) {
            return [];
        }
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return [];
        }
        $len = 256 * 1024;
        $size = (int) filesize($file);
        fseek($fh, max(0, $size - $len));
        $tail = (string) fread($fh, $len);
        fclose($fh);
        preg_match_all('/^\[(\d{4}-\d\d-\d\dT[\d:]+[+\-\d:]*)\]\s+(.+)$/m', $tail, $m, PREG_SET_ORDER);
        $out = [];
        foreach (array_reverse($m) as $row) {
            $msg = preg_replace('#[A-Z]:\\\\[^\s:]+\\\\|/[^\s:]+/#', '', $row[2]);
            $out[] = ['at' => strtotime($row[1]) ?: 0, 'msg' => mb_strimwidth((string) $msg, 0, 260, '…')];
            if (count($out) >= $max) {
                break;
            }
        }
        return $out;
    }
}

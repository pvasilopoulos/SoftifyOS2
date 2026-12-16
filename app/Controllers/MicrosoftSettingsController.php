<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Crypto;
use App\Core\Session;
use App\Core\Settings;
use App\Integrations\Microsoft;

/** Ρυθμίσεις της εφαρμογής Microsoft Entra: σύνδεση με Microsoft και connector Microsoft 365 */
final class MicrosoftSettingsController extends Controller
{
    private const FLAGS = ['ms_login_enabled', 'ms_connector_enabled', 'ms_auto_link', 'ms_auto_create'];

    public function index(): void
    {
        $s = [];
        foreach (Microsoft::DEFAULTS as $k => $default) {
            $s[$k] = $k === 'ms_client_secret' ? '' : Microsoft::setting($k);
        }
        view('settings/microsoft', [
            'title'       => 'Microsoft 365',
            's'           => $s,
            'hasSecret'   => Microsoft::clientSecret() !== '',
            'configured'  => Microsoft::configured(),
            'redirect'    => Microsoft::redirectUri(),
            'single'      => Microsoft::singleTenant(),
            'roles'       => db()->all("SELECT name, label FROM roles WHERE scope IS NULL OR scope <> 'tenant' ORDER BY level"),
            'linked'      => (int) db()->value('SELECT COUNT(*) FROM oauth_accounts WHERE provider = ?', [Microsoft::PROVIDER]),
            'connected'   => (int) db()->value('SELECT COUNT(*) FROM oauth_accounts WHERE provider = ? AND refresh_token IS NOT NULL', [Microsoft::PROVIDER]),
            'readonly'    => !can('settings.edit'),
        ]);
    }

    public function save(): void
    {
        $post = $_POST;
        unset($post['ms_client_secret'], $post['_token']); // το secret δεν επιστρέφει ποτέ στη φόρμα
        foreach (self::FLAGS as $f) {
            $post[$f] = !empty($post[$f]) ? '1' : '0';
        }
        $data = $this->validate([
            'ms_client_id'       => 'max:100',
            'ms_tenant'          => 'required|max:100',
            'ms_redirect_uri'    => 'max:255',
            'ms_allowed_domains' => 'max:500',
            'ms_default_role'    => 'required|slug',
        ], $post);

        $errors = [];
        $clientId = trim((string) $data['ms_client_id']);
        if ($clientId !== '' && !preg_match('/^[0-9a-f]{8}-([0-9a-f]{4}-){3}[0-9a-f]{12}$/i', $clientId)) {
            $errors['ms_client_id'] = 'Το Application (client) ID είναι GUID, π.χ. 00000000-0000-0000-0000-000000000000.';
        }
        if (!preg_match('/^[A-Za-z0-9.\-]{3,100}$/', trim((string) $data['ms_tenant']))) {
            $errors['ms_tenant'] = 'Δώστε organizations, common ή το Directory (tenant) ID / domain σας.';
        }
        $redirect = trim((string) $data['ms_redirect_uri']);
        if ($redirect !== '' && !preg_match('#^https?://[^\s]+/auth/microsoft/callback$#', $redirect)) {
            $errors['ms_redirect_uri'] = 'Πρέπει να τελειώνει σε /auth/microsoft/callback.';
        }
        if (!db()->value('SELECT COUNT(*) FROM roles WHERE name = ?', [$data['ms_default_role']])) {
            $errors['ms_default_role'] = 'Ο ρόλος δεν υπάρχει.';
        }
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', $post);
            redirect('/settings/microsoft');
        }

        $values = [
            'ms_client_id'       => $clientId,
            'ms_tenant'          => trim((string) $data['ms_tenant']),
            'ms_redirect_uri'    => $redirect,
            'ms_allowed_domains' => implode(', ', array_unique(array_filter(array_map(
                static fn ($d) => strtolower(trim($d, " \t@")), preg_split('/[\s,;]+/', (string) $data['ms_allowed_domains']) ?: []
            )))),
            'ms_default_role'    => (string) $data['ms_default_role'],
        ];
        foreach (self::FLAGS as $f) {
            $values[$f] = $post[$f];
        }

        $before = [];
        foreach ($values as $k => $_) {
            $before[$k] = Microsoft::setting($k);
        }
        foreach ($values as $k => $v) {
            Settings::set($k, $v);
        }
        $changes = Audit::diff($before, $values, array_keys($values));

        // Client secret: αλλάζει μόνο όταν δοθεί νέο, κρυπτογραφείται, δεν εμφανίζεται ποτέ ξανά
        $secret = trim((string) ($_POST['ms_client_secret'] ?? ''));
        if (!empty($_POST['ms_client_secret_clear'])) {
            Settings::set('ms_client_secret', '');
            $changes['ms_client_secret'] = ['from' => '••••', 'to' => '—'];
        } elseif ($secret !== '') {
            Settings::set('ms_client_secret', Crypto::encrypt($secret));
            $changes['ms_client_secret'] = ['from' => '••••', 'to' => '•••• (νέο)'];
        }

        if ($changes) {
            Audit::log('settings.microsoft', 'Αλλαγή ρυθμίσεων Microsoft 365', 'settings', null, $changes);
        }
        Session::toast('success', $changes ? 'Οι ρυθμίσεις Microsoft 365 αποθηκεύτηκαν.' : 'Δεν υπήρχαν αλλαγές.');
        redirect('/settings/microsoft');
    }
}

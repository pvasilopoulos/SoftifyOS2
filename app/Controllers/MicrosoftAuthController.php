<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Integrations\Microsoft;
use RuntimeException;

/**
 * Σύνδεση με Microsoft (OpenID Connect) και επιστροφή του OAuth για τον connector Microsoft 365.
 *
 * Αντιστοίχιση λογαριασμού:
 *  1. ήδη συνδεδεμένος λογαριασμός (oid) → ο χρήστης του·
 *  2. αλλιώς, μόνο σε συγκεκριμένο κατάλογο Microsoft (όχι common / organizations), χρήστης με το ίδιο email
 *     (αν επιτρέπεται η αυτόματη αντιστοίχιση) ή νέος χρήστης (αν επιτρέπεται η αυτόματη δημιουργία)·
 *  3. αλλιώς ο χρήστης συνδέει πρώτα τον λογαριασμό από το «Microsoft 365» μέσα στην εφαρμογή.
 * Σε πολυ-καταλογικό (multi-tenant) app το email δεν αρκεί: οποιοσδήποτε κατάλογος μπορεί να δηλώσει οποιοδήποτε email.
 */
final class MicrosoftAuthController extends Controller
{
    /** GET /auth/microsoft */
    public function start(): void
    {
        if (Auth::check()) {
            redirect('/m365');
        }
        if (!Microsoft::loginEnabled()) {
            Session::flash('login_error', 'Η σύνδεση με Microsoft δεν είναι ενεργή.');
            redirect('/login');
        }
        $this->go(Microsoft::authorizeUrl('login', Microsoft::LOGIN_SCOPES));
    }

    /** GET /auth/microsoft/callback */
    public function callback(): void
    {
        $saved = Microsoft::consumeState((string) input('state', ''));
        $purpose = $saved['purpose'] ?? (Auth::check() ? 'connect' : 'login');
        $fail = function (string $message) use ($purpose): never {
            if ($purpose === 'connect' && Auth::check()) {
                Session::toast('error', $message);
                redirect('/m365');
            }
            Session::flash('login_error', $message);
            redirect('/login');
        };

        if ($saved === null) {
            $fail('Η σύνδεση με Microsoft έληξε ή δεν ξεκίνησε από εδώ. Δοκιμάστε ξανά.');
        }
        if (input('error')) {
            $desc = (string) input('error_description', '');
            $fail(input('error') === 'access_denied' ? 'Η σύνδεση ακυρώθηκε.' : 'Η Microsoft επέστρεψε σφάλμα: ' . mb_substr(strtok($desc ?: (string) input('error'), "\r\n"), 0, 200));
        }
        if (!Microsoft::configured()) {
            $fail('Η σύνδεση με Microsoft δεν έχει ρυθμιστεί.');
        }

        try {
            $tokens = Microsoft::exchangeCode((string) input('code', ''), $saved);
            $claims = Microsoft::idClaims($tokens, (string) $saved['nonce']);
        } catch (RuntimeException $e) {
            $fail($e->getMessage());
        }

        $purpose === 'connect' ? $this->finishConnect($claims, $tokens, $saved) : $this->finishLogin($claims, $fail);
    }

    private function finishConnect(array $claims, array $tokens, array $saved): never
    {
        $uid = Auth::id();
        if (!$uid || !can('m365.connect')) {
            abort(403);
        }
        $owner = db()->value('SELECT user_id FROM oauth_accounts WHERE provider = ? AND provider_uid = ?', [Microsoft::PROVIDER, $claims['oid']]);
        if ($owner && (int) $owner !== $uid) {
            Session::toast('error', 'Αυτός ο λογαριασμός Microsoft είναι ήδη συνδεδεμένος με άλλον χρήστη.');
            redirect('/m365');
        }
        $withConnector = !empty($tokens['refresh_token']) && in_array('offline_access', $saved['scopes'], true);
        Microsoft::saveAccount($uid, $claims, $withConnector ? $tokens : null);
        Audit::log('m365.connected', 'Σύνδεση λογαριασμού Microsoft 365: ' . $claims['_email'], 'user', $uid, ['email' => $claims['_email']]);
        Session::toast('success', 'Ο λογαριασμός Microsoft ' . $claims['_email'] . ' συνδέθηκε.');
        $return = (string) ($saved['return'] ?? '');
        redirect(preg_match('#^/m365(/|$|\?)#', $return) ? $return : '/m365');
    }

    /** @param callable(string): never $fail */
    private function finishLogin(array $claims, callable $fail): never
    {
        $email = (string) $claims['_email'];
        $link = db()->first('SELECT user_id FROM oauth_accounts WHERE provider = ? AND provider_uid = ?', [Microsoft::PROVIDER, $claims['oid']]);
        $user = $link ? db()->first('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL', [$link['user_id']]) : null;

        if (!$user && Microsoft::singleTenant() && $email !== '' && Microsoft::domainAllowed($email)) {
            $byEmail = db()->first('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);
            if ($byEmail && Microsoft::setting('ms_auto_link') === '1'
                && !db()->value('SELECT 1 FROM oauth_accounts WHERE user_id = ? AND provider = ?', [$byEmail['id'], Microsoft::PROVIDER])) {
                $user = $byEmail;
            } elseif (!$byEmail && Microsoft::setting('ms_auto_create') === '1') {
                $user = $this->createUser($claims);
            }
        }

        if (!$user) {
            $fail($email !== '' && !Microsoft::domainAllowed($email)
                ? "Ο λογαριασμός {$email} δεν ανήκει σε επιτρεπόμενο domain."
                : 'Δεν υπάρχει χρήστης συνδεδεμένος με αυτόν τον λογαριασμό Microsoft. Συνδεθείτε με κωδικό και συνδέστε τον από το «Microsoft 365».');
        }
        if ($user['status'] !== 'active') {
            $fail($user['status'] === 'pending' ? 'Ο λογαριασμός σας περιμένει έγκριση από διαχειριστή.' : 'Ο λογαριασμός σας έχει ανασταλεί.');
        }
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            $fail('Ο λογαριασμός κλειδώθηκε προσωρινά λόγω πολλών αποτυχημένων προσπαθειών.');
        }

        if (\App\Core\SecurityPolicy::maintenance() && !\App\Core\SecurityPolicy::bypassesMaintenance((int) $user['id'])) {
            $fail('Η εφαρμογή είναι σε συντήρηση. Δοκιμάστε ξανά σε λίγο.');
        }
        if ($reason = \App\Core\SecurityPolicy::accessDenied((int) $user['id'])) {
            $fail($reason);
        }

        // Ενημέρωση στοιχείων (χωρίς tokens του connector, αν υπάρχουν μένουν ως έχουν)
        Microsoft::saveAccount((int) $user['id'], $claims, null);
        db()->update('oauth_accounts', ['last_login_at' => now()], 'user_id = ? AND provider = ?', [$user['id'], Microsoft::PROVIDER]);

        if ((int) $user['totp_enabled'] === 1) {
            Session::regenerate();
            Session::set('2fa_uid', (int) $user['id']);
            Session::set('2fa_remember', false);
            Session::set('2fa_at', time());
            Session::set('2fa_via', 'microsoft');
            redirect('/two-factor');
        }

        Auth::login($user, false, 'microsoft');
        Session::toast('success', 'Καλώς ήρθατε, ' . $user['name'] . '!');
        $intended = (string) Session::pull('intended', '');
        if ($intended !== '' && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            $this->go($intended);
        }
        redirect(\App\Core\Preferences::startPage((int) $user['id']));
    }

    private function createUser(array $claims): array
    {
        $email = (string) $claims['_email'];
        $id = db()->transaction(function () use ($claims, $email) {
            $id = db()->insert('users', [
                'uuid'                => uuid4(),
                'name'                => mb_substr((string) ($claims['name'] ?? '') ?: strstr($email, '@', true), 0, 120),
                'email'               => $email,
                // Χωρίς κωδικό: τυχαίο hash που δεν αντιστοιχεί σε κανέναν κωδικό (ορίζεται με «Ξέχασα / επαναφορά»)
                'password_hash'       => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                'status'              => 'active',
                'password_changed_at' => now(),
                'created_at'          => now(),
            ]);
            $role = db()->first('SELECT id FROM roles WHERE name = ?', [Microsoft::setting('ms_default_role') ?: 'user'])
                ?? db()->first("SELECT id FROM roles WHERE name = 'user'");
            if ($role) {
                db()->insert('user_roles', ['user_id' => $id, 'role_id' => $role['id'], 'created_at' => now()]);
            }
            return $id;
        });
        Audit::log('user.created', "Νέος χρήστης από σύνδεση Microsoft: {$email}", 'user', $id, ['via' => 'microsoft'], $id);
        return db()->first('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function go(string $location): never
    {
        header('Location: ' . $location);
        exit;
    }
}

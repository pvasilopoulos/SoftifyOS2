<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Gate;
use App\Core\Session;
use App\Core\Totp;

final class ProfileController extends Controller
{
    public function show(): void
    {
        $user = $this->user();
        $uid = (int) $user['id'];

        $setupSecret = null;
        if (!(int) $user['totp_enabled']) {
            $setupSecret = Session::get('2fa_setup_secret') ?: Totp::generateSecret();
            Session::set('2fa_setup_secret', $setupSecret);
        }
        $issuer = (string) setting('app_name', 'SoftifyOS');
        $permissions = db()->all('SELECT * FROM permissions ORDER BY module, name');

        view('profile/show', [
            'title'       => 'Το προφίλ μου',
            'user'        => $user,
            'resolved'    => Gate::resolve($uid),
            'explain'     => Gate::explain($uid, $permissions),
            'permissions' => $permissions,
            'sessions'    => db()->all('SELECT * FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL ORDER BY last_activity DESC', [$uid]),
            'currentKey'  => Auth::sessionKey(),
            'tokens'      => db()->all('SELECT k.*, t.name AS tenant_name FROM api_tokens k LEFT JOIN tenants t ON t.id = k.tenant_id WHERE k.user_id = ? ORDER BY k.created_at DESC', [$uid]),
            'newToken'    => Session::getFlash('new_token'),
            'setupSecret' => $setupSecret,
            'otpUri'      => $setupSecret ? Totp::uri($setupSecret, $user['email'], $issuer) : null,
            'activity'    => db()->all('SELECT * FROM audit_logs WHERE user_id = ? ORDER BY id DESC LIMIT 15', [$uid]),
        ]);
    }

    public function update(): void
    {
        $user = $this->user();
        $uid = (int) $user['id'];
        $data = $this->validate([
            'name'      => 'required|max:120',
            'email'     => "required|email|max:190|unique:users,email,{$uid}",
            'username'  => "nullable|alpha_dash|max:60|unique:users,username,{$uid}",
            'job_title' => 'nullable|max:120',
            'phone'     => 'nullable|max:40',
        ]);
        $data['email'] = mb_strtolower($data['email']);
        db()->update('users', $data, 'id = ?', [$uid]);
        Audit::log('profile.updated', 'Ενημέρωση προφίλ', 'user', $uid, Audit::diff($user, $data, array_keys($data)));
        Session::toast('success', 'Το προφίλ ενημερώθηκε.');
        redirect('/profile');
    }

    public function password(): void
    {
        $user = $this->user();
        $this->validate([
            'current_password' => 'required',
            'password'         => 'required|password|confirmed',
        ]);
        if (!password_verify((string) $_POST['current_password'], $user['password_hash'])) {
            Session::flash('_errors', ['current_password' => 'Λάθος τρέχων κωδικός.']);
            redirect('/profile#security');
        }
        if (password_verify((string) $_POST['password'], $user['password_hash'])) {
            Session::flash('_errors', ['password' => 'Ο νέος κωδικός πρέπει να διαφέρει από τον τρέχοντα.']);
            redirect('/profile#security');
        }
        if (\App\Core\SecurityPolicy::reused((int) $user['id'], (string) $_POST['password'])) {
            $n = (int) \App\Core\SecurityPolicy::get()['pw_history'];
            Session::flash('_errors', ['password' => "Δεν μπορείτε να ξαναχρησιμοποιήσετε κάποιον από τους τελευταίους {$n} κωδικούς σας."]);
            redirect('/profile#security');
        }
        // Ο τρέχων κωδικός μπαίνει στο ιστορικό πριν αντικατασταθεί
        \App\Core\SecurityPolicy::remember((int) $user['id'], (string) $user['password_hash']);
        db()->update('users', [
            'password_hash'        => password_hash((string) $_POST['password'], PASSWORD_DEFAULT),
            'password_changed_at'  => now(),
            'must_change_password' => 0,
        ], 'id = ?', [$user['id']]);

        $revoked = 0;
        if (!empty($_POST['logout_others'])) {
            $revoked = Auth::revokeAllSessions((int) $user['id'], Auth::sessionKey());
        }
        Audit::log('profile.password_changed', 'Αλλαγή κωδικού' . ($revoked ? " και τερματισμός {$revoked} συνεδριών" : ''), 'user', $user['id']);
        \App\Notifications\Sources::security((int) $user['id'], 'security.password', 'Ο κωδικός σας άλλαξε', 'Αν δεν το κάνατε εσείς, επικοινωνήστε αμέσως με τον διαχειριστή.');
        Session::toast('success', 'Ο κωδικός άλλαξε.');
        redirect('/profile#security');
    }

    public function enableTwoFactor(): void
    {
        $user = $this->user();
        $secret = (string) Session::get('2fa_setup_secret', '');
        if ($secret === '' || !Totp::verify($secret, (string) input('code', ''))) {
            Session::flash('_errors', ['code' => 'Λάθος κωδικός. Ελέγξτε την ώρα της συσκευής σας.']);
            redirect('/profile#security');
        }
        db()->update('users', ['totp_secret' => $secret, 'totp_enabled' => 1], 'id = ?', [$user['id']]);
        Session::forget('2fa_setup_secret');
        Audit::log('profile.2fa_enabled', 'Ενεργοποίηση 2FA', 'user', $user['id']);
        \App\Notifications\Sources::security((int) $user['id'], 'security.2fa_on', 'Ενεργοποιήθηκε ο έλεγχος δύο βημάτων', 'Ο λογαριασμός σας προστατεύεται πλέον και με κωδικό από την εφαρμογή επαλήθευσης.');
        Session::toast('success', 'Ο έλεγχος δύο βημάτων ενεργοποιήθηκε.');
        redirect('/profile#security');
    }

    public function disableTwoFactor(): void
    {
        $user = $this->user();
        if (!password_verify((string) input('password', ''), $user['password_hash'])) {
            Session::flash('_errors', ['disable_password' => 'Λάθος κωδικός.']);
            redirect('/profile#security');
        }
        db()->update('users', ['totp_secret' => null, 'totp_enabled' => 0], 'id = ?', [$user['id']]);
        Audit::log('profile.2fa_disabled', 'Απενεργοποίηση 2FA', 'user', $user['id']);
        \App\Notifications\Sources::security((int) $user['id'], 'security.2fa_off', 'Απενεργοποιήθηκε ο έλεγχος δύο βημάτων', 'Αν δεν το κάνατε εσείς, αλλάξτε κωδικό και ενεργοποιήστε τον ξανά.');
        Session::toast('warning', 'Ο έλεγχος δύο βημάτων απενεργοποιήθηκε.');
        redirect('/profile#security');
    }

    public function revokeSession(string $id): void
    {
        $uid = $this->userId();
        if ($id === Auth::sessionKey()) {
            Session::toast('info', 'Για την τρέχουσα συνεδρία χρησιμοποιήστε την αποσύνδεση.');
            redirect('/profile#sessions');
        }
        $n = db()->query('UPDATE user_sessions SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL', [now(), $id, $uid])->rowCount();
        if ($n) {
            Audit::log('profile.session_revoked', 'Τερματισμός συνεδρίας', 'user', $uid);
        }
        Session::toast('success', 'Η συνεδρία τερματίστηκε.');
        redirect('/profile#sessions');
    }

    public function revokeOtherSessions(): void
    {
        $uid = $this->userId();
        $n = Auth::revokeAllSessions($uid, Auth::sessionKey());
        Audit::log('profile.session_revoked', "Τερματισμός {$n} άλλων συνεδριών", 'user', $uid);
        Session::toast('success', "Τερματίστηκαν {$n} συνεδρίες.");
        redirect('/profile#sessions');
    }

    public function createToken(): void
    {
        $data = $this->validate([
            'token_name'   => 'required|max:100',
            'expires_days' => 'nullable|between:1,365',
        ]);
        $plain = 'sft_' . bin2hex(random_bytes(24));
        db()->insert('api_tokens', [
            'user_id'    => $this->userId(),
            'tenant_id'  => \App\Core\Tenant::id(),
            'name'       => $data['token_name'],
            'token_hash' => hash('sha256', $plain),
            'last_four'  => substr($plain, -4),
            'expires_at' => $data['expires_days'] ? date('Y-m-d H:i:s', strtotime('+' . (int) $data['expires_days'] . ' days')) : null,
            'created_at' => now(),
        ]);
        Audit::log('profile.token_created', "Νέο API token: {$data['token_name']}", 'user', $this->userId());
        \App\Notifications\Sources::security($this->userId(), 'security.token', 'Νέο API token: ' . $data['token_name'], 'Δημιουργήθηκε προσωπικό token πρόσβασης στο API.');
        Session::flash('new_token', $plain);
        Session::toast('success', 'Το token δημιουργήθηκε. Αντιγράψτε το τώρα — δεν θα εμφανιστεί ξανά.');
        redirect('/profile#api');
    }

    public function deleteToken(string $id): void
    {
        $n = db()->delete('api_tokens', 'id = ? AND user_id = ?', [(int) $id, $this->userId()]);
        if ($n) {
            Audit::log('profile.token_deleted', 'Διαγραφή API token', 'user', $this->userId());
        }
        Session::toast('success', 'Το token ανακλήθηκε.');
        redirect('/profile#api');
    }
}

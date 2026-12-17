<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\SecurityPolicy;
use App\Core\Session;
use App\Mail\Mailer;
use App\Mail\PasswordReset;

/** «Ξεχάσατε τον κωδικό;» και ορισμός κωδικού από σύνδεσμο (επαναφορά ή πρόσκληση) */
final class PasswordResetController extends Controller
{
    /** GET /forgot-password */
    public function showForgot(): void
    {
        if (!Mailer::enabled()) {
            redirect('/login');
        }
        view('auth/forgot', ['title' => 'Ξεχάσατε τον κωδικό;'], 'layouts/auth');
    }

    /** POST /forgot-password — η απάντηση είναι ίδια, είτε υπάρχει ο λογαριασμός είτε όχι */
    public function sendForgot(): void
    {
        if (!Mailer::enabled()) {
            redirect('/login');
        }
        $data = $this->validate(['email' => 'required|email|max:190']);
        $email = mb_strtolower(trim((string) $data['email']));
        $user = db()->first("SELECT id, name, email, status FROM users WHERE email = ? AND deleted_at IS NULL AND status = 'active'", [$email]);

        if (PasswordReset::throttled($user ? (int) $user['id'] : null)) {
            Session::flash('login_error', 'Πάρα πολλά αιτήματα. Δοκιμάστε ξανά σε λίγα λεπτά.');
            redirect('/forgot-password');
        }
        if ($user) {
            $err = PasswordReset::sendLink($user, 'reset');
            Audit::log('auth.reset_requested', 'Αίτημα επαναφοράς κωδικού' . ($err ? ' (αποτυχία αποστολής)' : ''), 'user', $user['id'], ['ip' => request_ip()], (int) $user['id']);
        }
        Session::flash('login_info', 'Αν υπάρχει ενεργός λογαριασμός με αυτό το email, θα λάβετε σε λίγο σύνδεσμο για νέο κωδικό.');
        redirect('/login');
    }

    /** GET /reset-password/{token} */
    public function showReset(string $token): void
    {
        $row = PasswordReset::find($token);
        if (!$row || $row['status'] !== 'active') {
            Session::flash('login_error', 'Ο σύνδεσμος δεν ισχύει πια (έληξε ή χρησιμοποιήθηκε). Ζητήστε νέο.');
            redirect(Mailer::enabled() ? '/forgot-password' : '/login');
        }
        if (Auth::check()) {
            Auth::logout();
        }
        view('auth/reset', ['title' => $row['purpose'] === 'invite' ? 'Ορισμός κωδικού' : 'Νέος κωδικός', 'row' => $row, 'token' => $token], 'layouts/auth');
    }

    /** POST /reset-password/{token} */
    public function reset(string $token): void
    {
        $row = PasswordReset::find($token);
        if (!$row || $row['status'] !== 'active') {
            Session::flash('login_error', 'Ο σύνδεσμος δεν ισχύει πια (έληξε ή χρησιμοποιήθηκε). Ζητήστε νέο.');
            redirect('/login');
        }
        $this->validate(['password' => 'required|password|confirmed']);
        $uid = (int) $row['user_id'];
        $pw = (string) $_POST['password'];
        if ($row['purpose'] === 'reset' && SecurityPolicy::reused($uid, $pw)) {
            Session::flash('_errors', ['password' => 'Διαλέξτε κωδικό που δεν έχετε χρησιμοποιήσει πρόσφατα.']);
            redirect('/reset-password/' . $token);
        }
        SecurityPolicy::remember($uid, (string) $row['password_hash']);
        db()->update('users', [
            'password_hash'        => password_hash($pw, PASSWORD_DEFAULT),
            'password_changed_at'  => now(),
            'must_change_password' => 0,
            'failed_logins'        => 0,
            'locked_until'         => null,
        ], 'id = ?', [$uid]);
        PasswordReset::consume((int) $row['id']);
        $revoked = Auth::revokeAllSessions($uid);
        Audit::log('auth.password_reset', ($row['purpose'] === 'invite' ? 'Ορισμός κωδικού από πρόσκληση' : 'Επαναφορά κωδικού με email') . ($revoked ? " · τερματισμός {$revoked} συνεδριών" : ''), 'user', $uid, ['ip' => request_ip()], $uid);
        try {
            \App\Notifications\Sources::security($uid, 'security.password', 'Ο κωδικός σας άλλαξε', 'Ορίστηκε νέος κωδικός από σύνδεσμο email. Αν δεν το κάνατε εσείς, επικοινωνήστε με τον διαχειριστή.');
        } catch (\Throwable) {
        }
        Session::flash('login_info', 'Ο κωδικός ορίστηκε. Συνδεθείτε με τον νέο κωδικό.');
        Session::flash('_old', ['identifier' => $row['email']]);
        redirect('/login');
    }
}

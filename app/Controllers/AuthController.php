<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        view('auth/login', ['title' => 'Σύνδεση'], 'layouts/auth');
    }

    public function login(): void
    {
        $data = $this->validate(['identifier' => 'required|max:190', 'password' => 'required|max:255']);
        $result = Auth::attempt((string) $data['identifier'], (string) $_POST['password'], !empty($_POST['remember']));

        $messages = [
            'invalid'   => 'Λάθος στοιχεία σύνδεσης.',
            'locked'    => 'Ο λογαριασμός κλειδώθηκε προσωρινά λόγω πολλών αποτυχημένων προσπαθειών.',
            'throttled' => 'Πάρα πολλές προσπάθειες. Δοκιμάστε ξανά σε λίγα λεπτά.',
            'pending'   => 'Ο λογαριασμός σας περιμένει έγκριση από διαχειριστή.',
            'suspended' => 'Ο λογαριασμός σας έχει ανασταλεί.',
            'maintenance' => 'Η εφαρμογή είναι σε συντήρηση. Δοκιμάστε ξανά σε λίγο.',
            'restricted' => (string) (Auth::$denyReason ?? 'Η πρόσβαση δεν επιτρέπεται αυτή τη στιγμή.'),
        ];

        if ($result === '2fa') {
            redirect('/two-factor');
        }
        if ($result !== 'ok') {
            Session::flash('_old', ['identifier' => $data['identifier']]);
            Session::flash('login_error', $messages[$result] ?? 'Η σύνδεση απέτυχε.');
            redirect('/login');
        }

        $this->afterLogin();
    }

    public function showTwoFactor(): void
    {
        if (!Session::get('2fa_uid')) {
            redirect('/login');
        }
        view('auth/two-factor', ['title' => 'Έλεγχος δύο βημάτων'], 'layouts/auth');
    }

    public function verifyTwoFactor(): void
    {
        if (!Session::get('2fa_uid')) {
            redirect('/login');
        }
        if (!Auth::completeTwoFactor((string) input('code', ''))) {
            Session::flash('login_error', 'Λάθος ή ληγμένος κωδικός.');
            redirect('/two-factor');
        }
        $this->afterLogin();
    }

    public function showRegister(): void
    {
        if (setting('allow_registration') !== '1') {
            abort(404);
        }
        view('auth/register', ['title' => 'Εγγραφή'], 'layouts/auth');
    }

    public function register(): void
    {
        if (setting('allow_registration') !== '1') {
            abort(404);
        }
        $data = $this->validate([
            'name'     => 'required|max:120',
            'email'    => 'required|email|max:190|unique:users,email',
            'password' => 'required|password|confirmed',
        ]);

        $needsApproval = setting('registration_approval', '1') === '1';
        $id = db()->transaction(function () use ($data, $needsApproval) {
            $id = db()->insert('users', [
                'uuid'                => uuid4(),
                'name'                => $data['name'],
                'email'               => mb_strtolower($data['email']),
                'password_hash'       => password_hash((string) $_POST['password'], PASSWORD_DEFAULT),
                'status'              => $needsApproval ? 'pending' : 'active',
                'password_changed_at' => now(),
                'created_at'          => now(),
            ]);
            $role = db()->first('SELECT id FROM roles WHERE name = ?', [setting('default_role', 'user')]);
            if ($role) {
                db()->insert('user_roles', ['user_id' => $id, 'role_id' => $role['id'], 'created_at' => now()]);
            }
            return $id;
        });

        Audit::log('user.registered', "Νέα εγγραφή: {$data['email']}", 'user', $id, [], $id);

        if ($needsApproval) {
            Session::flash('login_info', 'Η εγγραφή ολοκληρώθηκε! Ο λογαριασμός θα ενεργοποιηθεί μετά από έγκριση.');
            redirect('/login');
        }
        Auth::login(db()->first('SELECT * FROM users WHERE id = ?', [$id]));
        Session::toast('success', 'Καλώς ήρθατε!');
        redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        Session::flash('login_info', 'Αποσυνδεθήκατε με επιτυχία.');
        redirect('/login');
    }

    private function afterLogin(): void
    {
        $name = Auth::user()['name'] ?? '';
        Session::toast('success', "Καλώς ήρθατε, {$name}!");
        $intended = (string) Session::pull('intended', '');
        // Μόνο σχετικές διαδρομές (προστασία από open redirect)
        if ($intended !== '' && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            header('Location: ' . $intended);
            exit;
        }
        redirect(\App\Core\Preferences::startPage((int) Auth::id()));
    }
}

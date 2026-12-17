<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Preferences;
use App\Core\Session;

/** Προσωπικές προτιμήσεις: θέμα, αρχική σελίδα, πυκνότητα, κίνηση */
final class PreferencesController extends Controller
{
    /** GET /preferences */
    public function index(): void
    {
        view('preferences/index', ['title' => 'Προτιμήσεις', 'prefs' => Preferences::get()]);
    }

    /** POST /preferences */
    public function save(): void
    {
        Preferences::save((int) Auth::id(), [
            'theme'      => (string) input('theme', ''),
            'start_page' => (string) input('start_page', ''),
            'density'    => (string) input('density', ''),
            'motion'     => (string) input('motion', ''),
        ]);
        Session::toast('success', 'Οι προτιμήσεις σας αποθηκεύτηκαν.');
        redirect('/preferences');
    }

    /** POST /preferences/theme (κουμπί εναλλαγής θέματος στην πάνω μπάρα) */
    public function theme(): void
    {
        $t = (string) input('theme', '');
        if (!in_array($t, ['light', 'dark'], true)) {
            json(['error' => 'Μη έγκυρο θέμα.'], 422);
        }
        Preferences::save((int) Auth::id(), ['theme' => $t]);
        json(['ok' => true]);
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Branding;
use App\Core\Controller;
use App\Core\Locale;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Tenant;
use RuntimeException;

/**
 * Ρυθμίσεις → Εμφάνιση & περιοχή.
 * Πλατφόρμα (settings.edit): λογότυπο, favicon, χρώμα, θέμα, σελίδα σύνδεσης, ζώνη ώρας, μορφές.
 * Οργανισμός (org.settings): λογότυπο, χρώμα, μορφές.
 */
final class AppearanceController extends Controller
{
    private const PLATFORM_TEXT = ['brand_login_title' => 120, 'brand_login_subtitle' => 240];

    public function index(): void
    {
        $tid = (int) Tenant::id();
        $p = static fn (string $k) => (string) Settings::get($k, '');
        view('settings/appearance', [
            'title'     => 'Εμφάνιση & περιοχή',
            'platform'  => [
                'brand_color' => $p('brand_color'), 'brand_theme' => $p('brand_theme') ?: 'auto',
                'brand_logo' => $p('brand_logo'), 'brand_favicon' => $p('brand_favicon'),
                'brand_login_title' => $p('brand_login_title'), 'brand_login_subtitle' => $p('brand_login_subtitle'),
                'timezone' => $p('timezone'), 'date_format' => $p('date_format'), 'time_format' => $p('time_format'), 'number_format' => $p('number_format'),
            ],
            'org'       => $tid ? [
                'brand_color' => (string) Tenant::setting('brand_color', ''), 'brand_logo' => (string) Tenant::setting('brand_logo', ''),
                'date_format' => (string) Tenant::setting('date_format', ''), 'time_format' => (string) Tenant::setting('time_format', ''),
                'number_format' => (string) Tenant::setting('number_format', ''),
            ] : null,
            'tenantName' => $tid ? (string) (Tenant::current()['name'] ?? '') : '',
            'configTz'  => (string) (\App\Core\App::$config['app']['timezone'] ?? 'UTC'),
            'canGlobal' => can('settings.edit'),
            'seeGlobal' => can('settings.view'),
            'canTenant' => $tid && can('org.settings'),
        ]);
    }

    /** POST /settings/appearance */
    public function savePlatform(): void
    {
        $changes = [];
        $errors = [];
        $set = static function (string $key, string $value) use (&$changes): void {
            $old = (string) Settings::get($key, '');
            if ($old !== $value) {
                Settings::set($key, $value);
                $changes[$key] = ['from' => $old, 'to' => $value];
            }
        };

        $color = strtolower(trim((string) input('brand_color', '')));
        if ($color !== '' && (!Branding::validColor($color) || !Branding::readable($color))) {
            $errors['brand_color'] = Branding::validColor($color) ? 'Το χρώμα είναι πολύ ανοιχτό· το λευκό κείμενο στα κουμπιά δεν θα διαβάζεται.' : 'Μη έγκυρο χρώμα.';
        } else {
            $set('brand_color', $color === Branding::DEFAULT_COLOR ? '' : $color);
        }
        $theme = (string) input('brand_theme', 'auto');
        $set('brand_theme', isset(Branding::THEMES[$theme]) ? $theme : 'auto');
        foreach (self::PLATFORM_TEXT as $k => $max) {
            $set($k, mb_substr(trim((string) input($k, '')), 0, $max));
        }
        $tz = (string) input('timezone', '');
        if ($tz !== '' && !Locale::valid('timezone', $tz)) {
            $errors['timezone'] = 'Μη έγκυρη ζώνη ώρας.';
        } else {
            $set('timezone', $tz);
        }
        foreach (Locale::KEYS as $k) {
            $v = (string) input($k, '');
            $set($k, $v !== '' && Locale::valid($k, $v) ? $v : '');
        }
        foreach (['logo', 'favicon'] as $kind) {
            $key = 'brand_' . $kind;
            try {
                if (!empty($_FILES[$kind]['name'])) {
                    $name = Branding::store($_FILES[$kind], $kind, 'p');
                    Branding::delete((string) Settings::get($key, ''));
                    $set($key, $name);
                } elseif (!empty($_POST['remove_' . $kind])) {
                    Branding::delete((string) Settings::get($key, ''));
                    $set($key, '');
                }
            } catch (RuntimeException $e) {
                $errors[$kind] = $e->getMessage();
            }
        }
        Locale::flush();
        $this->finish($changes, $errors, '/settings/appearance#platform');
    }

    /** POST /settings/appearance/organization */
    public function saveOrg(): void
    {
        $tid = (int) Tenant::id();
        $changes = [];
        $errors = [];
        $set = static function (string $key, string $value) use (&$changes, $tid): void {
            $old = (string) Tenant::setting($key, '', $tid);
            if ($old !== $value) {
                Tenant::setSetting($key, $value, $tid);
                $changes[$key] = ['from' => $old, 'to' => $value];
            }
        };
        $color = strtolower(trim((string) input('brand_color', '')));
        if ($color !== '' && (!Branding::validColor($color) || !Branding::readable($color))) {
            $errors['brand_color'] = Branding::validColor($color) ? 'Το χρώμα είναι πολύ ανοιχτό· το λευκό κείμενο στα κουμπιά δεν θα διαβάζεται.' : 'Μη έγκυρο χρώμα.';
        } else {
            $set('brand_color', $color);
        }
        foreach (Locale::KEYS as $k) {
            $v = (string) input($k, '');
            $set($k, $v !== '' && Locale::valid($k, $v) ? $v : '');
        }
        try {
            if (!empty($_FILES['logo']['name'])) {
                $name = Branding::store($_FILES['logo'], 'logo', 't' . $tid);
                Branding::delete((string) Tenant::setting('brand_logo', '', $tid));
                $set('brand_logo', $name);
            } elseif (!empty($_POST['remove_logo'])) {
                Branding::delete((string) Tenant::setting('brand_logo', '', $tid));
                $set('brand_logo', '');
            }
        } catch (RuntimeException $e) {
            $errors['logo'] = $e->getMessage();
        }
        Locale::flush();
        $this->finish($changes, $errors, '/settings/appearance#org');
    }

    /** GET /branding/{file} (δημόσιο: χρειάζεται και στη σελίδα σύνδεσης) */
    public function file(string $file): void
    {
        Branding::serve($file);
    }

    private function finish(array $changes, array $errors, string $back): never
    {
        // Κάθε αλλαγή καταγράφεται ήδη από Settings::set / Tenant::setSetting
        if ($errors) {
            Session::flash('_errors', $errors);
            Session::flash('_old', $_POST);
            Session::toast('error', reset($errors) . ($changes ? ' Οι υπόλοιπες αλλαγές αποθηκεύτηκαν.' : ''));
        } else {
            Session::toast('success', $changes ? 'Οι ρυθμίσεις εμφάνισης αποθηκεύτηκαν.' : 'Δεν υπήρχαν αλλαγές.');
        }
        redirect($back);
    }
}

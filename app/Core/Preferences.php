<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/** Προσωπικές προτιμήσεις χρήστη */
final class Preferences
{
    public const THEMES = [
        'default' => ['Προεπιλογή', 'Όπως έχει οριστεί για την εφαρμογή'],
        'light'   => ['Φωτεινό', 'Πάντα φωτεινό θέμα'],
        'dark'    => ['Σκούρο', 'Πάντα σκούρο θέμα'],
        'system'  => ['Αυτόματο', 'Όπως η συσκευή σας'],
    ];
    public const START_PAGES = [
        ''                => 'Πίνακας ελέγχου',
        '/crm'            => 'Επισκόπηση CRM',
        '/crm/activities' => 'Δραστηριότητες',
        '/crm/calendar'   => 'Ημερολόγιο',
        '/crm/deals'      => 'Ευκαιρίες',
        '/crm/companies'  => 'Πελάτες',
        '/crm/contacts'   => 'Επαφές',
        '/messages'       => 'Μηνύματα',
        '/notifications'  => 'Ειδοποιήσεις',
        '/files'          => 'Αρχεία',
    ];
    public const DENSITIES = [
        'comfortable' => ['Άνετη', 'Περισσότερος χώρος γύρω από τα στοιχεία'],
        'compact'     => ['Συμπαγής', 'Περισσότερες γραμμές στην οθόνη'],
    ];
    public const MOTION = [
        'auto'   => ['Κανονικά', 'Κινήσεις και μεταβάσεις όπως η συσκευή σας'],
        'reduce' => ['Λιγότερη κίνηση', 'Χωρίς κινούμενα εφέ'],
    ];
    public const DEFAULTS = ['theme' => 'default', 'start_page' => '', 'density' => 'comfortable', 'motion' => 'auto'];

    private static array $cache = [];

    public static function get(?int $userId = null): array
    {
        $userId ??= (int) Auth::id();
        if (!$userId) {
            return self::DEFAULTS;
        }
        if (isset(self::$cache[$userId])) {
            return self::$cache[$userId];
        }
        $p = self::DEFAULTS;
        try {
            $raw = db()->value('SELECT prefs FROM user_preferences WHERE user_id = ?', [$userId]);
            $p = self::clean(is_string($raw) ? (json_decode($raw, true) ?: []) : [], self::DEFAULTS);
        } catch (Throwable) {
            // πριν από τη μετάβαση της βάσης: προεπιλογές
        }
        return self::$cache[$userId] = $p;
    }

    public static function save(int $userId, array $in): array
    {
        $p = self::clean($in, self::get($userId));
        db()->query(
            'INSERT INTO user_preferences (user_id, prefs, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE prefs = VALUES(prefs), updated_at = VALUES(updated_at)',
            [$userId, (string) json_encode($p), now()]
        );
        return self::$cache[$userId] = $p;
    }

    private static function clean(array $in, array $base): array
    {
        $out = $base;
        foreach (['theme' => self::THEMES, 'density' => self::DENSITIES, 'motion' => self::MOTION, 'start_page' => self::START_PAGES] as $k => $allowed) {
            if (array_key_exists($k, $in) && array_key_exists((string) $in[$k], $allowed)) {
                $out[$k] = (string) $in[$k];
            }
        }
        return $out;
    }

    /** Τελικό θέμα για τη σελίδα: light | dark | auto */
    public static function themeMode(?int $userId = null): string
    {
        $t = self::get($userId)['theme'];
        return match ($t) {
            'light', 'dark' => $t,
            'system'        => 'auto',
            default         => Branding::defaultTheme(),
        };
    }

    /** Κλάσεις του <html> */
    public static function htmlClasses(?int $userId = null): string
    {
        $p = self::get($userId);
        return trim(($p['density'] === 'compact' ? 'density-compact' : '') . ' ' . ($p['motion'] === 'reduce' ? 'reduce-motion' : ''));
    }

    public static function startPage(int $userId): string
    {
        $s = self::get($userId)['start_page'];
        return $s !== '' ? $s : '/';
    }
}

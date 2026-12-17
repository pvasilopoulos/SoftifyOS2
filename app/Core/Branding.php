<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/**
 * Εμφάνιση: λογότυπο, favicon, βασικό χρώμα, προεπιλεγμένο θέμα, κείμενα σελίδας σύνδεσης.
 * Πλατφόρμα (settings) και οργανισμός (tenant_settings: brand_color, brand_logo).
 * Οι εικόνες επανακωδικοποιούνται με GD και σερβίρονται από το /branding/{αρχείο}.
 */
final class Branding
{
    public const THEMES = ['auto' => 'Αυτόματο (όπως η συσκευή)', 'light' => 'Φωτεινό', 'dark' => 'Σκούρο'];
    public const PRESETS = ['#6366f1', '#2563eb', '#0891b2', '#059669', '#65a30d', '#d97706', '#dc2626', '#db2777', '#7c3aed', '#475569'];
    public const DEFAULT_COLOR = '#6366f1';
    private const NAME = '/^(p|t\d+)-(logo|favicon)-[a-f0-9]{10}\.(png|jpg|ico)$/';

    public static function dir(): string
    {
        return BASE_PATH . '/storage/branding';
    }

    // ------------------------------------------------------------------ ανάγνωση

    private static function platform(string $key, string $default = ''): string
    {
        try {
            return (string) Settings::get($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }

    private static function tenant(string $key, ?int $tid = null): string
    {
        $tid ??= (int) (Tenant::id() ?? 0);
        if (!$tid) {
            return '';
        }
        try {
            return (string) Tenant::setting($key, '', $tid);
        } catch (Throwable) {
            return '';
        }
    }

    /** Χρώμα: οργανισμός → πλατφόρμα → προεπιλογή */
    public static function color(?int $tid = null): string
    {
        foreach ([self::tenant('brand_color', $tid), self::platform('brand_color')] as $c) {
            if (self::validColor($c)) {
                return strtolower($c);
            }
        }
        return self::DEFAULT_COLOR;
    }

    public static function defaultTheme(): string
    {
        $t = self::platform('brand_theme', 'auto');
        return isset(self::THEMES[$t]) ? $t : 'auto';
    }

    /** URL λογοτύπου: οργανισμός → πλατφόρμα → null (γράμμα) */
    public static function logoUrl(?int $tid = null, bool $platformOnly = false): ?string
    {
        $f = $platformOnly ? '' : self::tenant('brand_logo', $tid);
        if ($f === '' || !self::exists($f)) {
            $f = self::platform('brand_logo');
        }
        return $f !== '' && self::exists($f) ? url('/branding/' . $f) : null;
    }

    public static function faviconUrl(): ?string
    {
        $f = self::platform('brand_favicon');
        return $f !== '' && self::exists($f) ? url('/branding/' . $f) : null;
    }

    public static function loginTexts(): array
    {
        return [
            'title'    => self::platform('brand_login_title'),
            'subtitle' => self::platform('brand_login_subtitle'),
        ];
    }

    private static function exists(string $f): bool
    {
        return (bool) preg_match(self::NAME, $f) && is_file(self::dir() . '/' . $f);
    }

    // ------------------------------------------------------------------ χρώματα

    public static function validColor(string $c): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $c);
    }

    /** Σχετική φωτεινότητα 0..1 (WCAG) */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);
        $f = static fn ($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        return 0.2126 * $f($r) + 0.7152 * $f($g) + 0.0722 * $f($b);
    }

    /** Το λευκό κείμενο πάνω στο χρώμα πρέπει να διαβάζεται (αντίθεση ≥ 3:1) */
    public static function readable(string $hex): bool
    {
        return (1.05 / (self::luminance($hex) + 0.05)) >= 3.0;
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Ανάμιξη με λευκό (t>0) ή μαύρο (t<0) */
    private static function mix(string $hex, float $t): string
    {
        $target = $t >= 0 ? 255 : 0;
        $t = abs($t);
        return '#' . implode('', array_map(static fn ($v) => sprintf('%02x', (int) round($v + ($target - $v) * $t)), self::rgb($hex)));
    }

    /** CSS που αντικαθιστά τις μεταβλητές --primary (κενό αν ισχύει το προεπιλεγμένο χρώμα) */
    public static function css(?int $tid = null): string
    {
        $c = self::color($tid);
        if ($c === self::DEFAULT_COLOR) {
            return '';
        }
        [$r, $g, $b] = self::rgb($c);
        $light = self::mix($c, 0.28);
        [$lr, $lg, $lb] = self::rgb($light);
        return ':root{--primary:' . $c . ';--primary-600:' . self::mix($c, -0.16) . ';--primary-soft:rgba(' . "$r,$g,$b" . ',.1)}'
            . '[data-theme="dark"]{--primary:' . $light . ';--primary-600:' . $c . ';--primary-soft:rgba(' . "$lr,$lg,$lb" . ',.14)}'
            . '.brand-logo:not(.has-img){background:linear-gradient(135deg,' . $c . ',' . self::mix($c, 0.3) . ');box-shadow:0 6px 16px -6px rgba(' . "$r,$g,$b" . ',.7)}';
    }

    // ------------------------------------------------------------------ αρχεία

    /**
     * Αποθήκευση λογοτύπου ή favicon. $owner: 'p' (πλατφόρμα) ή 't{id}'. Επιστρέφει το όνομα αρχείου.
     */
    public static function store(array $up, string $kind, string $owner): string
    {
        if (!in_array($kind, ['logo', 'favicon'], true) || !preg_match('/^(p|t\d+)$/', $owner)) {
            throw new RuntimeException('Μη έγκυρη εικόνα.');
        }
        if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $up['tmp_name'])) {
            throw new RuntimeException('Η εικόνα δεν ανέβηκε. Δοκιμάστε ξανά.');
        }
        $max = $kind === 'logo' ? 2 * 1024 * 1024 : 512 * 1024;
        if ((int) $up['size'] > $max) {
            throw new RuntimeException('Η εικόνα είναι μεγαλύτερη από ' . format_bytes($max) . '.');
        }
        $info = @getimagesize((string) $up['tmp_name']);
        $types = $kind === 'logo'
            ? [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF]
            : [IMAGETYPE_PNG, IMAGETYPE_ICO, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF];
        if (!$info || !in_array($info[2], $types, true)) {
            throw new RuntimeException($kind === 'logo' ? 'Επιτρέπονται εικόνες PNG, JPG, WEBP ή GIF.' : 'Επιτρέπονται εικόνες ICO, PNG, JPG, WEBP ή GIF.');
        }
        if ($info[0] < 16 || $info[1] < 16 || $info[0] > 4000 || $info[1] > 4000) {
            throw new RuntimeException('Οι διαστάσεις πρέπει να είναι από 16 έως 4000 pixels.');
        }
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0775, true)) {
            throw new RuntimeException('Δεν δημιουργήθηκε ο φάκελος αποθήκευσης.');
        }
        $base = $owner . '-' . $kind . '-' . bin2hex(random_bytes(5));

        if ($info[2] === IMAGETYPE_ICO) {
            // Το ICO δεν περνά από GD· ελέγχθηκε από getimagesize και σερβίρεται ως image/x-icon
            $name = $base . '.ico';
            if (!move_uploaded_file((string) $up['tmp_name'], self::dir() . '/' . $name)) {
                throw new RuntimeException('Η εικόνα δεν αποθηκεύτηκε.');
            }
            return $name;
        }

        // Επανακωδικοποίηση: αφαιρεί ό,τι δεν είναι εικόνα· μικραίνει πολύ μεγάλες εικόνες
        $src = match ($info[2]) {
            IMAGETYPE_PNG  => @imagecreatefrompng((string) $up['tmp_name']),
            IMAGETYPE_JPEG => @imagecreatefromjpeg((string) $up['tmp_name']),
            IMAGETYPE_WEBP => @imagecreatefromwebp((string) $up['tmp_name']),
            IMAGETYPE_GIF  => @imagecreatefromgif((string) $up['tmp_name']),
            default        => false,
        };
        if (!$src) {
            throw new RuntimeException('Η εικόνα δεν διαβάζεται.');
        }
        $limit = $kind === 'logo' ? 600 : 256;
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, $limit / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $dst = imagecreatetruecolor($nw, $nh);
        $jpeg = $info[2] === IMAGETYPE_JPEG;
        if (!$jpeg) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $name = $base . ($jpeg ? '.jpg' : '.png');
        $ok = $jpeg ? imagejpeg($dst, self::dir() . '/' . $name, 90) : imagepng($dst, self::dir() . '/' . $name, 6);
        imagedestroy($src);
        imagedestroy($dst);
        if (!$ok) {
            throw new RuntimeException('Η εικόνα δεν αποθηκεύτηκε.');
        }
        return $name;
    }

    public static function delete(string $name): void
    {
        if ($name !== '' && preg_match(self::NAME, $name) && is_file(self::dir() . '/' . $name)) {
            @unlink(self::dir() . '/' . $name);
        }
    }

    /** GET /branding/{file} */
    public static function serve(string $name): never
    {
        if (!preg_match(self::NAME, $name) || !is_file($path = self::dir() . '/' . $name)) {
            http_response_code(404);
            exit;
        }
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'ico' => 'image/x-icon'][pathinfo($name, PATHINFO_EXTENSION)];
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        header("Content-Security-Policy: default-src 'none'");
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}

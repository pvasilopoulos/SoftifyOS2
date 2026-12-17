<?php
declare(strict_types=1);

namespace App\Files;

use App\Core\Gate;
use App\Core\Tenant;
use RuntimeException;

/**
 * Κανόνες ανεβάσματος αρχείων ανά περιοχή (αρχεία εγγραφών, μηνύματα).
 *
 * Δύο επίπεδα: γενικοί κανόνες πλατφόρμας (settings.uploads_policy) και κανόνες οργανισμού
 * (tenant_settings.uploads_policy). Ο οργανισμός μπορεί μόνο να ΣΦΙΞΕΙ τους γενικούς κανόνες:
 * μικρότερο μέγεθος, λιγότεροι τύποι, περισσότεροι απαγορευμένοι, μικρότερος χώρος.
 * Οι επικίνδυνοι τύποι (Files::BLOCKED) δεν επιτρέπονται ποτέ, ό,τι κι αν οριστεί.
 */
final class UploadPolicy
{
    public const CONTEXTS = [
        'files'    => ['Αρχεία εγγραφών', 'Πελάτες, επαφές, ευκαιρίες, παραστατικά και γενικά αρχεία οργανισμού.', 'folder'],
        'messages' => ['Μηνύματα (Chat)', 'Συνημμένα σε μηνύματα, ομάδες και κανάλια.', 'message'],
    ];

    public const DEFAULTS = [
        'files'    => ['max_mb' => 50, 'max_files' => 20, 'mode' => 'all', 'groups' => [], 'extra' => [], 'blocked' => []],
        'messages' => ['max_mb' => 25, 'max_files' => 5, 'mode' => 'all', 'groups' => [], 'extra' => [], 'blocked' => []],
    ];

    /** Ανώτατα όρια που δεν αλλάζουν από ρυθμίσεις */
    public const HARD_MAX_MB = 2048;
    public const HARD_MAX_FILES = 20;

    private static array $cache = [];

    // ------------------------------------------------------------------ ανάγνωση ρυθμίσεων

    /** Γενικοί κανόνες πλατφόρμας (καθαρισμένοι) */
    public static function global(): array
    {
        return self::cache('g', static fn () => self::normalize(self::decode((string) setting('uploads_policy', '')), null));
    }

    /** Κανόνες οργανισμού (καθαρισμένοι, χωρίς περιορισμό από τους γενικούς) */
    public static function tenant(?int $tenantId = null): array
    {
        $tid = $tenantId ?? (int) Tenant::id();
        if (!$tid) {
            return self::normalize([], null, true);
        }
        return self::cache('t' . $tid, static fn () => self::normalize(self::decode((string) Tenant::setting('uploads_policy', '', $tid)), null, true));
    }

    /** Φάκελος αποθήκευσης ('' = προεπιλογή: storage/ της εφαρμογής) */
    public static function storageRoot(): string
    {
        return rtrim(str_replace('\\', '/', (string) setting('uploads_storage_root', '')), '/');
    }

    public static function defaultRoot(): string
    {
        return str_replace('\\', '/', BASE_PATH) . '/storage';
    }

    /** Φάκελος όπου γράφονται τα νέα αρχεία */
    public static function writeRoot(): string
    {
        $r = self::storageRoot();
        return $r !== '' && is_dir($r) ? $r : self::defaultRoot();
    }

    /**
     * Ενεργοί κανόνες για μια περιοχή, για τον τρέχοντα οργανισμό.
     * @return array{max_bytes:int, max_files:int, allowed:?array, blocked:array, accept:string, server_max:int, quota:int}
     */
    public static function effective(string $context, ?int $tenantId = null): array
    {
        $context = isset(self::CONTEXTS[$context]) ? $context : 'files';
        $tid = $tenantId ?? (int) Tenant::id();
        return self::cache('e' . $context . $tid, static function () use ($context, $tid): array {
            $g = self::global();
            $t = self::tenant($tid);
            $gc = $g[$context];
            $tc = $t[$context];

            $server = self::serverMax();
            $mb = $gc['max_mb'];
            if ($tc['max_mb'] > 0) {
                $mb = min($mb, $tc['max_mb']);
            }
            $files = $gc['max_files'];
            if ($tc['max_files'] > 0) {
                $files = min($files, $tc['max_files']);
            }

            $ga = self::allowedSet($gc);
            $ta = self::allowedSet($tc);
            $allowed = $ga === null ? $ta : ($ta === null ? $ga : array_values(array_intersect($ga, $ta)));

            $blocked = array_values(array_unique(array_merge(Files::blockedExtensions(), $gc['blocked'], $tc['blocked'])));
            if ($allowed !== null) {
                $allowed = array_values(array_diff($allowed, $blocked));
                sort($allowed);
            }

            $quotaMb = $g['quota_mb'];
            if ($t['quota_mb'] > 0) {
                $quotaMb = $quotaMb > 0 ? min($quotaMb, $t['quota_mb']) : $t['quota_mb'];
            }

            return [
                'max_bytes'  => (int) min($server, $mb << 20),
                // Χωρίς το όριο upload της PHP: για αρχεία που δεν ήρθαν με HTTP upload (π.χ. συνημμένα email)
                'policy_bytes' => (int) min(self::HARD_MAX_MB << 20, $mb << 20),
                'max_files'  => max(1, min(self::HARD_MAX_FILES, $files)),
                'allowed'    => $allowed,
                'blocked'    => $blocked,
                'accept'     => $allowed === null ? '' : implode(',', array_map(static fn ($e) => '.' . $e, $allowed)),
                'server_max' => $server,
                'quota'      => $quotaMb << 20,
            ];
        });
    }

    /** Για τη JS των σελίδων: τι επιτρέπεται (χωρίς τη λίστα απαγορευμένων) */
    public static function client(string $context): array
    {
        $e = self::effective($context);
        return ['maxBytes' => $e['max_bytes'], 'maxFiles' => $e['max_files'], 'accept' => $e['accept'], 'allowed' => $e['allowed']];
    }

    // ------------------------------------------------------------------ έλεγχος

    /** Ελέγχει όνομα και μέγεθος πριν την αποθήκευση· πετά RuntimeException με μήνυμα για τον χρήστη */
    public static function check(string $context, string $name, string $ext, int $size): void
    {
        $p = self::effective($context);
        // Το όριο upload της PHP (upload_max_filesize / post_max_size) το επιβάλλει ήδη η ίδια η PHP στα HTTP uploads·
        // εδώ ισχύει μόνο το όριο των ρυθμίσεων, ώστε π.χ. τα συνημμένα των email να μην κόβονται στα 2 MB του php.ini
        if ($size > $p['policy_bytes']) {
            throw new RuntimeException('Το αρχείο ξεπερνά το μέγιστο μέγεθος (' . format_bytes($p['policy_bytes']) . ').');
        }
        if ($ext !== '' && in_array($ext, $p['blocked'], true)) {
            throw new RuntimeException('Δεν επιτρέπονται αρχεία τύπου .' . $ext . '.');
        }
        if ($p['allowed'] !== null && ($ext === '' || !in_array($ext, $p['allowed'], true))) {
            throw new RuntimeException($ext === ''
                ? 'Επιτρέπονται μόνο αρχεία με κατάληξη από τους επιτρεπόμενους τύπους.'
                : 'Ο τύπος .' . $ext . ' δεν επιτρέπεται εδώ. Επιτρέπονται: ' . self::shortList($p['allowed']) . '.');
        }
        if ($p['quota'] > 0) {
            $used = self::usedBytes();
            if ($used + $size > $p['quota']) {
                throw new RuntimeException('Ο αποθηκευτικός χώρος του οργανισμού έχει γεμίσει (' . format_bytes($used) . ' από ' . format_bytes($p['quota']) . ').');
            }
        }
    }

    /** Χώρος που χρησιμοποιεί ο οργανισμός (αρχεία, παλιές εκδόσεις, συνημμένα μηνυμάτων, και στον κάδο) */
    public static function usedBytes(?int $tenantId = null): int
    {
        $tid = $tenantId ?? (int) Tenant::id();
        return (int) db()->value(
            'SELECT COALESCE((SELECT SUM(size) FROM files WHERE tenant_id = ?), 0)
                  + COALESCE((SELECT SUM(v.size) FROM file_versions v JOIN files f ON f.id = v.file_id WHERE f.tenant_id = ?), 0)
                  + COALESCE((SELECT SUM(size) FROM msg_attachments WHERE tenant_id = ?), 0)',
            [$tid, $tid, $tid]
        );
    }

    /** Όριο του διακομιστή (php.ini: upload_max_filesize, post_max_size) */
    public static function serverMax(): int
    {
        $ini = static function (string $v): int {
            $v = trim($v);
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
        };
        $limits = array_filter([$ini((string) ini_get('upload_max_filesize')), $ini((string) ini_get('post_max_size')) - 65536], static fn ($v) => $v > 0);
        return (int) min(self::HARD_MAX_MB << 20, ...($limits ?: [self::HARD_MAX_MB << 20]));
    }

    // ------------------------------------------------------------------ αποθήκευση ρυθμίσεων

    /**
     * Καθαρίζει ό,τι έρχεται από τη φόρμα. $tenant = true: κενά/0 σημαίνουν «όπως τα γενικά».
     */
    public static function normalize(array $in, ?array $unused = null, bool $tenant = false): array
    {
        $out = ['quota_mb' => max(0, min(10 << 20, (int) ($in['quota_mb'] ?? 0)))];
        foreach (self::DEFAULTS as $ctx => $def) {
            $c = is_array($in[$ctx] ?? null) ? $in[$ctx] : [];
            $mb = (int) ($c['max_mb'] ?? ($tenant ? 0 : $def['max_mb']));
            $files = (int) ($c['max_files'] ?? ($tenant ? 0 : $def['max_files']));
            $out[$ctx] = [
                'max_mb'    => $tenant ? max(0, min(self::HARD_MAX_MB, $mb)) : max(1, min(self::HARD_MAX_MB, $mb ?: $def['max_mb'])),
                'max_files' => $tenant ? max(0, min(self::HARD_MAX_FILES, $files)) : max(1, min(self::HARD_MAX_FILES, $files ?: $def['max_files'])),
                'mode'      => ($c['mode'] ?? 'all') === 'only' ? 'only' : 'all',
                'groups'    => array_values(array_intersect(array_keys(Files::KINDS), (array) ($c['groups'] ?? []))),
                'extra'     => self::extList($c['extra'] ?? []),
                'blocked'   => self::extList($c['blocked'] ?? []),
            ];
        }
        return $out;
    }

    public static function encode(array $policy): string
    {
        return (string) json_encode($policy, JSON_UNESCAPED_UNICODE);
    }

    /** «pdf, .Docx ; zip» → ['pdf','docx','zip'] */
    public static function extList(mixed $v): array
    {
        $parts = is_array($v) ? $v : preg_split('/[\s,;]+/', (string) $v);
        $out = [];
        foreach ($parts ?: [] as $p) {
            $p = strtolower(ltrim(trim((string) $p), '.'));
            if (preg_match('/^[a-z0-9]{1,15}$/', $p)) {
                $out[$p] = true;
            }
        }
        $out = array_keys($out);
        sort($out);
        return array_slice($out, 0, 200);
    }

    /**
     * Ελέγχει φάκελο αποθήκευσης· επιστρέφει μήνυμα σφάλματος ή null.
     * Πρέπει να υπάρχει, να γράφεται και να ΜΗΝ είναι μέσα στον δημόσιο φάκελο (public/) της εφαρμογής.
     */
    public static function validateRoot(string $path): ?string
    {
        $path = rtrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '') {
            return null;
        }
        if (!preg_match('#^(/|[A-Za-z]:/)#', $path)) {
            return 'Δώστε πλήρη διαδρομή (π.χ. /var/www/vhosts/example.com/private/files).';
        }
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            return 'Μη έγκυρη διαδρομή.';
        }
        $real = realpath($path);
        if ($real === false || !is_dir($real)) {
            return 'Ο φάκελος δεν υπάρχει. Δημιουργήστε τον πρώτα στον διακομιστή.';
        }
        $real = rtrim(str_replace('\\', '/', $real), '/');
        if (!is_writable($real)) {
            return 'Η εφαρμογή δεν μπορεί να γράψει στον φάκελο. Ελέγξτε τα δικαιώματα.';
        }
        $public = rtrim(str_replace('\\', '/', (string) realpath(BASE_PATH . '/public')), '/');
        $docRoot = rtrim(str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''))), '/');
        foreach (array_filter([$public, $docRoot]) as $web) {
            if (self::inside($real, $web)) {
                return 'Ο φάκελος βρίσκεται μέσα στον δημόσιο φάκελο του site. Για ασφάλεια, τα αρχεία πρέπει να αποθηκεύονται εκτός του web root.';
            }
        }
        if (substr_count(trim(preg_replace('#^[A-Za-z]:#', '', $real), '/'), '/') < 1) {
            return 'Επιλέξτε υποφάκελο, όχι ριζικό φάκελο του δίσκου.';
        }
        return null;
    }

    public static function canManageGlobal(): bool
    {
        return can('settings.edit');
    }

    public static function canManageRoot(): bool
    {
        return Gate::isSuper((int) \App\Core\Auth::id());
    }

    // ------------------------------------------------------------------ βοηθητικά

    private static function inside(string $path, string $dir): bool
    {
        $a = strtolower($path) . '/';
        $b = strtolower($dir) . '/';
        return str_starts_with($a, $b);
    }

    /** null = όλοι οι τύποι */
    private static function allowedSet(array $c): ?array
    {
        if ($c['mode'] !== 'only') {
            return null;
        }
        $set = $c['extra'];
        foreach ($c['groups'] as $g) {
            $set = array_merge($set, Files::KINDS[$g][1] ?? []);
        }
        return array_values(array_unique($set));
    }

    private static function shortList(array $exts): string
    {
        return implode(', ', array_slice($exts, 0, 12)) . (count($exts) > 12 ? ' κ.ά.' : '');
    }

    private static function decode(string $json): array
    {
        $d = $json !== '' ? json_decode($json, true) : null;
        return is_array($d) ? $d : [];
    }

    private static function cache(string $key, callable $fn): array
    {
        return self::$cache[$key] ??= $fn();
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}

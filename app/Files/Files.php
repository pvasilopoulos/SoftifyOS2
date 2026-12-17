<?php
declare(strict_types=1);

namespace App\Files;

use App\Core\Tenant;
use App\Crm\Scope;
use RuntimeException;

/**
 * Αρχεία εγγραφών. Τα αρχεία αποθηκεύονται εκτός public (storage/files/{tenant}/{yyyy}/{mm}/{τυχαίο}.bin),
 * με όνομα που δεν προκύπτει από τον χρήστη, και σερβίρονται μόνο από τον controller μετά από έλεγχο πρόσβασης.
 * Πρόσβαση σε αρχείο = files.view + ο χρήστης βλέπει την εγγραφή (δικαίωμα του module και ορατότητα Scope).
 */
final class Files
{
    /** type => [πίνακας, στήλη ετικέτας, δικαίωμα προβολής, url, ετικέτα τύπου, εικονίδιο] */
    public const ENTITIES = [
        'company' => ['crm_companies', 'name', 'crm.companies.view', '/crm/companies/%d', 'Πελάτης', 'building'],
        'contact' => ['crm_contacts', "CONCAT_WS(' ', first_name, last_name)", 'crm.contacts.view', '/crm/contacts/%d', 'Επαφή', 'user'],
        'deal'    => ['crm_deals', 'title', 'crm.deals.view', '/crm/deals/%d', 'Ευκαιρία', 'target'],
        'branch'  => ['crm_branches', 'name', 'crm.companies.view', '/crm/branches/%d', 'Υποκατάστημα', 'layers'],
        'quote'   => ['crm_documents', "COALESCE(NULLIF(number, ''), title, CONCAT('#', id))", 'crm.quotes.view', '/crm/quotes/%d', 'Προσφορά', 'file'],
        'invoice' => ['crm_documents', "COALESCE(NULLIF(number, ''), title, CONCAT('#', id))", 'crm.invoices.view', '/crm/invoices/%d', 'Τιμολόγιο', 'receipt'],
        'ticket'  => ['tickets', "CONCAT(number, ' · ', subject)", 'tickets.view', '/tickets/%d', 'Ticket', 'inbox'],
        'org'     => [null, null, 'files.view', '/files?scope=org', 'Οργανισμός', 'briefcase'],
    ];

    /** Επεκτάσεις που δεν γίνονται δεκτές (εκτελέσιμα / σενάρια) */
    private const BLOCKED = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
        'exe', 'com', 'bat', 'cmd', 'msi', 'msp', 'scr', 'pif', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'hta', 'jar', 'ps1', 'psm1',
        'htaccess', 'htpasswd', 'asp', 'aspx', 'jsp', 'cpl', 'dll', 'so', 'reg', 'lnk', 'inf', 'scf', 'application', 'gadget'];

    /** Τύποι που ανοίγουν μέσα στον browser (προεπισκόπηση)· όλα τα άλλα κατεβαίνουν */
    public const INLINE = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp', 'text/plain', 'text/csv',
        'audio/mpeg', 'audio/ogg', 'audio/wav', 'video/mp4', 'video/webm'];

    /** Κατηγορίες για φίλτρα */
    public const KINDS = [
        'pdf'   => ['PDF', ['pdf']],
        'image' => ['Εικόνες', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'heic', 'tif', 'tiff', 'svg']],
        'doc'   => ['Έγγραφα', ['doc', 'docx', 'odt', 'rtf', 'txt', 'md', 'pages']],
        'sheet' => ['Λογιστικά φύλλα', ['xls', 'xlsx', 'xlsm', 'ods', 'csv', 'numbers']],
        'slide' => ['Παρουσιάσεις', ['ppt', 'pptx', 'odp', 'key']],
        'arch'  => ['Συμπιεσμένα', ['zip', 'rar', '7z', 'tar', 'gz']],
        'media' => ['Ήχος / βίντεο', ['mp3', 'wav', 'ogg', 'm4a', 'mp4', 'mov', 'webm', 'avi']],
        'email' => ['Email', ['eml', 'msg']],
    ];

    private static array $cache = [];

    /** Μέγιστο μέγεθος αρχείου για μια περιοχή (ρυθμίσεις ανεβάσματος + όριο διακομιστή) */
    public static function maxBytes(string $context = 'files'): int
    {
        return UploadPolicy::effective($context)['max_bytes'];
    }

    /** Επεκτάσεις που δεν επιτρέπονται ποτέ */
    public static function blockedExtensions(): array
    {
        return self::BLOCKED;
    }

    public static function kind(string $ext): string
    {
        foreach (self::KINDS as $k => [, $exts]) {
            if (in_array($ext, $exts, true)) {
                return $k;
            }
        }
        return 'other';
    }

    /**
     * Η εγγραφή στην οποία ανήκουν τα αρχεία, αν ο χρήστης τη βλέπει.
     * @return array{type:string, id:int, label:string, url:string, type_label:string, icon:string}|null
     */
    public static function entity(string $type, int $id): ?array
    {
        $tid = (int) Tenant::id();
        $key = "{$tid}|{$type}|{$id}";
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $def = self::ENTITIES[$type] ?? null;
        if (!$def || !$tid || !can('files.view') || !can($def[2])) {
            return self::$cache[$key] = null;
        }
        [$table, $labelCol, , $url, $typeLabel, $icon] = $def;
        if ($type === 'org') {
            $ok = $id === $tid;
            return self::$cache[$key] = $ok ? ['type' => 'org', 'id' => $tid, 'label' => (string) (Tenant::current()['name'] ?? 'Οργανισμός'), 'url' => '/files?scope=org', 'type_label' => $typeLabel, 'icon' => $icon] : null;
        }
        if ($type === 'ticket') {
            $t = \App\Tickets\Tickets::find($id);
            return self::$cache[$key] = $t ? ['type' => 'ticket', 'id' => (int) $t['id'], 'label' => $t['number'] . ' · ' . $t['subject'], 'url' => sprintf($url, (int) $t['id']), 'type_label' => $typeLabel, 'icon' => $icon] : null;
        }
        if ($type === 'branch') {
            $row = db()->first("SELECT b.id, b.{$labelCol} AS label, c.owner_id FROM crm_branches b JOIN crm_companies c ON c.id = b.company_id AND c.deleted_at IS NULL
                WHERE b.id = ? AND b.tenant_id = ? AND b.deleted_at IS NULL", [$id, $tid]);
        } else {
            $extra = in_array($type, ['quote', 'invoice'], true) ? ' AND type = ' . db()->pdo->quote($type) : '';
            $row = db()->first("SELECT id, {$labelCol} AS label, owner_id FROM {$table} WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL{$extra}", [$id, $tid]);
        }
        if (!$row || !Scope::canSee($row['owner_id'])) {
            return self::$cache[$key] = null;
        }
        return self::$cache[$key] = ['type' => $type, 'id' => (int) $row['id'], 'label' => (string) $row['label'], 'url' => sprintf($url, (int) $row['id']), 'type_label' => $typeLabel, 'icon' => $icon];
    }

    /** Αρχείο που βλέπει ο χρήστης (με τη γονική εγγραφή) */
    public static function find(int $id, bool $withDeleted = false): ?array
    {
        $f = db()->first('SELECT * FROM files WHERE id = ? AND tenant_id = ?' . ($withDeleted ? '' : ' AND deleted_at IS NULL'), [$id, (int) Tenant::id()]);
        if (!$f || !($e = self::entity((string) $f['entity_type'], (int) $f['entity_id']))) {
            return null;
        }
        return $f + ['entity' => $e];
    }

    /** Καθαρό όνομα αρχείου (χωρίς διαδρομές / χαρακτήρες ελέγχου) */
    public static function cleanName(string $name): string
    {
        $name = str_replace(["\0", '/', '\\'], ['', '-', '-'], $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F<>:"|?*]+/u', '', $name);
        $name = trim($name, " .\t");
        return mb_substr($name !== '' ? $name : 'αρχείο', 0, 200);
    }

    /** Καθαρή διαδρομή φακέλου: «Συμβάσεις/2026» (χωρίς .., κενά τμήματα) */
    public static function cleanFolder(string $path): string
    {
        $parts = array_filter(array_map(static fn ($p) => mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F<>:"|?*\\\\]+/u', '', $p), ' .'), 0, 60), explode('/', $path)), static fn ($p) => $p !== '' && $p !== '..');
        return mb_substr(implode('/', array_slice($parts, 0, 6)), 0, 190);
    }

    public static function ext(string $name): string
    {
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        return preg_match('/^[a-z0-9]{1,15}$/', $ext) ? $ext : '';
    }

    /**
     * Ελέγχει και αποθηκεύει ένα ανεβασμένο αρχείο ($_FILES[...]).
     * @return array{name:string, ext:string, mime:string, size:int, sha256:string, path:string}
     */
    public static function storeUpload(array $up, string $context = 'files'): array
    {
        $err = (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            throw new RuntimeException(match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Το αρχείο ξεπερνά το μέγιστο μέγεθος (' . format_bytes(self::maxBytes($context)) . ').',
                UPLOAD_ERR_PARTIAL => 'Το ανέβασμα διακόπηκε. Δοκιμάστε ξανά.',
                UPLOAD_ERR_NO_FILE => 'Δεν επιλέχθηκε αρχείο.',
                default            => 'Σφάλμα στο ανέβασμα (κωδικός ' . $err . ').',
            });
        }
        $tmp = (string) $up['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new RuntimeException('Μη έγκυρο ανέβασμα.');
        }
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            throw new RuntimeException('Το αρχείο είναι κενό.');
        }
        $name = self::cleanName((string) ($up['name'] ?? 'αρχείο'));
        $ext = self::ext($name);
        if (in_array($ext, self::BLOCKED, true) || preg_match('/\.(php\d?|phtml|phar)\./i', $name)) {
            throw new RuntimeException('Δεν επιτρέπονται αρχεία τύπου .' . $ext . ' για λόγους ασφαλείας.');
        }
        // Μέγεθος, επιτρεπόμενοι / απαγορευμένοι τύποι και χώρος οργανισμού (Ρυθμίσεις → Αρχεία & ανεβάσματα)
        UploadPolicy::check($context, $name, $ext, $size);
        $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: 'application/octet-stream');
        if (in_array($mime, ['application/x-php', 'text/x-php', 'application/x-httpd-php', 'application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/x-sharedlib'], true)) {
            throw new RuntimeException('Ο τύπος του αρχείου δεν επιτρέπεται για λόγους ασφαλείας.');
        }
        $rel = 'files/' . (int) Tenant::id() . '/' . date('Y/m');
        $dir = UploadPolicy::writeRoot() . '/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Δεν ήταν δυνατή η αποθήκευση του αρχείου.');
        }
        $file = bin2hex(random_bytes(16)) . '.bin';
        if (!move_uploaded_file($tmp, $dir . '/' . $file)) {
            throw new RuntimeException('Δεν ήταν δυνατή η αποθήκευση του αρχείου.');
        }
        @chmod($dir . '/' . $file, 0640);
        return ['name' => $name, 'ext' => $ext, 'mime' => mb_substr($mime, 0, 120), 'size' => $size, 'sha256' => (string) hash_file('sha256', $dir . '/' . $file), 'path' => $rel . '/' . $file];
    }

    public static function absPath(string $rel): string
    {
        if (!preg_match('#^files/\d+/\d{4}/\d{2}/[a-f0-9]{32}\.bin$#', $rel)) {
            throw new RuntimeException('Μη έγκυρη διαδρομή αρχείου.');
        }
        // Με ρυθμισμένο φάκελο αποθήκευσης, τα παλιά αρχεία μένουν στον αρχικό φάκελο και βρίσκονται κι εκεί
        $root = UploadPolicy::storageRoot();
        if ($root !== '' && is_file($root . '/' . $rel)) {
            return $root . '/' . $rel;
        }
        return BASE_PATH . '/storage/' . $rel;
    }

    /** Σερβίρει αρχείο: inline μόνο για ασφαλείς τύπους, αλλιώς λήψη. Με CSP sandbox και nosniff. */
    public static function send(string $rel, string $name, string $mime, bool $inline): never
    {
        $abs = self::absPath($rel);
        if (!is_file($abs)) {
            abort(404, 'Το αρχείο δεν βρέθηκε στον δίσκο.');
        }
        $inline = $inline && in_array($mime, self::INLINE, true);
        while (ob_get_level()) {
            ob_end_clean();
        }
        $ascii = (string) preg_replace('/[^\x20-\x7E]+/', '_', str_replace(['"', '\\'], '', $name));
        header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
        header('Content-Length: ' . filesize($abs));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        // Η προεπισκόπηση ανοίγει σε iframe της εφαρμογής· το PDF viewer του browser δεν δουλεύει σε sandbox
        header('X-Frame-Options: ' . ($inline ? 'SAMEORIGIN' : 'DENY'));
        header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'" . ($mime === 'application/pdf' && $inline ? '' : '; sandbox'));
        header('Cache-Control: private, max-age=300');
        header('Referrer-Policy: no-referrer');
        readfile($abs);
        exit;
    }

    /** Γραμμή αρχείου για το UI */
    public static function present(array $f, ?array $entity = null): array
    {
        $ext = (string) $f['ext'];
        return [
            'id'          => (int) $f['id'],
            'name'        => (string) $f['name'],
            'ext'         => $ext,
            'kind'        => self::kind($ext),
            'mime'        => (string) $f['mime'],
            'size'        => (int) $f['size'],
            'size_label'  => format_bytes((int) $f['size']),
            'folder'      => (string) $f['folder'],
            'version'     => (int) $f['version'],
            'description' => (string) ($f['description'] ?? ''),
            'tags'        => array_values(array_filter(array_map('trim', explode(',', (string) ($f['tags'] ?? ''))))),
            'starred'     => (bool) $f['starred'],
            'downloads'   => (int) $f['downloads'],
            'uploader'    => (string) ($f['uploader_name'] ?? ''),
            'created_at'  => (string) $f['created_at'],
            'updated_at'  => (string) ($f['updated_at'] ?: $f['created_at']),
            'deleted_at'  => $f['deleted_at'] ?? null,
            'inline'      => in_array((string) $f['mime'], self::INLINE, true),
            'image'       => str_starts_with((string) $f['mime'], 'image/') && in_array((string) $f['mime'], self::INLINE, true),
            'entity'      => $entity,
        ];
    }

    /** Πλήθος αρχείων ανά εγγραφή (για τα tabs) */
    public static function count(string $type, int $id): int
    {
        return (int) db()->value('SELECT COUNT(*) FROM files WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND deleted_at IS NULL', [(int) Tenant::id(), $type, $id]);
    }
}

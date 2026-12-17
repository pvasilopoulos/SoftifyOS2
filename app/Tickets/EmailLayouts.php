<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Branding;
use App\Crm\HtmlSanitizer;
use RuntimeException;

/**
 * Πλαίσια email (Email builder): η εμφάνιση γύρω από τις απαντήσεις των συνεργατών και τα αυτόματα email.
 *
 * Ένα πλαίσιο είναι λίστα από blocks (JSON) και ένα θέμα (χρώματα, γραμματοσειρά, πλάτος). Το HTML παράγεται εδώ:
 * πίνακες με inline CSS, πλάτος έως 800px, χωρίς εξωτερικά αρχεία ή scripts. Το HTML των blocks περνά από τον
 * HtmlSanitizer κατά την αποθήκευση και ξανά κατά την παραγωγή, και οι μεταβλητές γίνονται escape (Vars).
 */
final class EmailLayouts
{
    public const TYPES = [
        'header'    => ['Κεφαλίδα', 'Λογότυπο, τίτλος και χρώμα του οργανισμού'],
        'content'   => ['Μήνυμα', 'Το κείμενο της απάντησης ή του αυτόματου email (υποχρεωτικό)'],
        'signature' => ['Υπογραφή', 'Η υπογραφή του συνεργάτη, του mailbox ή του τμήματος'],
        'text'      => ['Κείμενο', 'Μορφοποιημένο κείμενο με μεταβλητές'],
        'button'    => ['Κουμπί', 'Σύνδεσμος σε μορφή κουμπιού'],
        'image'     => ['Εικόνα', 'Εικόνα από διεύθυνση https'],
        'columns'   => ['Στήλες', '2 ή 3 στήλες κειμένου (στο κινητό μπαίνουν η μία κάτω από την άλλη)'],
        'ticket'    => ['Στοιχεία ticket', 'Πίνακας με αριθμό, κατάσταση, προτεραιότητα κ.ά.'],
        'buttons'   => ['Σειρά κουμπιών', 'Έως 3 κουμπιά δίπλα-δίπλα (στο κινητό το ένα κάτω από το άλλο)'],
        'social'    => ['Κοινωνικά δίκτυα', 'Σύνδεσμοι σε site, Facebook, LinkedIn, Instagram κ.ά.'],
        'csat'      => ['Αξιολόγηση (CSAT)', 'Αστέρια, emoji ή αριθμοί 1-5 που ανοίγουν την έρευνα ικανοποίησης'],
        'divider'   => ['Διαχωριστικό', 'Οριζόντια γραμμή'],
        'spacer'    => ['Κενό', 'Κάθετο κενό'],
        'html'      => ['HTML', 'Δικό σας HTML (καθαρίζεται πάντα από scripts και επικίνδυνα στοιχεία)'],
        'footer'    => ['Υποσέλιδο', 'Μικρό κείμενο στο τέλος (στοιχεία επικοινωνίας, σημειώσεις)'],
    ];

    public const FONTS = [
        'system' => ['Σύστημα (Segoe UI / Roboto)', '-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif'],
        'arial' => ['Arial', 'Arial,Helvetica,sans-serif'],
        'verdana' => ['Verdana', 'Verdana,Geneva,sans-serif'],
        'tahoma' => ['Tahoma', 'Tahoma,Verdana,sans-serif'],
        'trebuchet' => ['Trebuchet MS', 'Trebuchet MS,Helvetica,sans-serif'],
        'georgia' => ['Georgia (serif)', 'Georgia,Times New Roman,serif'],
        'kit' => ['Του brand kit', ''],
    ];

    public const THEME = ['brand' => '', 'bg' => '#f1f5f9', 'card' => '#ffffff', 'text' => '#0f172a', 'muted' => '#64748b', 'button_text' => '#ffffff',
        'font' => 'system', 'size' => 15, 'width' => 600, 'radius' => 12, 'logo' => '', 'dark' => 1];

    /** Προεπισκόπηση στον builder: δείχνει και ό,τι δεν θα σταλεί (π.χ. κουμπί χωρίς έγκυρο σύνδεσμο) με επισήμανση */
    public static bool $preview = false;

    public const TICKET_ROWS = ['ticket.number', 'ticket.subject', 'ticket.status', 'ticket.priority', 'ticket.department', 'ticket.created_at'];

    /** Κοινωνικά δίκτυα: κλειδί => [όνομα, χρώμα] */
    public const SOCIAL = ['website' => ['Ιστότοπος', '#334155'], 'facebook' => ['Facebook', '#1877f2'], 'instagram' => ['Instagram', '#c13584'], 'linkedin' => ['LinkedIn', '#0a66c2'],
        'x' => ['X', '#111111'], 'youtube' => ['YouTube', '#ff0000'], 'tiktok' => ['TikTok', '#111111'], 'viber' => ['Viber', '#7360f2'], 'whatsapp' => ['WhatsApp', '#25d366']];

    /** Συνθήκες εμφάνισης block (δηλωτικές· καμία εκτέλεση κώδικα) */
    public const COND_OPS = ['filled' => 'έχει τιμή', 'empty' => 'είναι κενό', 'eq' => 'ισούται με', 'neq' => 'δεν ισούται με', 'contains' => 'περιέχει', 'ncontains' => 'δεν περιέχει'];

    /** Επιπλέον κενό πάνω/κάτω από ένα block */
    public const PADS = ['' => 0, 's' => 8, 'm' => 16, 'l' => 32];

    /** Μέγιστο μέγεθος email πριν το «κόψει» το Gmail (102 KB) */
    public const CLIP_BYTES = 102 * 1024;

    // ================================================================== έτοιμα πλαίσια

    /** κλειδί => [όνομα, περιγραφή, blocks, θέμα] */
    public static function presets(): array
    {
        $footer = ['type' => 'footer', 'html' => '<p>{{org.name}} · {{org.phone}} · {{org.email}}<br>Για να απαντήσετε, απαντήστε σε αυτό το email· κρατήστε τον αριθμό [#{{ticket.number}}] στο θέμα.</p>'];
        return [
            'classic' => ['Κλασικό', 'Κεφαλίδα με λογότυπο, μήνυμα, υπογραφή και υποσέλιδο.', [
                ['type' => 'header', 'logo' => 1, 'title' => '', 'subtitle' => '', 'align' => 'left', 'style' => 'plain'],
                ['type' => 'divider'],
                ['type' => 'content'],
                ['type' => 'signature'],
                $footer,
            ], []],
            'minimal' => ['Λιτό', 'Μόνο το μήνυμα και η υπογραφή, όπως ένα προσωπικό email.', [
                ['type' => 'content'],
                ['type' => 'signature'],
                ['type' => 'footer', 'html' => '<p>{{org.name}}</p>'],
            ], ['bg' => '#ffffff', 'card' => '#ffffff', 'radius' => 0, 'font' => 'arial', 'size' => 14]],
            'ticket' => ['Με στοιχεία ticket', 'Χρωματιστή κεφαλίδα, μήνυμα, πίνακας ticket και κουμπί για την πύλη.', [
                ['type' => 'header', 'logo' => 1, 'title' => 'Αίτημα {{ticket.number}}', 'subtitle' => '{{ticket.subject}}', 'align' => 'left', 'style' => 'brand'],
                ['type' => 'content'],
                ['type' => 'signature'],
                ['type' => 'ticket', 'title' => 'Στοιχεία αιτήματος', 'rows' => ['ticket.number', 'ticket.status', 'ticket.priority', 'ticket.department', 'ticket.created_at']],
                ['type' => 'button', 'label' => 'Δείτε το αίτημα', 'url' => '{{ticket.portal_link}}', 'align' => 'left', 'bg' => ''],
                $footer,
            ], []],
            'newsletter' => ['Ενημερωτικό', 'Κεντραρισμένη κεφαλίδα, μήνυμα και δύο στήλες με στοιχεία επικοινωνίας.', [
                ['type' => 'header', 'logo' => 1, 'title' => '{{org.name}}', 'subtitle' => 'Υποστήριξη πελατών', 'align' => 'center', 'style' => 'soft'],
                ['type' => 'content'],
                ['type' => 'signature'],
                ['type' => 'divider'],
                ['type' => 'columns', 'cols' => [
                    ['html' => '<p><strong>Επικοινωνία</strong><br>{{org.phone}}<br>{{org.email}}</p>'],
                    ['html' => '<p><strong>Το αίτημά σας</strong><br>{{ticket.number}} · {{ticket.status}}</p>'],
                ]],
                $footer,
            ], ['font' => 'georgia']],
            'csat' => ['Με αξιολόγηση', 'Μήνυμα, υπογραφή και αστέρια αξιολόγησης (εμφανίζονται μόνο όταν το email έχει σύνδεσμο έρευνας).', [
                ['type' => 'header', 'logo' => 1, 'title' => '', 'subtitle' => '', 'align' => 'center', 'style' => 'soft'],
                ['type' => 'content'],
                ['type' => 'signature'],
                ['type' => 'csat', 'title' => 'Πώς σας φάνηκε η εξυπηρέτηση;', 'style' => 'stars', 'low' => 'Καθόλου καλή', 'high' => 'Εξαιρετική'],
                $footer,
            ], []],
        ];
    }

    // ================================================================== αποθήκευση

    public static function all(int $tid): array
    {
        return db()->all('SELECT l.*, u.name AS updated_by_name, c.name AS created_by_name FROM ticket_email_layouts l LEFT JOIN users u ON u.id = l.updated_by
            LEFT JOIN users c ON c.id = l.created_by WHERE l.tenant_id = ? ORDER BY l.is_default DESC, l.name', [$tid]);
    }

    public static function find(int $id, int $tid): ?array
    {
        return db()->first('SELECT * FROM ticket_email_layouts WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Το πλαίσιο που ισχύει για ένα ticket: του mailbox, αλλιώς το προεπιλεγμένο. null = απλό email (χωρίς πλαίσιο). */
    public static function forTicket(?array $t, int $tid): ?array
    {
        $box = $t ? Mailboxes::forTicket($t + ['tenant_id' => $tid]) : null;
        if (!empty($box['layout_id']) && ($l = self::find((int) $box['layout_id'], $tid))) {
            return $l;
        }
        return db()->first('SELECT * FROM ticket_email_layouts WHERE tenant_id = ? AND is_default = 1 ORDER BY id LIMIT 1', [$tid]);
    }

    /** Υπάρχει άλλο πλαίσιο με το ίδιο όνομα (χωρίς διάκριση πεζών / κεφαλαίων); */
    public static function nameTaken(int $tid, string $name, ?int $exceptId = null): bool
    {
        return (bool) db()->value('SELECT COUNT(*) FROM ticket_email_layouts WHERE tenant_id = ? AND LOWER(TRIM(name)) = ? AND id <> ?', [$tid, mb_strtolower(trim($name)), (int) $exceptId]);
    }

    /** Ελεύθερο όνομα: «Όνομα», «Όνομα (2)», «Όνομα (3)»… */
    public static function uniqueName(int $tid, string $name, ?int $exceptId = null): string
    {
        $base = mb_substr(trim($name) !== '' ? trim($name) : 'Πλαίσιο email', 0, 110);
        $try = $base;
        for ($i = 2; self::nameTaken($tid, $try, $exceptId) && $i < 500; $i++) {
            $try = $base . " ({$i})";
        }
        return $try;
    }

    /** Μετονομασία / περιγραφή / κατηγορία (χωρίς νέα έκδοση του σχεδίου). RuntimeException αν το όνομα υπάρχει. */
    public static function rename(int $id, int $tid, string $name, ?string $description = null, ?string $category = null): array
    {
        $l = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 120);
        if ($name === '') {
            throw new RuntimeException('Γράψτε ένα όνομα.');
        }
        if (self::nameTaken($tid, $name, $id)) {
            throw new RuntimeException("Υπάρχει ήδη πλαίσιο με το όνομα «{$name}».");
        }
        $row = ['name' => $name];
        if ($description !== null) {
            $row['description'] = mb_substr(trim($description), 0, 500) ?: null;
        }
        if ($category !== null) {
            $row['category'] = mb_substr(trim($category), 0, 60) ?: null;
        }
        db()->update('ticket_email_layouts', $row + ['updated_at' => now()], 'id = ?', [$id]);
        return self::find($id, $tid);
    }

    /** Αποθήκευση (νέο ή υπάρχον) με νέα έκδοση στο ιστορικό. Επιστρέφει το id. */
    public static function save(int $tid, ?int $id, string $name, array $blocks, array $theme, ?int $uid, array $meta = []): int
    {
        $name = trim($name) !== '' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 120) : 'Πλαίσιο email';
        if ($id && self::nameTaken($tid, $name, $id)) {
            throw new RuntimeException("Υπάρχει ήδη πλαίσιο με το όνομα «{$name}».");
        }
        if (!$id) {
            $name = self::uniqueName($tid, $name);
        }
        $extra = [];
        if (array_key_exists('description', $meta)) {
            $extra['description'] = mb_substr(trim((string) $meta['description']), 0, 500) ?: null;
        }
        if (array_key_exists('category', $meta)) {
            $extra['category'] = mb_substr(trim((string) $meta['category']), 0, 60) ?: null;
        }
        $blocks = self::normalize($blocks);
        $theme = self::normalizeTheme($theme);
        $json = json_encode($blocks, JSON_UNESCAPED_UNICODE);
        $tjson = json_encode($theme, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 400000) {
            throw new RuntimeException('Το πλαίσιο είναι πολύ μεγάλο.');
        }
        if ($id) {
            $cur = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
            if ($cur['blocks'] === $json && (string) $cur['theme'] === $tjson && $cur['name'] === $name) {
                if ($extra) {
                    db()->update('ticket_email_layouts', $extra, 'id = ?', [$id]);
                }
                return $id; // χωρίς αλλαγές στο σχέδιο: καμία νέα έκδοση
            }
            $ver = (int) $cur['version'] + 1;
            db()->update('ticket_email_layouts', ['name' => $name, 'blocks' => $json, 'theme' => $tjson, 'version' => $ver, 'updated_by' => $uid, 'updated_at' => now()] + $extra, 'id = ?', [$id]);
        } else {
            $ver = 1;
            $id = (int) db()->insert('ticket_email_layouts', ['tenant_id' => $tid, 'name' => $name, 'blocks' => $json, 'theme' => $tjson,
                'is_default' => 0, 'version' => 1, 'updated_by' => $uid, 'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()] + $extra);
        }
        db()->insert('ticket_email_layout_versions', ['tenant_id' => $tid, 'layout_id' => $id, 'version' => $ver, 'name' => $name, 'blocks' => $json,
            'theme' => $tjson, 'user_id' => $uid, 'created_at' => now()]);
        // κρατούνται οι 30 τελευταίες εκδόσεις
        $keep = db()->value('SELECT id FROM ticket_email_layout_versions WHERE layout_id = ? ORDER BY version DESC LIMIT 1 OFFSET 29', [$id]);
        if ($keep) {
            db()->query('DELETE FROM ticket_email_layout_versions WHERE layout_id = ? AND id < ?', [$id, $keep]);
        }
        return $id;
    }

    public static function versions(int $id, int $tid): array
    {
        return db()->all('SELECT v.id, v.version, v.name, v.label, v.created_at, u.name AS user_name FROM ticket_email_layout_versions v LEFT JOIN users u ON u.id = v.user_id
            WHERE v.layout_id = ? AND v.tenant_id = ? ORDER BY v.version DESC', [$id, $tid]);
    }

    /** Επαναφορά έκδοσης: αποθηκεύεται ως νέα έκδοση (το ιστορικό δεν χάνεται) */
    /** Μία έκδοση με το σχέδιό της (για σύγκριση / προεπισκόπηση) */
    public static function version(int $id, int $versionId, int $tid): ?array
    {
        $v = db()->first('SELECT v.*, u.name AS user_name FROM ticket_email_layout_versions v LEFT JOIN users u ON u.id = v.user_id
            WHERE v.id = ? AND v.layout_id = ? AND v.tenant_id = ?', [$versionId, $id, $tid]);
        if (!$v) {
            return null;
        }
        return ['id' => (int) $v['id'], 'version' => (int) $v['version'], 'name' => $v['name'], 'label' => $v['label'], 'created_at' => $v['created_at'], 'user_name' => $v['user_name'],
            'blocks' => self::normalize(json_decode((string) $v['blocks'], true) ?: []), 'theme' => self::normalizeTheme(json_decode((string) $v['theme'], true) ?: [])];
    }

    /** Όνομα σε μια έκδοση (π.χ. «Πριν τις γιορτές»), ώστε να βρίσκεται εύκολα */
    public static function labelVersion(int $id, int $versionId, int $tid, string $label): void
    {
        db()->query('UPDATE ticket_email_layout_versions SET label = ? WHERE id = ? AND layout_id = ? AND tenant_id = ?',
            [mb_substr(trim($label), 0, 120) ?: null, $versionId, $id, $tid]);
    }

    public static function restore(int $id, int $versionId, int $tid, ?int $uid): void
    {
        $v = db()->first('SELECT * FROM ticket_email_layout_versions WHERE id = ? AND layout_id = ? AND tenant_id = ?', [$versionId, $id, $tid]) ?? throw new RuntimeException('Η έκδοση δεν βρέθηκε.');
        $cur = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        // το όνομα μένει το τρέχον (μπορεί να άλλαξε στο μεταξύ ή να το έχει πάρει άλλο πλαίσιο)
        self::save($tid, $id, (string) $cur['name'], json_decode((string) $v['blocks'], true) ?: [], json_decode((string) $v['theme'], true) ?: [], $uid);
    }

    public static function duplicate(int $id, int $tid, ?int $uid): int
    {
        $l = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        return self::save($tid, null, mb_substr('Αντίγραφο · ' . $l['name'], 0, 120), json_decode((string) $l['blocks'], true) ?: [], json_decode((string) $l['theme'], true) ?: [], $uid,
            ['description' => $l['description'] ?? null, 'category' => $l['category'] ?? null]);
    }

    /** Ορισμός ως προεπιλογής (ή κατάργηση: κανένα πλαίσιο → απλά email όπως πριν) */
    public static function setDefault(int $id, int $tid, bool $on = true): void
    {
        $l = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        if ($on && $l['archived_at']) {
            throw new RuntimeException('Ένα αρχειοθετημένο πλαίσιο δεν γίνεται προεπιλογή· επαναφέρετέ το πρώτα.');
        }
        db()->query('UPDATE ticket_email_layouts SET is_default = 0 WHERE tenant_id = ?', [$tid]);
        if ($on) {
            db()->query('UPDATE ticket_email_layouts SET is_default = 1 WHERE id = ? AND tenant_id = ?', [$id, $tid]);
        }
    }

    public static function delete(int $id, int $tid): void
    {
        $l = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        if ((int) $l['is_default']) {
            throw new RuntimeException('Το προεπιλεγμένο πλαίσιο δεν διαγράφεται· ορίστε πρώτα άλλο ως προεπιλογή ή καταργήστε την.');
        }
        $u = self::usage($tid)[$id] ?? null;
        if ($u && ($u['mailboxes'] || $u['templates'])) {
            throw new RuntimeException('Το πλαίσιο χρησιμοποιείται (' . self::usageText($u) . ') και δεν διαγράφεται· αρχειοθετήστε το ή αλλάξτε πρώτα πλαίσιο εκεί.');
        }
        db()->query('UPDATE ticket_mailboxes SET layout_id = NULL WHERE layout_id = ? AND tenant_id = ?', [$id, $tid]);
        db()->query('DELETE FROM ticket_email_layout_versions WHERE layout_id = ? AND tenant_id = ?', [$id, $tid]);
        db()->query('DELETE FROM ticket_email_layouts WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Αρχειοθέτηση (κρύβεται από τις επιλογές, τα email που ήδη το χρησιμοποιούν συνεχίζουν κανονικά) ή επαναφορά */
    public static function archive(int $id, int $tid, bool $on = true): void
    {
        $l = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        if ($on && (int) $l['is_default']) {
            throw new RuntimeException('Το προεπιλεγμένο πλαίσιο δεν αρχειοθετείται· ορίστε πρώτα άλλο ως προεπιλογή.');
        }
        db()->update('ticket_email_layouts', ['archived_at' => $on ? now() : null], 'id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Πού χρησιμοποιείται κάθε πλαίσιο: layout_id => ['default' => bool, 'mailboxes' => [[id, address]], 'templates' => [[id, name, key]]] */
    public static function usage(int $tid): array
    {
        $out = [];
        foreach (db()->all('SELECT id, is_default FROM ticket_email_layouts WHERE tenant_id = ?', [$tid]) as $r) {
            $out[(int) $r['id']] = ['default' => (bool) $r['is_default'], 'mailboxes' => [], 'templates' => []];
        }
        foreach (db()->all('SELECT id, address, layout_id FROM ticket_mailboxes WHERE tenant_id = ? AND layout_id IS NOT NULL', [$tid]) as $r) {
            if (isset($out[(int) $r['layout_id']])) {
                $out[(int) $r['layout_id']]['mailboxes'][] = ['id' => (int) $r['id'], 'address' => (string) $r['address']];
            }
        }
        foreach (db()->all('SELECT id, name, `key`, layout_id FROM ticket_templates WHERE tenant_id = ? AND layout_id IS NOT NULL ORDER BY name', [$tid]) as $r) {
            if (isset($out[(int) $r['layout_id']])) {
                $ev = Templates::DEFAULTS[$r['key']][0] ?? (string) $r['key'];
                $out[(int) $r['layout_id']]['templates'][] = ['id' => (int) $r['id'], 'name' => $ev . ' · ' . ($r['name'] ?: 'πρότυπο #' . $r['id']), 'key' => (string) $r['key']];
            }
        }
        return $out;
    }

    public static function usageText(array $u): string
    {
        $p = [];
        if (!empty($u['default'])) {
            $p[] = 'προεπιλογή όλων των email';
        }
        if ($u['mailboxes']) {
            $p[] = count($u['mailboxes']) === 1 ? '1 mailbox' : count($u['mailboxes']) . ' mailbox';
        }
        if ($u['templates']) {
            $p[] = count($u['templates']) === 1 ? '1 πρότυπο email' : count($u['templates']) . ' πρότυπα email';
        }
        return implode(', ', $p);
    }

    // ================================================================== brand kit (κοινό σε όλα τα πλαίσια)

    public const KIT = ['brand' => '', 'logo' => '', 'font' => 'system'];

    public static function kit(int $tid): array
    {
        $k = json_decode((string) Setup::get('email_brand', $tid), true);
        $k = is_array($k) ? $k : [];
        return ['brand' => self::color((string) ($k['brand'] ?? '')), 'logo' => self::url((string) ($k['logo'] ?? '')),
            'font' => isset(self::FONTS[$k['font'] ?? '']) && ($k['font'] ?? '') !== 'kit' ? (string) $k['font'] : 'system'];
    }

    public static function setKit(int $tid, array $k): array
    {
        Setup::set('email_brand', (string) json_encode([
            'brand' => self::color((string) ($k['brand'] ?? '')), 'logo' => self::url((string) ($k['logo'] ?? '')),
            'font' => isset(self::FONTS[$k['font'] ?? '']) && ($k['font'] ?? '') !== 'kit' ? (string) $k['font'] : 'system',
        ]), $tid);
        return self::kit($tid);
    }

    /** Βιβλιοθήκη εικόνων: όσες χρησιμοποιούνται ήδη στα πλαίσια (λογότυπα, εικόνες) και στο brand kit */
    public static function images(int $tid): array
    {
        $out = [];
        $add = static function (string $u) use (&$out): void {
            if (preg_match('#^https?://#i', $u) && count($out) < 60) {
                $out[$u] = true;
            }
        };
        $add(self::kit($tid)['logo']);
        foreach (db()->all('SELECT blocks, theme FROM ticket_email_layouts WHERE tenant_id = ? ORDER BY updated_at DESC', [$tid]) as $r) {
            $add((string) ((json_decode((string) $r['theme'], true) ?: [])['logo'] ?? ''));
            foreach (json_decode((string) $r['blocks'], true) ?: [] as $b) {
                $add((string) ($b['src'] ?? ''));
                $add((string) ($b['logo_url'] ?? ''));
            }
        }
        return array_keys($out);
    }

    // ================================================================== αποθηκευμένα τμήματα

    public static function snippets(int $tid): array
    {
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'blocks' => json_decode((string) $r['blocks'], true) ?: [], 'user' => $r['user_name']],
            db()->all('SELECT s.*, u.name AS user_name FROM ticket_email_snippets s LEFT JOIN users u ON u.id = s.created_by WHERE s.tenant_id = ? ORDER BY s.name', [$tid]));
    }

    /** Νέο τμήμα από blocks (χωρίς το block «Μήνυμα», που υπάρχει μία φορά σε κάθε πλαίσιο) */
    public static function saveSnippet(int $tid, string $name, array $blocks, ?int $uid): int
    {
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') {
            throw new RuntimeException('Γράψτε ένα όνομα για το τμήμα.');
        }
        $blocks = array_values(array_filter(self::normalize($blocks, false), static fn ($b) => $b['type'] !== 'content'));
        if (!$blocks) {
            throw new RuntimeException('Το τμήμα δεν έχει blocks.');
        }
        if (db()->value('SELECT COUNT(*) FROM ticket_email_snippets WHERE tenant_id = ?', [$tid]) >= 100) {
            throw new RuntimeException('Έχετε ήδη 100 αποθηκευμένα τμήματα· διαγράψτε κάποιο πρώτα.');
        }
        return (int) db()->insert('ticket_email_snippets', ['tenant_id' => $tid, 'name' => $name, 'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE),
            'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function deleteSnippet(int $id, int $tid): void
    {
        db()->query('DELETE FROM ticket_email_snippets WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    // ================================================================== εξαγωγή / εισαγωγή (μόνο blocks και θέμα)

    public const EXPORT_FORMAT = 'softify.email-layout';

    public static function export(array $l): array
    {
        return ['format' => self::EXPORT_FORMAT, 'version' => 1, 'name' => $l['name'], 'description' => $l['description'] ?? null, 'category' => $l['category'] ?? null,
            'blocks' => self::normalize(json_decode((string) $l['blocks'], true) ?: []), 'theme' => self::normalizeTheme(json_decode((string) $l['theme'], true) ?: []),
            'exported_at' => date('c')];
    }

    /** Εισαγωγή αρχείου JSON· όλα περνούν από την κανονικοποίηση (άγνωστα πεδία αγνοούνται, το HTML καθαρίζεται). */
    public static function import(int $tid, string $json, ?int $uid): int
    {
        if (strlen($json) > 500000) {
            throw new RuntimeException('Το αρχείο είναι πολύ μεγάλο (έως 500 KB).');
        }
        $d = json_decode($json, true);
        if (!is_array($d) || ($d['format'] ?? '') !== self::EXPORT_FORMAT || !is_array($d['blocks'] ?? null)) {
            throw new RuntimeException('Δεν είναι αρχείο πλαισίου email του SoftifyOS.');
        }
        return self::save($tid, null, (string) ($d['name'] ?? 'Εισαγωγή'), $d['blocks'], is_array($d['theme'] ?? null) ? $d['theme'] : [], $uid,
            ['description' => (string) ($d['description'] ?? ''), 'category' => (string) ($d['category'] ?? '')]);
    }

    // ================================================================== κανονικοποίηση

    /** Μόνο γνωστοί τύποι και ιδιότητες· το HTML καθαρίζεται· ακριβώς ένα block «Μήνυμα». */
    public static function normalize(array $blocks, bool $requireContent = true): array
    {
        $out = [];
        $content = false;
        foreach (array_slice(array_values($blocks), 0, 60) as $b) {
            if (!is_array($b) || !isset(self::TYPES[$b['type'] ?? ''])) {
                continue;
            }
            $type = (string) $b['type'];
            if ($type === 'content') {
                if ($content) {
                    continue;
                }
                $content = true;
            }
            $s = static fn (string $k, int $max = 300) => mb_substr(trim(str_replace(["\r", "\n"], ' ', (string) ($b[$k] ?? ''))), 0, $max);
            $n = ['type' => $type];
            switch ($type) {
                case 'header':
                    $n += ['logo' => !empty($b['logo']) ? 1 : 0, 'logo_url' => self::url((string) ($b['logo_url'] ?? '')), 'title' => $s('title', 200), 'subtitle' => $s('subtitle', 300),
                        'align' => ($b['align'] ?? '') === 'center' ? 'center' : 'left', 'style' => in_array($b['style'] ?? '', ['plain', 'brand', 'soft'], true) ? $b['style'] : 'plain'];
                    break;
                case 'text': case 'html': case 'footer':
                    $n['html'] = self::cleanHtml((string) ($b['html'] ?? ''));
                    break;
                case 'button':
                    $n += ['label' => $s('label', 80) ?: 'Άνοιγμα', 'url' => self::url((string) ($b['url'] ?? '')), 'align' => in_array($b['align'] ?? '', ['left', 'center', 'right'], true) ? $b['align'] : 'left',
                        'bg' => self::color((string) ($b['bg'] ?? ''))];
                    break;
                case 'image':
                    $n += ['src' => self::url((string) ($b['src'] ?? '')), 'alt' => $s('alt', 200), 'href' => self::url((string) ($b['href'] ?? '')),
                        'width' => max(40, min(800, (int) ($b['width'] ?? 0) ?: 600)), 'align' => in_array($b['align'] ?? '', ['left', 'center', 'right'], true) ? $b['align'] : 'center'];
                    break;
                case 'columns':
                    $cols = array_slice(array_values(is_array($b['cols'] ?? null) ? $b['cols'] : []), 0, 3);
                    while (count($cols) < 2) {
                        $cols[] = ['html' => ''];
                    }
                    $n['cols'] = array_map(static fn ($c) => ['html' => self::cleanHtml((string) (is_array($c) ? ($c['html'] ?? '') : ''))], $cols);
                    break;
                case 'ticket':
                    $rows = array_values(array_unique(array_filter(array_map('strval', is_array($b['rows'] ?? null) ? $b['rows'] : self::TICKET_ROWS),
                        static fn ($p) => (bool) preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $p))));
                    $n += ['title' => $s('title', 120), 'rows' => array_slice($rows ?: self::TICKET_ROWS, 0, 20)];
                    break;
                case 'divider':
                    $n['color'] = self::color((string) ($b['color'] ?? ''));
                    break;
                case 'spacer':
                    $n['height'] = max(4, min(120, (int) ($b['height'] ?? 24)));
                    break;
                case 'buttons':
                    $items = [];
                    foreach (array_slice(array_values(is_array($b['items'] ?? null) ? $b['items'] : []), 0, 3) as $it) {
                        if (is_array($it)) {
                            $items[] = ['label' => mb_substr(trim((string) ($it['label'] ?? '')), 0, 60) ?: 'Κουμπί', 'url' => self::url((string) ($it['url'] ?? '')),
                                'bg' => self::color((string) ($it['bg'] ?? '')), 'style' => ($it['style'] ?? '') === 'outline' ? 'outline' : 'solid'];
                        }
                    }
                    $n += ['items' => $items ?: [['label' => 'Κουμπί', 'url' => '', 'bg' => '', 'style' => 'solid']],
                        'align' => in_array($b['align'] ?? '', ['left', 'center', 'right'], true) ? $b['align'] : 'left'];
                    break;
                case 'social':
                    $items = [];
                    foreach (array_slice(array_values(is_array($b['items'] ?? null) ? $b['items'] : []), 0, 9) as $it) {
                        if (is_array($it) && isset(self::SOCIAL[$it['net'] ?? ''])) {
                            $items[] = ['net' => (string) $it['net'], 'url' => self::url((string) ($it['url'] ?? ''))];
                        }
                    }
                    $n += ['items' => $items, 'align' => in_array($b['align'] ?? '', ['left', 'center', 'right'], true) ? $b['align'] : 'center',
                        'style' => ($b['style'] ?? '') === 'text' ? 'text' : 'pill'];
                    break;
                case 'csat':
                    $n += ['title' => $s('title', 160), 'style' => in_array($b['style'] ?? '', ['stars', 'emoji', 'numbers'], true) ? $b['style'] : 'stars',
                        'low' => $s('low', 40), 'high' => $s('high', 40), 'align' => ($b['align'] ?? '') === 'left' ? 'left' : 'center'];
                    break;
            }
            // Κοινές ρυθμίσεις εμφάνισης (μόνο όσες έχουν τιμή)
            if (in_array($type, ['text', 'footer'], true) && in_array($b['talign'] ?? '', ['center', 'right'], true)) {
                $n['talign'] = $b['talign'];
            }
            if (isset(self::PADS[$b['pad'] ?? '']) && ($b['pad'] ?? '') !== '') {
                $n['pad'] = (string) $b['pad'];
            }
            if ($c = self::color((string) ($b['box_bg'] ?? ''))) {
                $n['box_bg'] = $c;
            }
            if ($c = self::color((string) ($b['box_bg_dark'] ?? ''))) {
                $n['box_bg_dark'] = $c;
            }
            if (!empty($b['hide_mobile'])) {
                $n['hide_mobile'] = 1;
            }
            if ($type !== 'content' && is_array($b['cond'] ?? null) && isset(self::COND_OPS[$b['cond']['op'] ?? ''])
                && preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', (string) ($b['cond']['path'] ?? ''))) {
                $n['cond'] = ['path' => (string) $b['cond']['path'], 'op' => (string) $b['cond']['op'], 'value' => mb_substr(trim((string) ($b['cond']['value'] ?? '')), 0, 200)];
            }
            $label = mb_substr(trim((string) ($b['label_note'] ?? '')), 0, 60);
            if ($label !== '') {
                $n['label_note'] = $label; // όνομα του block στον builder (δεν εμφανίζεται στο email)
            }
            $out[] = $n;
        }
        if (!$content && $requireContent) {
            // χωρίς block «Μήνυμα» το email θα ήταν άδειο: μπαίνει μετά την κεφαλίδα
            $pos = ($out[0]['type'] ?? '') === 'header' ? 1 : 0;
            array_splice($out, $pos, 0, [['type' => 'content']]);
        }
        return $out;
    }

    public static function normalizeTheme(array $t): array
    {
        $d = self::THEME;
        return [
            'brand' => self::color((string) ($t['brand'] ?? '')), 'bg' => self::color((string) ($t['bg'] ?? '')) ?: $d['bg'],
            'card' => self::color((string) ($t['card'] ?? '')) ?: $d['card'], 'text' => self::color((string) ($t['text'] ?? '')) ?: $d['text'],
            'muted' => self::color((string) ($t['muted'] ?? '')) ?: $d['muted'], 'button_text' => self::color((string) ($t['button_text'] ?? '')) ?: $d['button_text'],
            'font' => isset(self::FONTS[$t['font'] ?? '']) ? (string) $t['font'] : $d['font'], 'size' => max(12, min(18, (int) ($t['size'] ?? $d['size']))),
            'width' => max(480, min(800, (int) ($t['width'] ?? $d['width']))), 'radius' => max(0, min(24, (int) ($t['radius'] ?? $d['radius']))),
            'logo' => self::url((string) ($t['logo'] ?? '')), 'dark' => array_key_exists('dark', $t) ? (!empty($t['dark']) ? 1 : 0) : 1,
        ];
    }

    private static function color(string $c): string
    {
        $c = trim($c);
        return preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtolower($c) : '';
    }

    /** Διεύθυνση: https/http/mailto, σχετική (/...) ή μία μεταβλητή {{...}}· οτιδήποτε άλλο απορρίπτεται */
    private static function url(string $u): string
    {
        $u = trim($u);
        if ($u === '' || mb_strlen($u) > 1000 || preg_match('/[\s<>"\'`]/', $u)) {
            return '';
        }
        if (preg_match('#^(https?://|mailto:|/)#i', $u) || preg_match('/^\{\{\s*[a-z][a-z0-9_]*(\.[a-z0-9_]+)+\s*\}\}$/i', $u)) {
            return $u;
        }
        // Διεύθυνση χωρίς πρωτόκολλο (www.example.gr, example.gr/σελίδα) → https://
        if (preg_match('#^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,}(?:[/?\#].*)?$#i', $u)) {
            return 'https://' . $u;
        }
        return '';
    }

    private static function cleanHtml(string $h): string
    {
        return trim($h) === '' ? '' : HtmlSanitizer::clean($h, 60000);
    }

    // ================================================================== παραγωγή HTML

    /**
     * Το τελικό HTML ενός email: το μήνυμα ($contentHtml, ήδη καθαρό) μέσα στο πλαίσιο.
     * Χωρίς πλαίσιο: το απλό HTML όπως πριν (μήνυμα + υπογραφή).
     */
    public static function wrap(?array $layout, string $contentHtml, VarContext $ctx, string $subject = '', bool $signature = true, ?array &$unknown = null): string
    {
        $sig = $signature ? $ctx->get('reply.signature') ?? '' : '';
        $ctx = $ctx->with(['reply.body' => $contentHtml, 'reply.signature' => $sig, 'reply.subject' => $subject], ['reply.body' => 'html', 'reply.signature' => 'html']);
        if (!$layout) {
            return '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;line-height:1.55;color:#0f172a">' . $contentHtml
                . ($sig !== '' ? '<div style="margin-top:16px;color:#475569">' . $sig . '</div>' : '') . '</div>';
        }
        return self::render(json_decode((string) $layout['blocks'], true) ?: [], json_decode((string) $layout['theme'], true) ?: [], $ctx, $subject, false, $unknown);
    }

    /** HTML email από blocks + θέμα. $dark: προεπισκόπηση σκοτεινού θέματος (όπως το δείχνει ένα πρόγραμμα email). */
    public static function render(array $blocks, array $theme, VarContext $ctx, string $subject = '', bool $dark = false, ?array &$unknown = null): string
    {
        $unknown ??= [];
        $blocks = self::normalize($blocks);
        $th = self::normalizeTheme($theme);
        $kit = self::kit($ctx->tid());
        $brand = $th['brand'] ?: ($kit['brand'] ?: (Branding::validColor($c = Branding::color($ctx->tid())) ? strtolower($c) : '#4f46e5'));
        $font = self::FONTS[$th['font'] === 'kit' ? $kit['font'] : $th['font']][1];
        $th['logo'] = $th['logo'] ?: $kit['logo'];
        $w = $th['width'];
        $hasSig = (bool) array_filter($blocks, static fn ($b) => $b['type'] === 'signature');
        $T = fn (string $s) => Vars::renderText($s, $ctx, $unknown);              // απλό κείμενο με μεταβλητές → ασφαλές HTML
        $H = function (string $h) use ($ctx, &$unknown): string {                 // καθαρό HTML με μεταβλητές
            return HtmlSanitizer::clean(Vars::render($h, $ctx, true, $unknown), 200000);
        };
        $U = function (string $u) use ($ctx, &$unknown): string {                 // URL (μετά τις μεταβλητές: μόνο http/https/mailto)
            $v = trim(Vars::render($u, $ctx, false, $unknown));
            if (str_starts_with($v, '/')) {
                $v = Portal::absolute($v) ?? '';
            }
            return preg_match('#^(https?://|mailto:)[^\s<>"\'`]+$#i', $v) ? $v : '';
        };
        $pad = 'padding:0 32px';
        $rows = '';
        $darkBg = [];
        foreach ($blocks as $bi => $b) {
            if (isset($b['cond']) && !self::condOk($b['cond'], $ctx, $unknown)) {
                continue; // συνθήκη εμφάνισης που δεν ισχύει για αυτό το email
            }
            $row = match ($b['type']) {
                'header' => (function () use ($b, $th, $brand, $ctx, $T, $U, $w): string {
                    $bg = $b['style'] === 'brand' ? $brand : ($b['style'] === 'soft' ? self::mix($brand, 0.9) : '');
                    $fg = $b['style'] === 'brand' ? (Branding::readable($brand) ? '#ffffff' : '#0f172a') : $th['text'];
                    $logo = $b['logo'] ? ($U($b['logo_url'] ?: ($th['logo'] ?: '{{org.logo}}'))) : '';
                    $inner = ($logo !== '' ? '<img src="' . e($logo) . '" alt="' . e((string) $ctx->get('org.name')) . '" height="40" style="display:' . ($b['align'] === 'center' ? 'block;margin:0 auto' : 'block') . ';height:40px;width:auto;max-width:220px;border:0;outline:none">' : '')
                        . ($b['title'] !== '' ? '<div style="font-size:20px;font-weight:700;line-height:1.3;margin-top:' . ($logo !== '' ? '14' : '0') . 'px;color:' . $fg . '"' . ($bg ? '' : ' class="eb-text"') . '>' . $T($b['title']) . '</div>' : '')
                        . ($b['subtitle'] !== '' ? '<div style="font-size:14px;line-height:1.45;margin-top:4px;color:' . $fg . ';opacity:.85"' . ($bg ? '' : ' class="eb-text"') . '>' . $T($b['subtitle']) . '</div>' : '');
                    return $inner === '' ? '' : '<tr><td class="eb-pad" align="' . $b['align'] . '" style="padding:28px 32px ' . ($bg ? '28' : '20') . 'px;text-align:' . $b['align'] . ($bg ? ';background:' . $bg : '') . '">' . $inner . '</td></tr>';
                })(),
                'content' => '<tr><td class="eb-pad eb-text eb-content" style="' . $pad . ';padding-top:24px;padding-bottom:8px;color:' . $th['text'] . '">' . (string) $ctx->get('reply.body')
                    . (!$hasSig && ($s = (string) $ctx->get('reply.signature')) !== '' ? '<div style="margin-top:16px;color:' . $th['muted'] . '" class="eb-muted">' . $s . '</div>' : '') . '</td></tr>',
                'signature' => ($s = (string) $ctx->get('reply.signature')) !== '' ? '<tr><td class="eb-pad eb-muted" style="' . $pad . ';padding-top:4px;padding-bottom:12px;color:' . $th['muted'] . '">' . $s . '</td></tr>' : '',
                'text' => $b['html'] !== '' ? '<tr><td class="eb-pad eb-text" style="' . $pad . ';padding-top:12px;padding-bottom:12px;color:' . $th['text'] . '">' . $H($b['html']) . '</td></tr>' : '',
                'html' => $b['html'] !== '' ? '<tr><td class="eb-pad" style="' . $pad . ';padding-top:12px;padding-bottom:12px">' . $H($b['html']) . '</td></tr>' : '',
                'footer' => $b['html'] !== '' ? '<tr><td class="eb-pad eb-muted eb-footer" style="padding:20px 32px 28px;font-size:12px;line-height:1.5;color:' . $th['muted'] . '">' . $H($b['html']) . '</td></tr>' : '',
                'button' => ($href = $U($b['url'])) !== '' ? '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:12px;padding-bottom:16px;text-align:' . $b['align'] . '">'
                    . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table;border-collapse:separate"><tr><td style="border-radius:8px;background:' . ($b['bg'] ?: $brand) . '">'
                    . '<a href="' . e($href) . '" style="display:inline-block;padding:12px 22px;font-weight:600;font-size:15px;line-height:1.2;color:' . $th['button_text'] . ';text-decoration:none;border-radius:8px">' . $T($b['label']) . '</a>'
                    . '</td></tr></table></td></tr>'
                    : (self::$preview ? '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:12px;padding-bottom:16px;text-align:' . $b['align'] . '">'
                        . '<span style="display:inline-block;padding:10px 20px;font-weight:600;font-size:15px;line-height:1.2;color:' . $th['muted'] . ';border:2px dashed ' . $th['muted'] . ';border-radius:8px">' . $T($b['label']) . '</span>'
                        . '<div style="font-size:12px;margin-top:6px;color:#b45309">⚠ Το κουμπί δεν θα σταλεί: ο σύνδεσμος είναι κενός ή μη έγκυρος' . (str_contains($b['url'], 'portal_link') ? ' (ο σύνδεσμος της πύλης βγαίνει μόνο όταν η πύλη πελατών είναι ενεργή)' : '') . '.</div></td></tr>' : ''),
                'image' => ($src = $U($b['src'])) !== '' ? (function () use ($b, $src, $U, $T, $w, $pad): string {
                    $width = min($b['width'], $w - 64);
                    $img = '<img src="' . e($src) . '" alt="' . e(trim(strip_tags($T($b['alt'])))) . '" width="' . $width . '" style="display:block;width:100%;max-width:' . $width . 'px;height:auto;border:0;margin:' . ($b['align'] === 'center' ? '0 auto' : ($b['align'] === 'right' ? '0 0 0 auto' : '0')) . '">';
                    $href = $U($b['href']);
                    return '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:12px;padding-bottom:12px">' . ($href !== '' ? '<a href="' . e($href) . '">' . $img . '</a>' : $img) . '</td></tr>';
                })() : '',
                'columns' => (function () use ($b, $H, $th, $w): string {
                    $n = count($b['cols']);
                    $cw = (int) floor(($w - 64) / $n);
                    $cells = '';
                    foreach ($b['cols'] as $i => $c) {
                        $cells .= '<td class="eb-col eb-text" width="' . $cw . '" valign="top" style="width:' . $cw . 'px;vertical-align:top;padding:' . ($i ? '0 0 0 12px' : '0 12px 0 0') . ';color:' . $th['text'] . '">' . $H($c['html']) . '</td>';
                    }
                    return '<tr><td class="eb-pad" style="padding:12px 32px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $cells . '</tr></table></td></tr>';
                })(),
                'ticket' => (function () use ($b, $ctx, $th, $T, &$unknown): string {
                    $known = Vars::flat($ctx->tid());
                    $tr = '';
                    foreach ($b['rows'] as $p) {
                        if (!isset($known[$p])) {
                            $unknown[] = $p;
                            continue;
                        }
                        $v = $T('{{' . $p . '}}');
                        if (trim(strip_tags($v)) === '') {
                            continue;
                        }
                        $tr .= '<tr><td class="eb-muted eb-line" style="padding:7px 12px;border-top:1px solid #e2e8f0;color:' . $th['muted'] . ';font-size:13px;width:40%">' . e($known[$p]['label']) . '</td>'
                            . '<td class="eb-text eb-line" style="padding:7px 12px;border-top:1px solid #e2e8f0;color:' . $th['text'] . ';font-size:13px;font-weight:600">' . $v . '</td></tr>';
                    }
                    if ($tr === '') {
                        return '';
                    }
                    return '<tr><td class="eb-pad" style="padding:12px 32px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="eb-cell" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;border-collapse:separate">'
                        . ($b['title'] !== '' ? '<tr><td colspan="2" class="eb-text" style="padding:10px 12px;font-weight:700;font-size:14px;color:' . $th['text'] . '">' . $T($b['title']) . '</td></tr>' : '') . $tr . '</table></td></tr>';
                })(),
                'divider' => '<tr><td class="eb-pad" style="padding:8px 32px"><div class="eb-line" style="border-top:1px solid ' . ($b['color'] ?: '#e2e8f0') . ';height:1px;line-height:1px;font-size:1px">&nbsp;</div></td></tr>',
                'spacer' => '<tr><td style="height:' . $b['height'] . 'px;line-height:' . $b['height'] . 'px;font-size:1px">&nbsp;</td></tr>',
                'buttons' => (function () use ($b, $U, $T, $th, $brand, $pad): string {
                    $cells = '';
                    $ghost = '';
                    foreach ($b['items'] as $i => $it) {
                        $c = $it['bg'] ?: $brand;
                        $href = $U($it['url']);
                        if ($href === '') {
                            $ghost .= '<span style="display:inline-block;margin:0 6px 6px 0;padding:10px 18px;font-weight:600;font-size:14px;color:' . $th['muted'] . ';border:2px dashed ' . $th['muted'] . ';border-radius:8px">' . $T($it['label']) . '</span>';
                            continue;
                        }
                        $solid = $it['style'] === 'solid';
                        $cells .= '<td class="eb-col" style="padding:0 ' . ($i < count($b['items']) - 1 ? '8' : '0') . 'px 8px 0"><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate"><tr>'
                            . '<td style="border-radius:8px;' . ($solid ? 'background:' . $c : 'border:2px solid ' . $c) . '"><a href="' . e($href) . '" style="display:inline-block;padding:' . ($solid ? '12px 20px' : '10px 18px')
                            . ';font-weight:600;font-size:14px;line-height:1.2;color:' . ($solid ? $th['button_text'] : $c) . ';text-decoration:none;border-radius:8px">' . $T($it['label']) . '</a></td></tr></table></td>';
                    }
                    $html = $cells !== '' ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table"><tr>' . $cells . '</tr></table>' : '';
                    if (self::$preview && $ghost !== '') {
                        $html .= '<div>' . $ghost . '<div style="font-size:12px;color:#b45309">⚠ Κουμπιά χωρίς έγκυρο σύνδεσμο δεν θα σταλούν.</div></div>';
                    }
                    return $html === '' ? '' : '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:12px;padding-bottom:8px;text-align:' . $b['align'] . '">' . $html . '</td></tr>';
                })(),
                'social' => (function () use ($b, $U, $th, $brand, $pad): string {
                    $links = [];
                    foreach ($b['items'] as $it) {
                        if (($href = $U($it['url'])) === '') {
                            continue;
                        }
                        [$name, $c] = self::SOCIAL[$it['net']];
                        $links[] = $b['style'] === 'text'
                            ? '<a href="' . e($href) . '" style="color:' . $brand . ';font-weight:600;text-decoration:none">' . e($name) . '</a>'
                            : '<a href="' . e($href) . '" style="display:inline-block;margin:0 3px 6px;padding:6px 12px;border-radius:999px;background:' . $c . ';color:#ffffff;font-size:13px;font-weight:600;line-height:1.2;text-decoration:none">' . e($name) . '</a>';
                    }
                    if (!$links) {
                        return self::$preview ? '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:8px;padding-bottom:8px;font-size:12px;color:#b45309;text-align:' . $b['align'] . '">⚠ Κοινωνικά δίκτυα: προσθέστε τουλάχιστον έναν σύνδεσμο.</td></tr>' : '';
                    }
                    // χωρίς .eb-text: τα χρωματιστά κουμπιά δεν αλλάζουν χρώμα στο σκούρο θέμα
                    return '<tr><td class="eb-pad' . ($b['style'] === 'text' ? ' eb-text' : '') . '" align="' . $b['align'] . '" style="' . $pad . ';padding-top:10px;padding-bottom:10px;text-align:' . $b['align'] . ';font-size:13px;color:' . $th['muted'] . '">'
                        . implode($b['style'] === 'text' ? ' &nbsp;·&nbsp; ' : '', $links) . '</td></tr>';
                })(),
                'csat' => (function () use ($b, $U, $T, $th, $brand, $pad): string {
                    $base = $U('{{csat.link}}');
                    if ($base === '') {
                        return self::$preview ? '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:12px;padding-bottom:12px;text-align:' . $b['align'] . ';font-size:12px;color:#b45309">'
                            . '⚠ Η αξιολόγηση εμφανίζεται μόνο στα email που έχουν σύνδεσμο έρευνας (π.χ. «Επίλυση» με ενεργή έρευνα ικανοποίησης και πύλη).</td></tr>' : '';
                    }
                    $sep = str_contains($base, '?') ? '&' : '?';
                    $emoji = ['😞', '🙁', '😐', '🙂', '😍'];
                    $items = '';
                    for ($i = 1; $i <= 5; $i++) {
                        $href = e($base . $sep . 's=' . $i);
                        $items .= match ($b['style']) {
                            'emoji' => '<a href="' . $href . '" title="' . $i . '/5" style="display:inline-block;margin:0 4px;font-size:30px;line-height:1;text-decoration:none">' . $emoji[$i - 1] . '</a>',
                            'numbers' => '<a href="' . $href . '" title="' . $i . '/5" class="eb-cell" style="display:inline-block;margin:0 3px;width:36px;padding:8px 0;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;color:' . $brand . ';font-weight:700;font-size:15px;text-align:center;text-decoration:none">' . $i . '</a>',
                            default => '<a href="' . $href . '" title="' . $i . '/5" style="display:inline-block;margin:0 2px;font-size:30px;line-height:1;color:#f59e0b;text-decoration:none">★</a>',
                        };
                    }
                    $labels = ($b['low'] !== '' || $b['high'] !== '') ? '<div class="eb-muted" style="font-size:12px;margin-top:6px;color:' . $th['muted'] . '">'
                        . ($b['low'] !== '' ? '1 = ' . $T($b['low']) : '') . ($b['low'] !== '' && $b['high'] !== '' ? ' &nbsp;·&nbsp; ' : '') . ($b['high'] !== '' ? '5 = ' . $T($b['high']) : '') . '</div>' : '';
                    return '<tr><td class="eb-pad" align="' . $b['align'] . '" style="' . $pad . ';padding-top:14px;padding-bottom:14px;text-align:' . $b['align'] . ';color:' . $th['text'] . '">'
                        . ($b['title'] !== '' ? '<div class="eb-text" style="font-weight:700;font-size:15px;margin-bottom:8px;color:' . $th['text'] . '">' . $T($b['title']) . '</div>' : '') . '<div>' . $items . '</div>' . $labels . '</td></tr>';
                })(),
                default => '',
            };
            if ($row === '') {
                continue;
            }
            if (isset($b['talign'])) {
                $row = preg_replace('/^<tr><td /', '<tr><td align="' . $b['talign'] . '" ', $row, 1) ?? $row;
                $row = preg_replace('/^(<tr><td [^>]*style=")/', '$1text-align:' . $b['talign'] . ';', $row, 1) ?? $row;
            }
            // Εμφάνιση του block: φόντο (και σκούρο), επιπλέον κενό, απόκρυψη στο κινητό
            $p = self::PADS[$b['pad'] ?? ''] ?? 0;
            if (isset($b['box_bg']) || isset($b['box_bg_dark']) || $p || !empty($b['hide_mobile'])) {
                $cls = [];
                if (isset($b['box_bg']) || isset($b['box_bg_dark'])) {
                    $dk = $b['box_bg_dark'] ?? '#1f2937';
                    $darkBg[$dk] = true;
                    $cls[] = 'eb-dk-' . substr($dk, 1);
                }
                $row = '<tr' . (!empty($b['hide_mobile']) ? ' class="eb-hm"' : '') . '><td' . ($cls ? ' class="' . implode(' ', $cls) . '"' : '') . ' style="padding:' . $p . 'px 0'
                    . (isset($b['box_bg']) ? ';background:' . $b['box_bg'] : '') . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $row . '</table></td></tr>';
            }
            if (self::$preview) {
                $row = preg_replace('/^<tr/', '<tr data-eb-i="' . $bi . '"', $row, 1) ?? $row; // για επιλογή block με κλικ στην προεπισκόπηση
            }
            $rows .= $row;
        }
        $unknown = array_values(array_unique($unknown));
        $darkCss = '.eb-body,.eb-bg{background:#0b1120!important}.eb-wrap{background:#111827!important;border-color:#1f2937!important}'
            . '.eb-text,.eb-text p,.eb-text li,.eb-text td,.eb-text div,.eb-text span{color:#e5e7eb!important}.eb-muted,.eb-muted p{color:#94a3b8!important}'
            . '.eb-line{border-color:#334155!important}.eb-cell{background:#1f2937!important;border-color:#334155!important}.eb-text a{color:#a5b4fc!important}'
            . implode('', array_map(static fn ($c) => '.eb-dk-' . substr($c, 1) . '{background:' . $c . '!important}', array_keys($darkBg)));
        $css = 'body{margin:0;padding:0;-webkit-text-size-adjust:100%}table{border-collapse:collapse}img{-ms-interpolation-mode:bicubic}'
            . '.eb-content p{margin:0 0 12px}.eb-content blockquote{margin:0 0 12px;padding-left:12px;border-left:3px solid #cbd5e1}.eb-footer p{margin:0}'
            . '.eb-text a{color:' . $brand . '}'
            . '@media (max-width:' . ($w + 20) . 'px){.eb-wrap{width:100%!important;border-radius:0!important}.eb-outer{padding:0!important}.eb-pad{padding-left:20px!important;padding-right:20px!important}'
            . '.eb-col{display:block!important;width:100%!important;padding:0 0 12px!important;box-sizing:border-box}.eb-hm{display:none!important}}'
            . ($th['dark'] ? '@media (prefers-color-scheme:dark){' . $darkCss . '}' : '')
            . ($dark ? $darkCss : '');
        $bgBody = $th['bg'];
        return '<!DOCTYPE html><html lang="el"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . ($th['dark'] ? '<meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">' : '<meta name="color-scheme" content="light">')
            . '<title>' . e($subject) . '</title><style>' . $css . '</style></head>'
            . '<body class="eb-body" style="margin:0;padding:0;background:' . $bgBody . '">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="eb-bg" style="background:' . $bgBody . '"><tr><td align="center" class="eb-outer" style="padding:24px 12px">'
            . '<table role="presentation" width="' . $w . '" cellpadding="0" cellspacing="0" border="0" class="eb-wrap" style="width:' . $w . 'px;max-width:' . $w . 'px;background:' . $th['card'] . ';border-radius:' . $th['radius'] . 'px;overflow:hidden;'
            . 'font-family:' . $font . ';font-size:' . $th['size'] . 'px;line-height:1.6;color:' . $th['text'] . ($th['bg'] === $th['card'] ? '' : ';border:1px solid #e2e8f0') . '">'
            . $rows . '</table></td></tr></table></body></html>';
    }

    /** Ισχύει η συνθήκη εμφάνισης; Συγκρίνεται το κείμενο της μεταβλητής (χωρίς HTML), χωρίς διάκριση πεζών / κεφαλαίων. */
    private static function condOk(array $c, VarContext $ctx, array &$unknown): bool
    {
        $v = trim(html_entity_decode(strip_tags(Vars::renderText('{{' . $c['path'] . '}}', $ctx, $unknown)), ENT_QUOTES, 'UTF-8'));
        $a = mb_strtolower($v);
        $b = mb_strtolower(trim((string) $c['value']));
        return match ($c['op']) {
            'filled' => $v !== '',
            'empty' => $v === '',
            'eq' => $a === $b,
            'neq' => $a !== $b,
            'contains' => $b !== '' && str_contains($a, $b),
            'ncontains' => $b === '' || !str_contains($a, $b),
            default => true,
        };
    }

    // ================================================================== έλεγχοι ποιότητας

    /**
     * Προβλήματα του σχεδίου: [['level' => error|warn|info, 'text' => …, 'block' => δείκτης ή null]].
     * $html: το αποτέλεσμα του render (για το μέγεθος), $unknown: οι άγνωστες μεταβλητές του render.
     */
    public static function issues(array $blocks, array $theme, string $html, array $unknown, int $tid): array
    {
        $blocks = self::normalize($blocks);
        $th = self::normalizeTheme($theme);
        $kit = self::kit($tid);
        $brand = $th['brand'] ?: ($kit['brand'] ?: (Branding::validColor($c = Branding::color($tid)) ? strtolower($c) : '#4f46e5'));
        $out = [];
        foreach (array_values(array_unique($unknown)) as $p) {
            $out[] = ['level' => 'error', 'text' => "Άγνωστη μεταβλητή {{{$p}}}: θα μείνει κενή.", 'block' => self::blockWith($blocks, $p)];
        }
        foreach ($blocks as $i => $b) {
            $name = self::TYPES[$b['type']][0] ?? $b['type'];
            if ($b['type'] === 'image' && $b['src'] !== '' && trim($b['alt']) === '') {
                $out[] = ['level' => 'warn', 'text' => 'Εικόνα χωρίς εναλλακτικό κείμενο (alt): δεν διαβάζεται από αναγνώστες οθόνης και όταν οι εικόνες είναι κλειστές.', 'block' => $i];
            }
            if ($b['type'] === 'image' && $b['src'] === '') {
                $out[] = ['level' => 'warn', 'text' => 'Εικόνα χωρίς διεύθυνση: το block δεν θα εμφανιστεί.', 'block' => $i];
            }
            if ($b['type'] === 'image' && str_starts_with(strtolower($b['src']), 'http://')) {
                $out[] = ['level' => 'warn', 'text' => 'Εικόνα από http (χωρίς https): πολλά προγράμματα email δεν τη δείχνουν.', 'block' => $i];
            }
            if ($b['type'] === 'button' && $b['url'] === '') {
                $out[] = ['level' => 'warn', 'text' => 'Κουμπί χωρίς σύνδεσμο: δεν θα σταλεί.', 'block' => $i];
            }
            if ($b['type'] === 'button' && preg_match('/^(εδώ|πατήστε εδώ|click here|here)$/iu', trim($b['label']))) {
                $out[] = ['level' => 'info', 'text' => 'Το κείμενο «' . $b['label'] . '» δεν λέει πού οδηγεί το κουμπί· προτιμήστε π.χ. «Δείτε το αίτημα».', 'block' => $i];
            }
            if (in_array($b['type'], ['button', 'buttons'], true)) {
                foreach ($b['type'] === 'button' ? [$b] : $b['items'] as $it) {
                    $bg = $it['bg'] ?: $brand;
                    if (($it['style'] ?? 'solid') === 'solid' && self::contrast($bg, $th['button_text']) < 4.5) {
                        $out[] = ['level' => 'warn', 'text' => sprintf('Χαμηλή αντίθεση κειμένου κουμπιού (%.1f:1, χρειάζεται 4.5:1).', self::contrast($bg, $th['button_text'])), 'block' => $i];
                        break;
                    }
                }
            }
            if ($b['type'] === 'social' && !array_filter($b['items'], static fn ($x) => $x['url'] !== '')) {
                $out[] = ['level' => 'warn', 'text' => 'Κοινωνικά δίκτυα χωρίς συνδέσμους: το block δεν θα εμφανιστεί.', 'block' => $i];
            }
            if (isset($b['box_bg']) && self::contrast($b['box_bg'], $th['text']) < 4.5) {
                $out[] = ['level' => 'warn', 'text' => "Χαμηλή αντίθεση κειμένου στο φόντο του block «{$name}».", 'block' => $i];
            }
            if (($b['cond']['op'] ?? '') && in_array($b['cond']['op'], ['eq', 'neq', 'contains', 'ncontains'], true) && $b['cond']['value'] === '') {
                $out[] = ['level' => 'info', 'text' => 'Συνθήκη εμφάνισης χωρίς τιμή σύγκρισης.', 'block' => $i];
            }
        }
        if (self::contrast($th['card'], $th['text']) < 4.5) {
            $out[] = ['level' => 'warn', 'text' => sprintf('Χαμηλή αντίθεση κειμένου με το φόντο της κάρτας (%.1f:1, χρειάζεται 4.5:1).', self::contrast($th['card'], $th['text'])), 'block' => null];
        }
        if (self::contrast($th['card'], $th['muted']) < 3) {
            $out[] = ['level' => 'warn', 'text' => 'Το δευτερεύον κείμενο (υποσέλιδο, υπογραφή) διαβάζεται δύσκολα στο φόντο της κάρτας.', 'block' => null];
        }
        $size = strlen($html);
        if ($size > self::CLIP_BYTES) {
            $out[] = ['level' => 'error', 'text' => sprintf('Το email είναι %d KB: το Gmail «κόβει» μηνύματα πάνω από 102 KB.', (int) ceil($size / 1024)), 'block' => null];
        } elseif ($size > self::CLIP_BYTES * 0.75) {
            $out[] = ['level' => 'info', 'text' => sprintf('Το email είναι %d KB, κοντά στο όριο των 102 KB του Gmail (μαζί με μεγάλες απαντήσεις μπορεί να κοπεί).', (int) ceil($size / 1024)), 'block' => null];
        }
        if (!array_filter($blocks, static fn ($b) => $b['type'] === 'footer')) {
            $out[] = ['level' => 'info', 'text' => 'Χωρίς υποσέλιδο: καλό είναι να φαίνονται τα στοιχεία του οργανισμού.', 'block' => null];
        }
        return $out;
    }

    private static function blockWith(array $blocks, string $path): ?int
    {
        foreach ($blocks as $i => $b) {
            if (str_contains((string) json_encode($b, JSON_UNESCAPED_UNICODE), $path)) {
                return $i;
            }
        }
        return null;
    }

    /** Λόγος αντίθεσης WCAG δύο χρωμάτων #rrggbb */
    public static function contrast(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $c = array_map(static fn ($v) => ($v = hexdec($v) / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, str_split(ltrim($hex, '#'), 2));
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        if (!preg_match('/^#[0-9a-f]{6}$/i', $a) || !preg_match('/^#[0-9a-f]{6}$/i', $b)) {
            return 21.0;
        }
        [$x, $y] = [$lum($a), $lum($b)];
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** Χρώμα προς το λευκό (0..1) */
    private static function mix(string $hex, float $amount): string
    {
        $c = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        return sprintf('#%02x%02x%02x', ...array_map(static fn ($v) => (int) round($v + (255 - $v) * $amount), $c));
    }

    /** Απλό κείμενο ενός email (χωρίς head/style του πλαισίου) */
    public static function toText(string $html): string
    {
        return Tickets::toText((string) preg_replace(['#<head\b.*?</head>#is', '#<style\b.*?</style>#is', '#</td>#i', '#</tr>#i'], ['', '', ' </td>', "</tr>\n"], $html));
    }

    /** Δείγμα για προεπισκόπηση / δοκιμαστική αποστολή */
    public static function sampleContext(int $tid, int $uid, ?int $ticketId = null): array
    {
        $t = ($ticketId ? db()->first('SELECT * FROM tickets WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$ticketId, $tid]) : null) ?: Vars::sample($tid);
        $body = '<p>Καλησπέρα ' . e((string) (trim((string) ($t['requester_name'] ?? '')) ?: 'σας')) . ',</p><p>Ελέγξαμε το θέμα που αναφέρατε και κάναμε τις απαραίτητες ρυθμίσεις. '
            . 'Δοκιμάστε ξανά και ενημερώστε μας αν χρειάζεστε κάτι ακόμη.</p><p>Με εκτίμηση,</p>';
        $ctx = Vars::context($t, ['tid' => $tid, 'agent_id' => $uid, 'message' => ['user_id' => $uid, 'body_html' => $body, 'created_at' => now()],
            'vars' => ['csat.link' => Portal::absolute('/help/survey') ?? '']]);
        return [$t, $ctx, $body];
    }
}

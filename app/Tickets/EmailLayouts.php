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
    ];

    public const THEME = ['brand' => '', 'bg' => '#f1f5f9', 'card' => '#ffffff', 'text' => '#0f172a', 'muted' => '#64748b', 'button_text' => '#ffffff',
        'font' => 'system', 'size' => 15, 'width' => 600, 'radius' => 12, 'logo' => '', 'dark' => 1];

    /** Προεπισκόπηση στον builder: δείχνει και ό,τι δεν θα σταλεί (π.χ. κουμπί χωρίς έγκυρο σύνδεσμο) με επισήμανση */
    public static bool $preview = false;

    public const TICKET_ROWS = ['ticket.number', 'ticket.subject', 'ticket.status', 'ticket.priority', 'ticket.department', 'ticket.created_at'];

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
        ];
    }

    // ================================================================== αποθήκευση

    public static function all(int $tid): array
    {
        return db()->all('SELECT l.*, u.name AS updated_by_name FROM ticket_email_layouts l LEFT JOIN users u ON u.id = l.updated_by WHERE l.tenant_id = ? ORDER BY l.is_default DESC, l.name', [$tid]);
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

    /** Αποθήκευση (νέο ή υπάρχον) με νέα έκδοση στο ιστορικό. Επιστρέφει το id. */
    public static function save(int $tid, ?int $id, string $name, array $blocks, array $theme, ?int $uid): int
    {
        $name = trim($name) !== '' ? mb_substr(trim($name), 0, 120) : 'Πλαίσιο email';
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
                return $id; // χωρίς αλλαγές: καμία νέα έκδοση
            }
            $ver = (int) $cur['version'] + 1;
            db()->update('ticket_email_layouts', ['name' => $name, 'blocks' => $json, 'theme' => $tjson, 'version' => $ver, 'updated_by' => $uid, 'updated_at' => now()], 'id = ?', [$id]);
        } else {
            $ver = 1;
            $id = (int) db()->insert('ticket_email_layouts', ['tenant_id' => $tid, 'name' => $name, 'blocks' => $json, 'theme' => $tjson,
                'is_default' => 0, 'version' => 1, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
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
        return db()->all('SELECT v.id, v.version, v.name, v.created_at, u.name AS user_name FROM ticket_email_layout_versions v LEFT JOIN users u ON u.id = v.user_id
            WHERE v.layout_id = ? AND v.tenant_id = ? ORDER BY v.version DESC', [$id, $tid]);
    }

    /** Επαναφορά έκδοσης: αποθηκεύεται ως νέα έκδοση (το ιστορικό δεν χάνεται) */
    public static function restore(int $id, int $versionId, int $tid, ?int $uid): void
    {
        $v = db()->first('SELECT * FROM ticket_email_layout_versions WHERE id = ? AND layout_id = ? AND tenant_id = ?', [$versionId, $id, $tid]) ?? throw new RuntimeException('Η έκδοση δεν βρέθηκε.');
        self::save($tid, $id, (string) $v['name'], json_decode((string) $v['blocks'], true) ?: [], json_decode((string) $v['theme'], true) ?: [], $uid);
    }

    public static function duplicate(int $id, int $tid, ?int $uid): int
    {
        $l = self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
        return self::save($tid, null, mb_substr('Αντίγραφο · ' . $l['name'], 0, 120), json_decode((string) $l['blocks'], true) ?: [], json_decode((string) $l['theme'], true) ?: [], $uid);
    }

    /** Ορισμός ως προεπιλογής (ή κατάργηση: κανένα πλαίσιο → απλά email όπως πριν) */
    public static function setDefault(int $id, int $tid, bool $on = true): void
    {
        self::find($id, $tid) ?? throw new RuntimeException('Το πλαίσιο δεν βρέθηκε.');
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
        db()->query('UPDATE ticket_mailboxes SET layout_id = NULL WHERE layout_id = ? AND tenant_id = ?', [$id, $tid]);
        db()->query('DELETE FROM ticket_email_layout_versions WHERE layout_id = ? AND tenant_id = ?', [$id, $tid]);
        db()->query('DELETE FROM ticket_email_layouts WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    // ================================================================== κανονικοποίηση

    /** Μόνο γνωστοί τύποι και ιδιότητες· το HTML καθαρίζεται· ακριβώς ένα block «Μήνυμα». */
    public static function normalize(array $blocks): array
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
            }
            $out[] = $n;
        }
        if (!$content) {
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
        $brand = $th['brand'] ?: (Branding::validColor($c = Branding::color($ctx->tid())) ? strtolower($c) : '#4f46e5');
        $font = self::FONTS[$th['font']][1];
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
        foreach ($blocks as $b) {
            $rows .= match ($b['type']) {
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
                default => '',
            };
        }
        $unknown = array_values(array_unique($unknown));
        $darkCss = '.eb-body,.eb-bg{background:#0b1120!important}.eb-wrap{background:#111827!important;border-color:#1f2937!important}'
            . '.eb-text,.eb-text p,.eb-text li,.eb-text td,.eb-text div,.eb-text span{color:#e5e7eb!important}.eb-muted,.eb-muted p{color:#94a3b8!important}'
            . '.eb-line{border-color:#334155!important}.eb-cell{background:#1f2937!important;border-color:#334155!important}.eb-text a{color:#a5b4fc!important}';
        $css = 'body{margin:0;padding:0;-webkit-text-size-adjust:100%}table{border-collapse:collapse}img{-ms-interpolation-mode:bicubic}'
            . '.eb-content p{margin:0 0 12px}.eb-content blockquote{margin:0 0 12px;padding-left:12px;border-left:3px solid #cbd5e1}.eb-footer p{margin:0}'
            . '.eb-text a{color:' . $brand . '}'
            . '@media (max-width:' . ($w + 20) . 'px){.eb-wrap{width:100%!important;border-radius:0!important}.eb-outer{padding:0!important}.eb-pad{padding-left:20px!important;padding-right:20px!important}'
            . '.eb-col{display:block!important;width:100%!important;padding:0 0 12px!important;box-sizing:border-box}}'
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
    public static function sampleContext(int $tid, int $uid): array
    {
        $t = Vars::sample($tid);
        $body = '<p>Καλησπέρα ' . e((string) (trim((string) ($t['requester_name'] ?? '')) ?: 'σας')) . ',</p><p>Ελέγξαμε το θέμα που αναφέρατε και κάναμε τις απαραίτητες ρυθμίσεις. '
            . 'Δοκιμάστε ξανά και ενημερώστε μας αν χρειάζεστε κάτι ακόμη.</p><p>Με εκτίμηση,</p>';
        $ctx = Vars::context($t, ['tid' => $tid, 'agent_id' => $uid, 'message' => ['user_id' => $uid, 'body_html' => $body, 'created_at' => now()],
            'vars' => ['csat.link' => Portal::absolute('/help/survey') ?? '']]);
        return [$t, $ctx, $body];
    }
}

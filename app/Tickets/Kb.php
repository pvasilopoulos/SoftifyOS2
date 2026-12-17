<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;
use App\Crm\HtmlSanitizer;

/**
 * Γνωσιακή βάση: κατηγορίες και άρθρα με ορατότητα public (όλοι), portal (συνδεδεμένοι πελάτες), internal (μόνο η ομάδα).
 * Το περιεχόμενο των άρθρων περνά πάντα από το HtmlSanitizer (χωρίς scripts, iframes, φόρμες, on* attributes).
 */
final class Kb
{
    public const VISIBILITY = ['public' => 'Δημόσιο', 'portal' => 'Πελάτες πύλης', 'internal' => 'Μόνο η ομάδα'];
    public const STATUSES = ['draft' => 'Πρόχειρο', 'published' => 'Δημοσιευμένο', 'archived' => 'Αρχειοθετημένο'];
    public const MAX_HTML = 200000;

    /** Επίπεδα ορατότητας ανά κοινό: public ⊂ portal ⊂ staff */
    public static function levels(string $audience): array
    {
        return match ($audience) {
            'staff' => ['public', 'portal', 'internal'],
            'portal' => ['public', 'portal'],
            default => ['public'],
        };
    }

    /** Συνθήκη SQL για άρθρα (a) με προαιρετική κατηγορία (c) που βλέπει το κοινό. Το staff βλέπει και πρόχειρα. */
    public static function visibleSql(string $audience, int $tid, string $a = 'a', string $c = 'c'): array
    {
        $lv = self::levels($audience);
        $in = implode(',', array_fill(0, count($lv), '?'));
        $sql = "$a.tenant_id = ? AND $a.deleted_at IS NULL AND $a.visibility IN ($in) AND ($a.category_id IS NULL OR $c.visibility IN ($in))";
        if ($audience !== 'staff') {
            $sql .= " AND $a.status = 'published'";
        }
        return [$sql, array_merge([$tid], $lv, $lv)];
    }

    public static function categories(int $tid, string $audience = 'staff'): array
    {
        $lv = self::levels($audience);
        [$vs, $vp] = self::visibleSql($audience, $tid);
        $rows = db()->all('SELECT k.*, (SELECT COUNT(*) FROM kb_articles a LEFT JOIN kb_categories c ON c.id = a.category_id WHERE a.category_id = k.id AND ' . $vs . ') AS articles
            FROM kb_categories k WHERE k.tenant_id = ? AND k.visibility IN (' . implode(',', array_fill(0, count($lv), '?')) . ') ORDER BY k.sort, k.name',
            array_merge($vp, [$tid], $lv));
        return array_map(static fn ($r) => $r + ['articles' => 0], $rows);
    }

    public static function category(int $id, int $tid): ?array
    {
        return db()->first('SELECT * FROM kb_categories WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Άρθρο ορατό στο κοινό (με slug ή id) */
    public static function article(string|int $key, int $tid, string $audience): ?array
    {
        [$vs, $vp] = self::visibleSql($audience, $tid);
        $by = is_int($key) ? 'a.id = ?' : 'a.slug = ?';
        return db()->first("SELECT a.*, c.name AS category_name FROM kb_articles a LEFT JOIN kb_categories c ON c.id = a.category_id WHERE $by AND $vs", array_merge([$key], $vp));
    }

    /**
     * Αναζήτηση με βαθμολογία (τίτλος > λέξεις-κλειδιά > κείμενο). Η σύγκριση της βάσης αγνοεί τόνους και πεζά/κεφαλαία.
     */
    public static function search(int $tid, string $query, string $audience, int $limit = 20, ?int $category = null): array
    {
        [$vs, $vp] = self::visibleSql($audience, $tid);
        $words = Ai::keywords($query);
        if (!$words && mb_strlen(trim($query)) >= 2) {
            $words = [mb_strtolower(trim($query))];
        }
        $where = $vs . ($category ? ' AND a.category_id = ' . $category : '');
        if (!$words) {
            return db()->all("SELECT a.id, a.title, a.slug, a.excerpt, a.category_id, a.status, a.visibility, a.views, a.updated_at, c.name AS category_name FROM kb_articles a
                LEFT JOIN kb_categories c ON c.id = a.category_id WHERE $where ORDER BY a.pinned DESC, a.views DESC, a.id DESC LIMIT " . max(1, $limit), $vp);
        }
        $score = [];
        $params = [];
        foreach ($words as $w) {
            $like = '%' . addcslashes($w, '%_\\') . '%';
            $score[] = "(a.title LIKE ?) * 5 + (COALESCE(a.keywords, '') LIKE ?) * 3 + (COALESCE(a.excerpt, '') LIKE ?) * 2 + (a.body_text LIKE ?)";
            array_push($params, $like, $like, $like, $like);
        }
        return db()->all('SELECT a.id, a.title, a.slug, a.excerpt, a.category_id, a.status, a.visibility, a.views, a.updated_at, c.name AS category_name, (' . implode(' + ', $score) . ") AS score
            FROM kb_articles a LEFT JOIN kb_categories c ON c.id = a.category_id WHERE $where HAVING score > 0 ORDER BY score DESC, a.pinned DESC, a.views DESC LIMIT " . max(1, $limit),
            array_merge($params, $vp));
    }

    /** Δημοφιλή / καρφιτσωμένα άρθρα για την αρχική της πύλης */
    public static function popular(int $tid, string $audience, int $limit = 6): array
    {
        [$vs, $vp] = self::visibleSql($audience, $tid);
        return db()->all("SELECT a.id, a.title, a.slug, a.excerpt, a.category_id, c.name AS category_name FROM kb_articles a LEFT JOIN kb_categories c ON c.id = a.category_id
            WHERE $vs ORDER BY a.pinned DESC, a.views DESC, a.published_at DESC LIMIT " . max(1, $limit), $vp);
    }

    // ================================================================== αποθήκευση

    /** Καθαρό HTML άρθρου (allowlist) */
    public static function cleanHtml(string $html): string
    {
        return HtmlSanitizer::clean($html, self::MAX_HTML);
    }

    public static function toText(string $html): string
    {
        $t = preg_replace('#<(br|/p|/h[1-6]|/li|/tr|/div|/blockquote|/pre)[^>]*>#i', "\n", $html);
        return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * Δημιουργία / ενημέρωση άρθρου. $d: title, category_id, body_html, excerpt, keywords, status, visibility, pinned, slug
     */
    public static function save(array $d, ?array $existing, int $uid, ?int $tid = null): int
    {
        $tid ??= (int) Tenant::id();
        $html = self::cleanHtml((string) ($d['body_html'] ?? ''));
        $text = self::toText($html);
        $title = mb_substr(trim((string) $d['title']), 0, 200);
        $status = isset(self::STATUSES[$d['status'] ?? '']) ? $d['status'] : 'draft';
        $cat = !empty($d['category_id']) && self::category((int) $d['category_id'], $tid) ? (int) $d['category_id'] : null;
        $excerpt = trim((string) ($d['excerpt'] ?? ''));
        if ($excerpt === '') {
            $excerpt = mb_substr((string) preg_replace('/\s+/u', ' ', $text), 0, 220);
        }
        $row = [
            'category_id' => $cat,
            'title'       => $title,
            'slug'        => self::uniqueSlug(trim((string) ($d['slug'] ?? '')) !== '' ? (string) $d['slug'] : $title, $tid, $existing ? (int) $existing['id'] : null),
            'excerpt'     => mb_substr($excerpt, 0, 300),
            'body_html'   => $html,
            'body_text'   => $text,
            'keywords'    => mb_substr(trim((string) ($d['keywords'] ?? '')), 0, 255) ?: null,
            'status'      => $status,
            'visibility'  => isset(self::VISIBILITY[$d['visibility'] ?? '']) ? $d['visibility'] : 'public',
            'pinned'      => !empty($d['pinned']) ? 1 : 0,
            'updated_by'  => $uid,
            'updated_at'  => now(),
        ];
        if ($status === 'published' && (!$existing || !$existing['published_at'])) {
            $row['published_at'] = now();
        }
        if ($existing) {
            db()->update('kb_articles', $row, 'id = ? AND tenant_id = ?', [$existing['id'], $tid]);
            return (int) $existing['id'];
        }
        return db()->insert('kb_articles', $row + ['tenant_id' => $tid, 'author_id' => $uid, 'created_at' => now()]);
    }

    /** Slug με λατινικούς χαρακτήρες (ελληνικά → greeklish), μοναδικό στον οργανισμό */
    public static function uniqueSlug(string $text, int $tid, ?int $exceptId = null): string
    {
        $map = ['α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i', 'θ' => 'th', 'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n',
            'ξ' => 'x', 'ο' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o',
            'ά' => 'a', 'έ' => 'e', 'ή' => 'i', 'ί' => 'i', 'ό' => 'o', 'ύ' => 'y', 'ώ' => 'o', 'ϊ' => 'i', 'ϋ' => 'y', 'ΐ' => 'i', 'ΰ' => 'y'];
        $s = strtr(mb_strtolower($text), ['ου' => 'ou', 'ού' => 'ou', 'αι' => 'ai', 'ει' => 'ei', 'οι' => 'oi', 'μπ' => 'b', 'ντ' => 'nt']);
        $s = strtr($s, $map);
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        $s = substr($s !== '' ? $s : 'arthro', 0, 80);
        $slug = $s;
        for ($i = 2; db()->value('SELECT 1 FROM kb_articles WHERE tenant_id = ? AND slug = ?' . ($exceptId ? ' AND id <> ' . $exceptId : ''), [$tid, $slug]); $i++) {
            $slug = $s . '-' . $i;
        }
        return $slug;
    }

    /** Προβολή άρθρου (μία ανά συνεδρία και άρθρο) */
    public static function viewed(array $a): void
    {
        $key = 'kb_seen';
        $seen = (array) ($_SESSION[$key] ?? []);
        if (!in_array((int) $a['id'], $seen, true)) {
            db()->query('UPDATE kb_articles SET views = views + 1 WHERE id = ?', [$a['id']]);
            $_SESSION[$key] = array_slice(array_merge($seen, [(int) $a['id']]), -200);
        }
    }

    /** «Σας βοήθησε;» (μία ψήφος ανά συνεδρία και άρθρο· αλλαγή ψήφου μετακινεί τη μέτρηση) */
    public static function vote(array $a, bool $helpful): void
    {
        $votes = (array) ($_SESSION['kb_votes'] ?? []);
        $prev = $votes[(int) $a['id']] ?? null;
        $now = $helpful ? 'y' : 'n';
        if ($prev === $now) {
            return;
        }
        if ($prev !== null) {
            db()->query('UPDATE kb_articles SET ' . ($prev === 'y' ? 'helpful_yes = GREATEST(helpful_yes - 1, 0)' : 'helpful_no = GREATEST(helpful_no - 1, 0)') . ' WHERE id = ?', [$a['id']]);
        }
        db()->query('UPDATE kb_articles SET ' . ($helpful ? 'helpful_yes = helpful_yes + 1' : 'helpful_no = helpful_no + 1') . ' WHERE id = ?', [$a['id']]);
        $votes[(int) $a['id']] = $now;
        $_SESSION['kb_votes'] = array_slice($votes, -200, null, true);
    }

    public static function myVote(int $id): ?string
    {
        return $_SESSION['kb_votes'][$id] ?? null;
    }

    /** Σχετικά άρθρα (ίδια κατηγορία, κοινές λέξεις στον τίτλο) */
    public static function related(array $a, string $audience, int $limit = 5): array
    {
        $out = [];
        foreach (self::search((int) $a['tenant_id'], (string) $a['title'] . ' ' . (string) $a['keywords'], $audience, $limit + 1) as $r) {
            if ((int) $r['id'] !== (int) $a['id']) {
                $out[] = $r;
            }
        }
        if (count($out) < $limit && $a['category_id']) {
            [$vs, $vp] = self::visibleSql($audience, (int) $a['tenant_id']);
            $have = array_merge([(int) $a['id']], array_map('intval', array_column($out, 'id')));
            foreach (db()->all("SELECT a.id, a.title, a.slug, a.excerpt FROM kb_articles a LEFT JOIN kb_categories c ON c.id = a.category_id
                WHERE $vs AND a.category_id = ? AND a.id NOT IN (" . implode(',', $have) . ') ORDER BY a.views DESC LIMIT ' . ($limit - count($out)), array_merge($vp, [$a['category_id']])) as $r) {
                $out[] = $r;
            }
        }
        return array_slice($out, 0, $limit);
    }
}

<?php
declare(strict_types=1);

namespace App\Crm;

/**
 * Καθάρισμα HTML για τις ενότητες «HTML» των διατάξεων σελίδας.
 *
 * Λίστα επιτρεπόμενων (allowlist): μένουν μόνο γνωστά στοιχεία μορφοποίησης, πίνακες, εικόνες και σύνδεσμοι.
 * Αφαιρούνται scripts, iframes, φόρμες, SVG, χειριστές συμβάντων (on*), επικίνδυνα URLs και
 * επικίνδυνα CSS (url(), expression, position:fixed κ.λπ.). Το ίδιο κάνει και ο browser πριν την εμφάνιση
 * (public/assets/js/modules/35-record-layouts.js → cleanHtml), ώστε να ισχύει και για εισαγόμενες διατάξεις.
 */
final class HtmlSanitizer
{
    public const MAX = 20000;

    /** στοιχείο => επιπλέον επιτρεπόμενα attributes (πέρα από class, style, title) */
    private const TAGS = [
        'div' => [], 'span' => [], 'p' => [], 'br' => [], 'hr' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [],
        'u' => [], 's' => [], 'small' => [], 'mark' => [], 'sub' => [], 'sup' => [], 'abbr' => [], 'time' => ['datetime'],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [], 'dl' => [], 'dt' => [], 'dd' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'caption' => [],
        'th' => ['colspan', 'rowspan', 'align', 'width'], 'td' => ['colspan', 'rowspan', 'align', 'width'],
        'a' => ['href', 'target'], 'img' => ['src', 'alt', 'width', 'height'],
        'blockquote' => [], 'pre' => [], 'code' => [], 'figure' => [], 'figcaption' => [],
        'section' => [], 'header' => [], 'footer' => [], 'article' => [], 'details' => ['open'], 'summary' => [],
    ];
    /** στοιχεία που αφαιρούνται μαζί με το περιεχόμενό τους (τα υπόλοιπα άγνωστα «ξετυλίγονται») */
    private const DROP = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button',
        'textarea', 'select', 'option', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'head', 'title', 'audio', 'video', 'source', 'canvas', 'dialog'];
    private const VAR = '\{\{\{?\s*[a-z0-9_.]+\s*\}?\}\}';

    public static function clean(string $html, int $max = self::MAX): string
    {
        $html = mb_substr($html, 0, $max);
        if (trim($html) === '') {
            return '';
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><!DOCTYPE html><html><body><div id="__rl_root">' . $html . '</div></body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('__rl_root');
        if (!$root) {
            return '';
        }
        self::walk($root);
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $n) {
            $out .= $doc->saveHTML($n);
        }
        // το saveHTML κωδικοποιεί τα {{…}} μέσα σε href/src· τα επαναφέρουμε
        $out = preg_replace_callback('~%7B%7B(%7B)?(?:%20)*([a-z0-9_.]+)(?:%20)*(%7D)?%7D%7D~i', static fn ($m) => '{{' . ($m[1] ? '{' : '') . $m[2] . (!empty($m[3]) ? '}' : '') . '}}', $out);
        return trim($out);
    }

    private static function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMText) {
                continue;
            }
            if (!$child instanceof \DOMElement) {
                $node->removeChild($child); // σχόλια, CDATA, processing instructions
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }
            if (!isset(self::TAGS[$tag])) {
                self::walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            self::attrs($child, $tag);
            self::walk($child);
        }
    }

    private static function attrs(\DOMElement $el, string $tag): void
    {
        $allowed = array_merge(['class', 'style', 'title'], self::TAGS[$tag]);
        foreach (iterator_to_array($el->attributes) as $a) {
            $name = strtolower($a->name);
            $val = $a->value;
            $keep = in_array($name, $allowed, true);
            if ($keep && $name === 'style') {
                $val = self::style($val);
                $keep = $val !== '';
            } elseif ($keep && $name === 'href') {
                $keep = self::url($val, false);
            } elseif ($keep && $name === 'src') {
                $keep = self::url($val, true);
            } elseif ($keep && $name === 'target') {
                $val = '_blank';
            } elseif ($keep && in_array($name, ['colspan', 'rowspan', 'start', 'width', 'height'], true)) {
                $keep = (bool) preg_match('~^\d{1,4}%?$~', trim($val));
            } elseif ($keep && $name === 'align') {
                $keep = in_array(strtolower($val), ['left', 'right', 'center'], true);
            } elseif ($keep && $name === 'class') {
                $val = trim(preg_replace('~[^a-zA-Z0-9_\- ]~', '', $val));
                $keep = $val !== '';
            }
            $el->removeAttribute($a->name);
            if ($keep) {
                $el->setAttribute($name, mb_substr($val, 0, 2000));
            }
        }
        if ($tag === 'a' && $el->getAttribute('target') === '_blank') {
            $el->setAttribute('rel', 'noopener noreferrer');
        }
    }

    /** http(s), εσωτερικές διαδρομές, mailto/tel, άγκυρες· για εικόνες και data:image. Μεταβλητές {{…}} επιτρέπονται (ελέγχονται ξανά στον browser) */
    public static function url(string $u, bool $image): bool
    {
        $u = trim($u);
        if ($u === '') {
            return false;
        }
        if (!$image && preg_match('~^tel:[0-9+()\-\s]+$~i', $u)) {
            return true;
        }
        if (preg_match('~^' . self::VAR . '~i', $u)) {
            return true; // μεταβλητή: ο browser ελέγχει ξανά το URL μετά την αντικατάσταση
        }
        if (preg_match('~[\x00-\x20<>"\'\\\\]~', $u)) {
            return false;
        }
        if (preg_match('~^(https?://[^\s<>"]+|/(?!/)[^\s<>"]*)$~i', $u)) {
            return true;
        }
        if ($image) {
            return (bool) preg_match('~^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=]+$~i', $u);
        }
        return (bool) preg_match('~^(mailto:[^\s<>"]+|#[a-z0-9_\-]*)$~i', $u);
    }

    /** κρατά μόνο ασφαλείς δηλώσεις CSS */
    public static function style(string $css): string
    {
        $out = [];
        foreach (explode(';', $css) as $decl) {
            if (!str_contains($decl, ':')) {
                continue;
            }
            [$p, $v] = array_map('trim', explode(':', $decl, 2));
            $p = strtolower($p);
            if (!preg_match('~^-?[a-z][a-z\-]{0,40}$~', $p) || $v === '' || mb_strlen($v) > 300) {
                continue;
            }
            if (preg_match('~(url\s*\(|expression|javascript|vbscript|@import|behavior|binding|\\\\|<|>|/\*)~i', $v)) {
                continue;
            }
            if ($p === 'position' && !in_array(strtolower($v), ['relative', 'static', 'sticky'], true)) {
                continue;
            }
            if (in_array($p, ['behavior', '-moz-binding', 'content'], true)) {
                continue;
            }
            $out[] = $p . ': ' . $v;
        }
        return implode('; ', $out);
    }
}

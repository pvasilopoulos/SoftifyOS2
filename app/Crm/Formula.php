<?php
declare(strict_types=1);

namespace App\Crm;

use RuntimeException;

/**
 * Τιμές για «Ενημέρωση πεδίου» σε αυτοματισμούς και κουμπιά.
 *
 *  - Απλό κείμενο με μεταβλητές:  «{name} – {today}»  ή  «{{co.name}}»
 *  - Τύπος (ξεκινά με =):          =round({amount} * 1.24, 2)
 *                                   =add_days(today(), 30)
 *                                   =if({amount} > 1000, "VIP", "Κανονικός")
 *
 * Μικρή, κλειστή γλώσσα: αριθμοί, "κείμενο", μεταβλητές, + - * / %, & (ένωση κειμένου),
 * συγκρίσεις (= != <> < <= > >=), and/or/not και οι συναρτήσεις του FUNCS.
 * Δεν εκτελεί PHP ούτε κώδικα· οι μεταβλητές μπαίνουν ως τιμές, όχι ως κείμενο του τύπου.
 */
final class Formula
{
    public const FUNCS = [
        'today'        => 'today() → σημερινή ημερομηνία',
        'now'          => 'now() → τώρα (ημερομηνία και ώρα)',
        'add_days'     => 'add_days(ημερομηνία, ημέρες)',
        'add_months'   => 'add_months(ημερομηνία, μήνες)',
        'days_between' => 'days_between(από, έως) → ημέρες',
        'format_date'  => 'format_date(ημερομηνία) → 31/12/2026',
        'round'        => 'round(αριθμός, δεκαδικά)',
        'floor'        => 'floor(αριθμός)',
        'ceil'         => 'ceil(αριθμός)',
        'abs'          => 'abs(αριθμός)',
        'min'          => 'min(α, β, …)',
        'max'          => 'max(α, β, …)',
        'if'           => 'if(συνθήκη, τότε, αλλιώς)',
        'coalesce'     => 'coalesce(α, β, …) → η πρώτη μη κενή τιμή',
        'concat'       => 'concat(α, β, …)',
        'upper'        => 'upper(κείμενο)',
        'lower'        => 'lower(κείμενο)',
        'trim'         => 'trim(κείμενο)',
        'len'          => 'len(κείμενο)',
        'left'         => 'left(κείμενο, πλήθος)',
        'right'        => 'right(κείμενο, πλήθος)',
        'replace'      => 'replace(κείμενο, από, σε)',
        'contains'     => 'contains(κείμενο, κομμάτι) → ναι/όχι',
        'empty'        => 'empty(τιμή) → ναι/όχι',
    ];

    private const MAX_LEN = 1000;
    private const MAX_DEPTH = 40;

    private array $tok = [];
    private int $pos = 0;
    private int $depth = 0;
    /** @var callable(string): ?string */
    private $resolve;

    private function __construct(callable $resolve)
    {
        $this->resolve = $resolve;
    }

    /**
     * Τιμή ενός πεδίου: τύπος αν ξεκινά με «=», αλλιώς κείμενο με μεταβλητές.
     * @param array<string, mixed> $vars
     */
    public static function value(string $text, array $vars): string
    {
        $resolve = static fn (string $k): ?string => array_key_exists($k, $vars) && (is_scalar($vars[$k]) || $vars[$k] === null) ? (string) $vars[$k] : null;
        $t = ltrim($text);
        if (str_starts_with($t, '=')) {
            return self::evaluate(substr($t, 1), $resolve);
        }
        return self::template($text, $resolve);
    }

    public static function isFormula(string $text): bool
    {
        return str_starts_with(ltrim($text), '=');
    }

    /** Έλεγχος σύνταξης κατά την αποθήκευση: null = εντάξει, αλλιώς μήνυμα */
    public static function syntaxError(string $text): ?string
    {
        if (!self::isFormula($text)) {
            return null;
        }
        try {
            self::evaluate(substr(ltrim($text), 1), static fn () => '');
            return null;
        } catch (RuntimeException $e) {
            return str_contains($e->getMessage(), 'διαίρεση με το μηδέν') ? null : $e->getMessage();
        }
    }

    /** {x} και {{x}} → τιμή */
    public static function template(string $text, callable $resolve): string
    {
        return (string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}|\{([\w.]+)\}/u', static function ($m) use ($resolve) {
            $k = ($m[1] ?? '') !== '' ? $m[1] : $m[2];
            return (string) ($resolve($k) ?? '');
        }, $text);
    }

    public static function evaluate(string $expr, callable $resolve): string
    {
        if (mb_strlen($expr) > self::MAX_LEN) {
            throw new RuntimeException('Ο τύπος είναι πολύ μεγάλος.');
        }
        $f = new self($resolve);
        $f->tok = self::tokenize($expr);
        if (!$f->tok) {
            throw new RuntimeException('Ο τύπος είναι κενός.');
        }
        $v = $f->expr();
        if ($f->pos < count($f->tok)) {
            throw new RuntimeException('Μη αναμενόμενο «' . $f->tok[$f->pos][1] . '» στον τύπο.');
        }
        return self::str($v);
    }

    // ------------------------------------------------------------------ λεκτική ανάλυση

    private static function tokenize(string $s): array
    {
        $out = [];
        $re = '/\G\s*(?:(\d+(?:\.\d+)?)|"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'|\{\{\s*([\w.]+)\s*\}\}|\{([\w.]+)\}|([A-Za-z_]\w*)|(<=|>=|!=|<>|==|[-+*\/%&(),<>=!]))/u';
        $pos = 0;
        $len = strlen($s);
        while ($pos < $len) {
            if (trim(substr($s, $pos)) === '') {
                break;
            }
            if (!preg_match($re, $s, $m, 0, $pos)) {
                throw new RuntimeException('Μη έγκυρος χαρακτήρας στον τύπο: «' . mb_substr(ltrim(substr($s, $pos)), 0, 10) . '».');
            }
            $pos += strlen($m[0]);
            if (($m[1] ?? '') !== '') {
                $out[] = ['num', (float) $m[1]];
            } elseif (isset($m[2]) && $m[2] !== '' || (isset($m[2]) && str_starts_with(ltrim($m[0]), '"'))) {
                $out[] = ['str', stripcslashes($m[2])];
            } elseif (isset($m[3]) && ($m[3] !== '' || str_starts_with(ltrim($m[0]), "'"))) {
                $out[] = ['str', stripcslashes($m[3])];
            } elseif (($m[4] ?? '') !== '' || ($m[5] ?? '') !== '') {
                $out[] = ['var', ($m[4] ?? '') !== '' ? $m[4] : $m[5]];
            } elseif (($m[6] ?? '') !== '') {
                $w = strtolower($m[6]);
                $out[] = in_array($w, ['and', 'or', 'not', 'true', 'false'], true) ? ['kw', $w] : ['id', $w];
            } else {
                $out[] = ['op', $m[7]];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ συντακτική ανάλυση & υπολογισμός

    private function peek(string $type, ?string $val = null): bool
    {
        $t = $this->tok[$this->pos] ?? null;
        return $t && $t[0] === $type && ($val === null || $t[1] === $val);
    }

    private function eat(string $type, ?string $val = null): bool
    {
        if ($this->peek($type, $val)) {
            $this->pos++;
            return true;
        }
        return false;
    }

    private function expect(string $val): void
    {
        if (!$this->eat('op', $val)) {
            throw new RuntimeException("Λείπει «{$val}» στον τύπο.");
        }
    }

    private function expr(): mixed
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw new RuntimeException('Ο τύπος έχει πάρα πολλά επίπεδα.');
        }
        $v = $this->orExpr();
        $this->depth--;
        return $v;
    }

    private function orExpr(): mixed
    {
        $v = $this->andExpr();
        while ($this->eat('kw', 'or')) {
            $r = $this->andExpr();
            $v = self::truthy($v) || self::truthy($r);
        }
        return $v;
    }

    private function andExpr(): mixed
    {
        $v = $this->cmp();
        while ($this->eat('kw', 'and')) {
            $r = $this->cmp();
            $v = self::truthy($v) && self::truthy($r);
        }
        return $v;
    }

    private function cmp(): mixed
    {
        $a = $this->add();
        foreach (['<=', '>=', '!=', '<>', '==', '=', '<', '>'] as $op) {
            if ($this->eat('op', $op)) {
                $b = $this->add();
                $na = self::num($a, false);
                $nb = self::num($b, false);
                $c = $na !== null && $nb !== null ? $na <=> $nb : strcmp(mb_strtolower(self::str($a)), mb_strtolower(self::str($b)));
                return match ($op) {
                    '<'  => $c < 0,
                    '<=' => $c <= 0,
                    '>'  => $c > 0,
                    '>=' => $c >= 0,
                    '=', '==' => $c === 0,
                    default => $c !== 0,
                };
            }
        }
        return $a;
    }

    private function add(): mixed
    {
        $v = $this->mul();
        while (true) {
            if ($this->eat('op', '&')) {
                $v = self::str($v) . self::str($this->mul());
            } elseif ($this->eat('op', '+')) {
                $r = $this->mul();
                // ημερομηνία + αριθμός = ημερομηνία μετά από τόσες ημέρες
                if (self::date($v) && !self::date($r) && self::num($r, false) !== null) {
                    $v = self::addDays($v, (int) self::num($r));
                } else {
                    $v = self::num($v) + self::num($r);
                }
            } elseif ($this->eat('op', '-')) {
                $r = $this->mul();
                if (self::date($v) && self::date($r)) {
                    $v = self::daysBetween($r, $v);
                } elseif (self::date($v) && self::num($r, false) !== null) {
                    $v = self::addDays($v, -(int) self::num($r));
                } else {
                    $v = self::num($v) - self::num($r);
                }
            } else {
                return $v;
            }
        }
    }

    private function mul(): mixed
    {
        $v = $this->unary();
        while (true) {
            if ($this->eat('op', '*')) {
                $v = self::num($v) * self::num($this->unary());
            } elseif ($this->eat('op', '/')) {
                $d = self::num($this->unary());
                if ($d == 0) {
                    throw new RuntimeException('Ο τύπος κάνει διαίρεση με το μηδέν.');
                }
                $v = self::num($v) / $d;
            } elseif ($this->eat('op', '%')) {
                $d = self::num($this->unary());
                if ($d == 0) {
                    throw new RuntimeException('Ο τύπος κάνει διαίρεση με το μηδέν.');
                }
                $v = fmod(self::num($v), $d);
            } else {
                return $v;
            }
        }
    }

    private function unary(): mixed
    {
        if ($this->eat('op', '-')) {
            return -self::num($this->unary());
        }
        if ($this->eat('op', '+')) {
            return self::num($this->unary());
        }
        if ($this->eat('kw', 'not') || $this->eat('op', '!')) {
            return !self::truthy($this->unary());
        }
        return $this->primary();
    }

    private function primary(): mixed
    {
        $t = $this->tok[$this->pos] ?? null;
        if (!$t) {
            throw new RuntimeException('Ο τύπος τελειώνει απότομα.');
        }
        $this->pos++;
        switch ($t[0]) {
            case 'num':
            case 'str':
                return $t[1];
            case 'var':
                return ($this->resolve)($t[1]) ?? '';
            case 'kw':
                if ($t[1] === 'true' || $t[1] === 'false') {
                    return $t[1] === 'true';
                }
                break;
            case 'op':
                if ($t[1] === '(') {
                    $v = $this->expr();
                    $this->expect(')');
                    return $v;
                }
                break;
            case 'id':
                if (!isset(self::FUNCS[$t[1]])) {
                    throw new RuntimeException("Άγνωστη συνάρτηση «{$t[1]}».");
                }
                $this->expect('(');
                return $this->call($t[1]);
        }
        throw new RuntimeException('Μη αναμενόμενο «' . $t[1] . '» στον τύπο.');
    }

    private function call(string $fn): mixed
    {
        $args = [];
        if (!$this->eat('op', ')')) {
            do {
                $args[] = $this->expr();
            } while ($this->eat('op', ','));
            $this->expect(')');
        }
        $n = count($args);
        $need = static function (int $min, int $max = -1) use ($n, $fn) {
            if ($n < $min || ($max >= 0 && $n > $max)) {
                throw new RuntimeException("Λάθος πλήθος ορισμάτων στη {$fn}().");
            }
        };
        switch ($fn) {
            case 'today':        $need(0, 0); return date('Y-m-d');
            case 'now':          $need(0, 0); return date('Y-m-d H:i');
            case 'add_days':     $need(2, 2); return self::addDays($args[0], (int) self::num($args[1]));
            case 'add_months':   $need(2, 2); return self::addMonths($args[0], (int) self::num($args[1]));
            case 'days_between': $need(2, 2); return self::daysBetween($args[0], $args[1]);
            case 'format_date':  $need(1, 1); $d = self::date($args[0]); return $d ? $d->format('d/m/Y') : '';
            case 'round':        $need(1, 2); return round(self::num($args[0]), max(0, min(10, (int) self::num($args[1] ?? 0))));
            case 'floor':        $need(1, 1); return floor(self::num($args[0]));
            case 'ceil':         $need(1, 1); return ceil(self::num($args[0]));
            case 'abs':          $need(1, 1); return abs(self::num($args[0]));
            case 'min':          $need(1); return min(array_map([self::class, 'num'], $args));
            case 'max':          $need(1); return max(array_map([self::class, 'num'], $args));
            case 'if':           $need(2, 3); return self::truthy($args[0]) ? $args[1] : ($args[2] ?? '');
            case 'coalesce':     $need(1); foreach ($args as $a) { if (self::str($a) !== '') { return $a; } } return '';
            case 'concat':       return implode('', array_map([self::class, 'str'], $args));
            case 'upper':        $need(1, 1); return strtr(mb_strtoupper(self::str($args[0])), ['Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ώ' => 'Ω', 'ΐ' => 'Ϊ', 'ΰ' => 'Ϋ', "Ϊ\u{301}" => 'Ϊ', "Ϋ\u{301}" => 'Ϋ']);
            case 'lower':        $need(1, 1); return mb_strtolower(self::str($args[0]));
            case 'trim':         $need(1, 1); return trim(self::str($args[0]));
            case 'len':          $need(1, 1); return mb_strlen(self::str($args[0]));
            case 'left':         $need(2, 2); return mb_substr(self::str($args[0]), 0, max(0, (int) self::num($args[1])));
            case 'right':        $need(2, 2); $k = max(0, (int) self::num($args[1])); return $k ? mb_substr(self::str($args[0]), -$k) : '';
            case 'replace':      $need(3, 3); $from = self::str($args[1]); return $from === '' ? self::str($args[0]) : str_replace($from, self::str($args[2]), self::str($args[0]));
            case 'contains':     $need(2, 2); $p = self::str($args[1]); return $p !== '' && mb_stripos(self::str($args[0]), $p) !== false;
            case 'empty':        $need(1, 1); return self::str($args[0]) === '';
        }
        throw new RuntimeException("Άγνωστη συνάρτηση «{$fn}».");
    }

    // ------------------------------------------------------------------ μετατροπές

    public static function num(mixed $v, bool $strict = true): ?float
    {
        if (is_bool($v)) {
            return $v ? 1.0 : 0.0;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = trim((string) $v);
        if ($s === '') {
            return $strict ? 0.0 : null;
        }
        if (preg_match('/^-?\d+(?:[.,]\d+)?$/', $s)) {
            return (float) str_replace(',', '.', $s);
        }
        if ($strict) {
            throw new RuntimeException("Η τιμή «" . mb_substr($s, 0, 30) . "» δεν είναι αριθμός.");
        }
        return null;
    }

    public static function str(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_float($v)) {
            if (!is_finite($v)) {
                throw new RuntimeException('Ο τύπος έδωσε μη έγκυρο αριθμό.');
            }
            return floor($v) == $v && abs($v) < 1e15 ? (string) (int) $v : rtrim(rtrim(number_format($v, 10, '.', ''), '0'), '.');
        }
        return (string) $v;
    }

    private static function truthy(mixed $v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        $s = mb_strtolower(trim(self::str($v)));
        return !in_array($s, ['', '0', 'false', 'όχι', 'οχι', 'no'], true);
    }

    private static function date(mixed $v): ?\DateTimeImmutable
    {
        if (!is_string($v)) {
            return null;
        }
        $s = trim($v);
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat('!' . $fmt, $s);
            if ($d && $d->format($fmt) === $s) {
                return $d;
            }
        }
        return null;
    }

    private static function addDays(mixed $d, int $days): string
    {
        $dt = self::date(self::str($d)) ?? throw new RuntimeException('Η τιμή «' . mb_substr(self::str($d), 0, 30) . '» δεν είναι ημερομηνία.');
        return $dt->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    private static function addMonths(mixed $d, int $m): string
    {
        $dt = self::date(self::str($d)) ?? throw new RuntimeException('Η τιμή «' . mb_substr(self::str($d), 0, 30) . '» δεν είναι ημερομηνία.');
        $first = $dt->modify('first day of this month')->modify(($m >= 0 ? '+' : '') . $m . ' months');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), min((int) $dt->format('d'), (int) $first->format('t')))->format('Y-m-d');
    }

    private static function daysBetween(mixed $a, mixed $b): int
    {
        $x = self::date(self::str($a));
        $y = self::date(self::str($b));
        if (!$x || !$y) {
            throw new RuntimeException('Το days_between θέλει δύο ημερομηνίες.');
        }
        return (int) $x->diff($y)->format('%r%a');
    }
}

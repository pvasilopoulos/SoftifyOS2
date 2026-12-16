<?php
declare(strict_types=1);

namespace App\Crm;

/**
 * Υπολογισμοί προσφορών / τιμολογίων (χωρίς πρόσβαση σε βάση — ελέγξιμο από CLI).
 *
 * Κανόνες (ο server ΠΑΝΤΑ ξαναϋπολογίζει από τα ακατέργαστα δεδομένα· ποτέ σύνολα από τον client):
 *   gross      = round(qty × unit_price, 2)                       (αξία πριν την έκπτωση)
 *   line_net   = round(qty × unit_price × (1 − discount/100), 2)
 *   discount   = gross − line_net
 *   line_vat   = round(line_net × vat_rate / 100, 2)
 *   line_total = line_net + line_vat
 *
 *   subtotal       = Σ gross
 *   discount_total = Σ discount
 *   vat_total      = Σ line_vat
 *   total          = Σ line_total   (= subtotal − discount_total + vat_total, ακριβώς)
 *
 * Η αριθμητική γίνεται σε δεκαδικά strings (bcmath) όταν υπάρχει, αλλιώς με float + round
 * (επαρκές για τα όρια MAX_QTY / MAX_PRICE). Τα αθροίσματα γίνονται σε ακέραια λεπτά.
 * Στρογγυλοποίηση: half-up (μακριά από το μηδέν).
 */
final class Billing
{
    /** Ελληνικοί συντελεστές ΦΠΑ */
    public const VAT_RATES = [24, 13, 6, 0];
    public const CURRENCIES = ['EUR' => 'Ευρώ (€)', 'USD' => 'Δολάριο ($)', 'GBP' => 'Λίρα (£)', 'CHF' => 'Φράγκο (CHF)', 'BGN' => 'Λεβ (лв)', 'RON' => 'Λέι (lei)'];
    public const MAX_ITEMS = 200;
    public const MAX_QTY = 1000000;          // 1.000.000
    public const MAX_PRICE = 999999999.99;   // < 1 δισ.

    // ------------------------------------------------------------------ είσοδος
    /**
     * Μετατροπή των γραμμών της φόρμας (items[key][field]) σε καθαρές γραμμές.
     * Κενές γραμμές αγνοούνται. Η σειρά διατηρείται (σειρά εμφάνισης στη φόρμα).
     *
     * @param mixed $rows      $_POST['items']
     * @param array $products  id => ['name' => ..., 'unit' => ...] (ΜΟΝΟ προϊόντα του οργανισμού)
     * @return array{0: list<array>, 1: list<string>}  [γραμμές, σφάλματα]
     */
    public static function parseItems(mixed $rows, array $products = []): array
    {
        $lines = [];
        $errors = [];
        if (!is_array($rows)) {
            return [[], ['Προσθέστε τουλάχιστον μία γραμμή.']];
        }
        $n = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $desc = trim(str_replace("\r\n", "\n", (string) ($row['description'] ?? '')));
            $productId = (int) ($row['product_id'] ?? 0);
            $productId = $productId > 0 && isset($products[$productId]) ? $productId : null;
            $rawQty = trim((string) ($row['quantity'] ?? ''));
            $rawPrice = trim((string) ($row['unit_price'] ?? ''));
            $rawDisc = trim((string) ($row['discount_pct'] ?? ''));
            $rawVat = trim((string) ($row['vat_rate'] ?? ''));

            // Εντελώς κενή γραμμή → αγνοείται
            if ($desc === '' && $productId === null && ($rawPrice === '' || self::num($rawPrice) == 0.0)) {
                continue;
            }
            $n++;
            $label = "Γραμμή {$n}";

            if ($desc === '' && $productId !== null) {
                $desc = (string) $products[$productId]['name'];
            }
            if ($desc === '') {
                $errors[] = "{$label}: η περιγραφή είναι υποχρεωτική.";
            } elseif (mb_strlen($desc) > 500) {
                $errors[] = "{$label}: η περιγραφή ξεπερνά τους 500 χαρακτήρες.";
            }

            foreach (['ποσότητα' => $rawQty, 'τιμή μονάδας' => $rawPrice, 'έκπτωση' => $rawDisc, 'ΦΠΑ' => $rawVat] as $what => $raw) {
                if ($raw !== '' && !self::looksNumeric($raw)) {
                    $errors[] = "{$label}: μη έγκυρη τιμή στο πεδίο «{$what}».";
                }
            }

            $qty = $rawQty === '' ? 1.0 : self::num($rawQty);
            $price = self::num($rawPrice);
            $disc = self::num($rawDisc);
            $vat = $rawVat === '' ? 24.0 : self::num($rawVat);

            if ($qty <= 0 || $qty > self::MAX_QTY) {
                $errors[] = "{$label}: η ποσότητα πρέπει να είναι από 0,001 έως " . number_format(self::MAX_QTY, 0, ',', '.') . '.';
            }
            if ($price < 0 || $price > self::MAX_PRICE) {
                $errors[] = "{$label}: μη έγκυρη τιμή μονάδας.";
            }
            if ($disc < 0 || $disc > 100) {
                $errors[] = "{$label}: η έκπτωση πρέπει να είναι 0–100%.";
            }
            if ($vat < 0 || $vat > 100) {
                $errors[] = "{$label}: ο ΦΠΑ πρέπει να είναι 0–100%.";
            }

            $unit = trim((string) ($row['unit'] ?? ''));
            if ($unit === '' && $productId !== null) {
                $unit = (string) ($products[$productId]['unit'] ?? '');
            }

            $lines[] = [
                'product_id'   => $productId,
                'description'  => mb_substr($desc, 0, 500),
                'unit'         => $unit === '' ? null : mb_substr($unit, 0, 20),
                'quantity'     => self::fix($qty, 3),
                'unit_price'   => self::fix($price, 2),
                'discount_pct' => self::fix($disc, 2),
                'vat_rate'     => self::fix($vat, 2),
            ];
        }

        if (!$lines && !$errors) {
            $errors[] = 'Προσθέστε τουλάχιστον μία γραμμή.';
        }
        if (count($lines) > self::MAX_ITEMS) {
            $errors[] = 'Μέγιστος αριθμός γραμμών: ' . self::MAX_ITEMS . '.';
        }
        return [$lines, $errors];
    }

    // ------------------------------------------------------------------ υπολογισμοί
    /**
     * Υπολογισμός μίας γραμμής. Είσοδος: quantity, unit_price, discount_pct, vat_rate (αριθμοί ή strings).
     * Επιστρέφει τη γραμμή + gross, discount, line_net, line_vat, line_total (strings με 2 δεκαδικά).
     */
    public static function line(array $l): array
    {
        $qty = self::fix(self::num($l['quantity'] ?? 0), 3);
        $price = self::fix(self::num($l['unit_price'] ?? 0), 2);
        $disc = self::fix(self::num($l['discount_pct'] ?? 0), 2);
        $vat = self::fix(self::num($l['vat_rate'] ?? 0), 2);

        if (function_exists('bcmul')) {
            $gross = self::bcRound(bcmul($qty, $price, 5), 2);
            $net = self::bcRound(bcdiv(bcmul(bcmul($qty, $price, 5), bcsub('100', $disc, 2), 7), '100', 9), 2);
            $lineVat = self::bcRound(bcdiv(bcmul($net, $vat, 4), '100', 6), 2);
        } else {
            $gross = self::fix(self::round2((float) $qty * (float) $price), 2);
            $net = self::fix(self::round2((float) $qty * (float) $price * (100 - (float) $disc) / 100), 2);
            $lineVat = self::fix(self::round2((float) $net * (float) $vat / 100), 2);
        }
        $c = self::cents(...);
        return array_merge($l, [
            'quantity'     => $qty,
            'unit_price'   => $price,
            'discount_pct' => $disc,
            'vat_rate'     => $vat,
            'gross'        => $gross,
            'discount'     => self::fromCents($c($gross) - $c($net)),
            'line_net'     => $net,
            'line_vat'     => $lineVat,
            'line_total'   => self::fromCents($c($net) + $c($lineVat)),
        ]);
    }

    /**
     * Υπολογισμός όλων των γραμμών και των συνόλων.
     * @return array{items: list<array>, subtotal: string, discount_total: string, net_total: string, vat_total: string, total: string, vat_breakdown: array<string, array{rate: string, net: string, vat: string}>}
     */
    public static function calculate(array $lines): array
    {
        $items = [];
        $sub = $disc = $vat = $tot = 0;
        $byRate = [];
        foreach (array_values($lines) as $i => $l) {
            $x = self::line($l);
            $x['position'] = $i;
            $items[] = $x;
            $sub += self::cents($x['gross']);
            $disc += self::cents($x['discount']);
            $vat += self::cents($x['line_vat']);
            $tot += self::cents($x['line_total']);
            $key = $x['vat_rate'];
            $byRate[$key] ??= [0, 0];
            $byRate[$key][0] += self::cents($x['line_net']);
            $byRate[$key][1] += self::cents($x['line_vat']);
        }
        krsort($byRate, SORT_NUMERIC);
        $breakdown = [];
        foreach ($byRate as $rate => [$n, $v]) {
            $breakdown[(string) $rate] = ['rate' => (string) $rate, 'net' => self::fromCents($n), 'vat' => self::fromCents($v)];
        }
        return [
            'items'          => $items,
            'subtotal'       => self::fromCents($sub),
            'discount_total' => self::fromCents($disc),
            'net_total'      => self::fromCents($sub - $disc),
            'vat_total'      => self::fromCents($vat),
            'total'          => self::fromCents($tot),
            'vat_breakdown'  => $breakdown,
        ];
    }

    /** Ανάλυση ΦΠΑ από αποθηκευμένες γραμμές (line_net / line_vat / vat_rate) */
    public static function breakdown(array $items): array
    {
        $by = [];
        foreach ($items as $it) {
            $k = self::fix(self::num($it['vat_rate']), 2);
            $by[$k] ??= [0, 0];
            $by[$k][0] += self::cents($it['line_net']);
            $by[$k][1] += self::cents($it['line_vat']);
        }
        krsort($by, SORT_NUMERIC);
        $out = [];
        foreach ($by as $rate => [$n, $v]) {
            $out[(string) $rate] = ['rate' => (string) $rate, 'net' => self::fromCents($n), 'vat' => self::fromCents($v)];
        }
        return $out;
    }

    /** Υπόλοιπο τιμολογίου (σε string 2 δεκαδικών, ποτέ αρνητικό) */
    public static function balance(mixed $total, mixed $paid): string
    {
        return self::fromCents(max(0, self::cents($total) - self::cents($paid)));
    }

    // ------------------------------------------------------------------ βοηθητικά
    /** Ποσό → ακέραια λεπτά (half-up) */
    public static function cents(mixed $amount): int
    {
        $s = is_string($amount) ? trim($amount) : self::fix((float) $amount, 2);
        if (!preg_match('/^(-)?(\d*)(?:\.(\d*))?$/', $s, $m)) {
            $s = self::fix((float) $s, 2);
            preg_match('/^(-)?(\d*)(?:\.(\d*))?$/', $s, $m);
        }
        $int = (int) ($m[2] ?? '0');
        $frac = str_pad(substr($m[3] ?? '', 0, 3), 3, '0');
        $c = $int * 100 + intdiv((int) $frac + 5, 10);
        return ($m[1] ?? '') === '-' ? -$c : $c;
    }

    public static function fromCents(int $c): string
    {
        $sign = $c < 0 ? '-' : '';
        $c = abs($c);
        return $sign . intdiv($c, 100) . '.' . str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Αριθμός από ελληνική/διεθνή μορφή */
    public static function num(mixed $v): float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        return function_exists('parse_decimal') ? parse_decimal($v) : (float) str_replace(',', '.', (string) $v);
    }

    public static function looksNumeric(string $raw): bool
    {
        return (bool) preg_match('/^\s*-?[\d\s.]*(,\d*)?\s*$/u', $raw) && preg_match('/\d/', $raw);
    }

    /** Σταθερή αναπαράσταση με n δεκαδικά (π.χ. "12.50") */
    public static function fix(float $v, int $decimals): string
    {
        $s = number_format(round($v, $decimals), $decimals, '.', '');
        return preg_match('/^-0\.?0*$/', $s) ? ltrim($s, '-') : $s;
    }

    private static function round2(float $v): float
    {
        return round($v, 2, PHP_ROUND_HALF_UP);
    }

    /** Στρογγυλοποίηση half-up (μακριά από το μηδέν) ενός bc δεκαδικού */
    private static function bcRound(string $v, int $scale): string
    {
        $half = '0.' . str_repeat('0', $scale) . '5';
        $r = str_starts_with($v, '-') ? bcsub($v, $half, $scale) : bcadd($v, $half, $scale);
        return preg_match('/^-0\.?0*$/', $r) ? ltrim($r, '-') : $r;
    }

    /** Ποσοστό ΦΠΑ για εμφάνιση: "24", "13", "6,5" */
    public static function rateLabel(mixed $rate): string
    {
        $s = rtrim(rtrim(number_format((float) $rate, 2, ',', ''), '0'), ',');
        return $s === '' ? '0' : $s;
    }
}

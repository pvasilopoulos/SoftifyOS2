<?php
declare(strict_types=1);

namespace App\Tickets;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Ωράρια εργασίας: ανοιχτό/κλειστό, υπολογισμός προθεσμιών SLA σε εργάσιμα λεπτά, ελληνικές αργίες (και κινητές του Πάσχα).
 * Χωρίς ωράριο (null) ο χρόνος μετρά συνεχώς (24/7).
 */
final class Hours
{
    public const DAYS = [1 => 'Δευτέρα', 2 => 'Τρίτη', 3 => 'Τετάρτη', 4 => 'Πέμπτη', 5 => 'Παρασκευή', 6 => 'Σάββατο', 7 => 'Κυριακή'];

    public const DEFAULT_SCHEDULE = ['1' => [['09:00', '17:00']], '2' => [['09:00', '17:00']], '3' => [['09:00', '17:00']], '4' => [['09:00', '17:00']], '5' => [['09:00', '17:00']]];

    private static array $cache = [];

    public static function find(?int $id, ?int $tid = null): ?array
    {
        if (!$id) {
            return null;
        }
        $tid ??= (int) \App\Core\Tenant::id();
        return self::$cache["$tid|$id"] ??= db()->first('SELECT * FROM ticket_hours WHERE id = ? AND tenant_id = ?', [$id, $tid]);
    }

    /** Ωράριο τμήματος, αλλιώς το προεπιλεγμένο του οργανισμού, αλλιώς null (24/7) */
    public static function forDepartment(?int $deptId, int $tid): ?array
    {
        $hid = $deptId ? (int) db()->value('SELECT hours_id FROM ticket_departments WHERE id = ? AND tenant_id = ?', [$deptId, $tid]) : 0;
        if ($hid && ($h = self::find($hid, $tid))) {
            return $h;
        }
        $def = (int) db()->value('SELECT id FROM ticket_hours WHERE tenant_id = ? AND is_default = 1 ORDER BY id LIMIT 1', [$tid]);
        return $def ? self::find($def, $tid) : null;
    }

    private static function tz(?array $h): DateTimeZone
    {
        try {
            return new DateTimeZone((string) ($h['timezone'] ?? 'Europe/Athens'));
        } catch (\Throwable) {
            return new DateTimeZone('Europe/Athens');
        }
    }

    /** Διαστήματα εργασίας μιας ημέρας σε timestamps [[από, έως], …] */
    private static function windows(array $h, DateTimeImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        if (self::isHoliday($h, $date)) {
            return [];
        }
        $schedule = json_decode((string) $h['schedule'], true) ?: [];
        $out = [];
        foreach ((array) ($schedule[$day->format('N')] ?? []) as $w) {
            if (!is_array($w) || count($w) < 2 || !preg_match('/^\d{2}:\d{2}$/', (string) $w[0]) || !preg_match('/^\d{2}:\d{2}$/', (string) $w[1])) {
                continue;
            }
            $a = $day->setTime((int) substr($w[0], 0, 2), (int) substr($w[0], 3, 2))->getTimestamp();
            $b = $w[1] === '24:00' ? $day->modify('+1 day')->setTime(0, 0)->getTimestamp() : $day->setTime((int) substr($w[1], 0, 2), (int) substr($w[1], 3, 2))->getTimestamp();
            if ($b > $a) {
                $out[] = [$a, $b];
            }
        }
        usort($out, static fn ($x, $y) => $x[0] <=> $y[0]);
        return $out;
    }

    public static function isOpen(?array $h, ?int $ts = null): bool
    {
        if (!$h) {
            return true;
        }
        $ts ??= time();
        $day = (new DateTimeImmutable('@' . $ts))->setTimezone(self::tz($h))->setTime(0, 0);
        foreach (self::windows($h, $day) as [$a, $b]) {
            if ($ts >= $a && $ts < $b) {
                return true;
            }
        }
        return false;
    }

    /** Προθεσμία: από $start + $minutes εργάσιμα λεπτά */
    public static function addMinutes(?array $h, int $start, int $minutes): int
    {
        if (!$h) {
            return $start + $minutes * 60;
        }
        $left = $minutes * 60;
        $day = (new DateTimeImmutable('@' . $start))->setTimezone(self::tz($h))->setTime(0, 0);
        for ($i = 0; $i < 400; $i++) {
            foreach (self::windows($h, $day) as [$a, $b]) {
                $from = max($a, $start);
                if ($from >= $b) {
                    continue;
                }
                if ($b - $from >= $left) {
                    return $from + $left;
                }
                $left -= $b - $from;
            }
            $day = $day->modify('+1 day');
        }
        return $start + $minutes * 60; // ωράριο χωρίς ώρες εργασίας: συνεχής χρόνος
    }

    /** Εργάσιμα δευτερόλεπτα ανάμεσα σε δύο στιγμές */
    public static function seconds(?array $h, int $from, int $to): int
    {
        if ($to <= $from) {
            return 0;
        }
        if (!$h) {
            return $to - $from;
        }
        $sum = 0;
        $day = (new DateTimeImmutable('@' . $from))->setTimezone(self::tz($h))->setTime(0, 0);
        for ($i = 0; $i < 400 && $day->getTimestamp() < $to; $i++) {
            foreach (self::windows($h, $day) as [$a, $b]) {
                $sum += max(0, min($b, $to) - max($a, $from));
            }
            $day = $day->modify('+1 day');
        }
        return $sum;
    }

    public static function isHoliday(array $h, string $date): bool
    {
        $list = json_decode((string) ($h['holidays'] ?? ''), true) ?: [];
        // ημερομηνία (Υ-m-d) ή επαναλαμβανόμενη κάθε χρόνο (m-d)
        if (in_array($date, $list, true) || in_array(substr($date, 5), $list, true)) {
            return true;
        }
        return !empty($h['greek_holidays']) && in_array($date, self::greekHolidays((int) substr($date, 0, 4)), true);
    }

    /** Ελληνικές επίσημες αργίες ενός έτους (Υ-m-d) */
    public static function greekHolidays(int $year): array
    {
        $easter = self::orthodoxEaster($year);
        $rel = static fn (int $d) => date('Y-m-d', $easter + $d * 86400);
        return [
            "$year-01-01", "$year-01-06", $rel(-48), "$year-03-25", $rel(-2), $rel(0), $rel(1), "$year-05-01", $rel(50),
            "$year-08-15", "$year-10-28", "$year-12-25", "$year-12-26",
        ];
    }

    /** Ορθόδοξο Πάσχα (Meeus, Ιουλιανό ημερολόγιο + 13 ημέρες για 1900-2099) */
    public static function orthodoxEaster(int $year): int
    {
        $a = $year % 4;
        $b = $year % 7;
        $c = $year % 19;
        $d = (19 * $c + 15) % 30;
        $e = (2 * $a + 4 * $b - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31);
        $day = (($d + $e + 114) % 31) + 1;
        return (int) gmmktime(12, 0, 0, $month, $day + 13, $year);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}

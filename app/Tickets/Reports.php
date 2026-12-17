<?php
declare(strict_types=1);

namespace App\Tickets;

/**
 * Αναφορές tickets (φάση 8).
 *
 * Κανόνες μέτρησης:
 * - Μετρούν μόνο τα tickets που βλέπει ο χρήστης (Tickets::visibleSql), χωρίς διαγραμμένα και συγχωνευμένα.
 * - Ανά συνεργάτη: μετρά κάθε υπεύθυνος (ticket_assignees). Ένα ticket με δύο υπευθύνους μετρά και στους δύο.
 * - Σύνολα ομάδας και τμήματος: κάθε ticket μετρά μία φορά (χωρίς JOIN στους υπευθύνους).
 * - Απαντήσεις και χρόνος εργασίας: ανά συντάκτη (κάθε μήνυμα / καταχώριση έχει έναν).
 * - Χρόνοι σε λεπτά ημερολογίου (όχι εργάσιμα).
 *
 * Ορισμοί για το διάστημα [start, end):
 * - Νέα: created_at στο διάστημα. Επιλυμένα: resolved_at στο διάστημα.
 * - Πρώτη απάντηση: tickets που δημιουργήθηκαν στο διάστημα και απαντήθηκαν.
 * - Χρόνος επίλυσης: tickets που επιλύθηκαν στο διάστημα.
 * - SLA: tickets που δημιουργήθηκαν στο διάστημα με πολιτική SLA· τήρηση = χωρίς παραβίαση.
 * - CSAT: απαντήσεις ερευνών (answered_at) στο διάστημα.
 */
final class Reports
{
    public const PERIODS = [
        '7d' => '7 ημέρες', '30d' => '30 ημέρες', '90d' => '90 ημέρες',
        'this_month' => 'Αυτός ο μήνας', 'last_month' => 'Προηγούμενος μήνας', 'this_year' => 'Φέτος',
    ];

    public const BREAKDOWNS = [
        'channel' => 'Κανάλι', 'priority' => 'Προτεραιότητα', 'type' => 'Τύπος',
        'category' => 'Κατηγορία', 'department' => 'Τμήμα', 'tag' => 'Ετικέτα', 'company' => 'Πελάτης',
    ];

    public const AGING = [
        ['< 1 ημέρα', 0, 24], ['1–3 ημέρες', 24, 72], ['3–7 ημέρες', 72, 168],
        ['7–30 ημέρες', 168, 720], ['> 30 ημέρες', 720, null],
    ];

    public const WEEKDAYS = ['Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ', 'Κυρ'];

    private const MONTHS = [1 => 'Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μάι', 'Ιούν', 'Ιούλ', 'Αύγ', 'Σεπ', 'Οκτ', 'Νοέ', 'Δεκ'];

    private const OPEN = "t.status_category IN ('new','open','pending')";

    /** Μέγιστο εύρος προσαρμοσμένου διαστήματος (ημέρες) */
    private const MAX_DAYS = 731;

    // ================================================================== φίλτρα

    /**
     * Κανονικοποίηση φίλτρων από το query string.
     *
     * @return array{range:string, from:string, to:string, start:string, end:string, prev_start:string, prev_end:string,
     *               days:int, bucket:string, department:int, channel:string, priority:int, type:int, agent:int, query:array}
     */
    public static function filters(array $in, ?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        $range = (string) ($in['range'] ?? '30d');
        $from = (string) ($in['from'] ?? '');
        $to = (string) ($in['to'] ?? '');
        $valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d;

        if ($range === 'custom' && $valid($from) && $valid($to)) {
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            if ((strtotime($to) - strtotime($from)) / 86400 > self::MAX_DAYS - 1) {
                $from = date('Y-m-d', strtotime($to . ' -' . (self::MAX_DAYS - 1) . ' days'));
            }
        } else {
            $range = isset(self::PERIODS[$range]) ? $range : '30d';
            [$from, $to] = match ($range) {
                '7d'         => [date('Y-m-d', strtotime($today . ' -6 days')), $today],
                '90d'        => [date('Y-m-d', strtotime($today . ' -89 days')), $today],
                'this_month' => [date('Y-m-01', $now), $today],
                'last_month' => [date('Y-m-01', strtotime(date('Y-m-01', $now) . ' -1 month')), date('Y-m-d', strtotime(date('Y-m-01', $now) . ' -1 day'))],
                'this_year'  => [date('Y-01-01', $now), $today],
                default      => [date('Y-m-d', strtotime($today . ' -29 days')), $today],
            };
        }
        $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $start = $from . ' 00:00:00';
        $end = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
        $prevStart = date('Y-m-d', strtotime($from . " -{$days} days")) . ' 00:00:00';

        $f = [
            'range' => $range, 'from' => $from, 'to' => $to, 'start' => $start, 'end' => $end,
            'prev_start' => $prevStart, 'prev_end' => $start, 'days' => $days,
            'bucket' => $days <= 45 ? 'day' : ($days <= 210 ? 'week' : 'month'),
            'department' => max(0, (int) ($in['department'] ?? 0)),
            'channel' => isset(Lists::CHANNELS[(string) ($in['channel'] ?? '')]) ? (string) $in['channel'] : '',
            'priority' => max(0, (int) ($in['priority'] ?? 0)),
            'type' => max(0, (int) ($in['type'] ?? 0)),
            'agent' => max(0, (int) ($in['agent'] ?? 0)),
        ];
        $q = ['range' => $range];
        if ($range === 'custom') {
            $q += ['from' => $from, 'to' => $to];
        }
        foreach (['department', 'channel', 'priority', 'type', 'agent'] as $k) {
            if ($f[$k]) {
                $q[$k] = $f[$k];
            }
        }
        $f['query'] = $q;
        return $f;
    }

    /** WHERE για τα ορατά tickets με τα φίλτρα (χωρίς ημερομηνίες): [sql, params] */
    public static function where(array $f, string $t = 't'): array
    {
        [$sql, $p] = Tickets::visibleSql($t);
        $sql .= " AND {$t}.merged_into_id IS NULL";
        foreach (['department' => 'department_id', 'priority' => 'priority_id', 'type' => 'type_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $sql .= " AND {$t}.{$col} = ?";
                $p[] = (int) $f[$k];
            }
        }
        if (!empty($f['channel'])) {
            $sql .= " AND {$t}.channel = ?";
            $p[] = $f['channel'];
        }
        if (!empty($f['agent'])) {
            $sql .= ' AND ' . Assignees::sql($t);
            $p[] = (int) $f['agent'];
        }
        return [$sql, $p];
    }

    // ================================================================== δείκτες

    /** Βασικοί δείκτες για το διάστημα και το προηγούμενο ίσης διάρκειας */
    public static function kpis(array $f): array
    {
        $cur = self::periodKpis($f, $f['start'], $f['end']);
        $prev = self::periodKpis($f, $f['prev_start'], $f['prev_end']);
        [$w, $p] = self::where($f);
        $now = db()->first(
            'SELECT SUM(' . self::OPEN . ') AS open_now, SUM(' . self::OPEN . ' AND t.assignee_id IS NULL) AS unassigned,
                SUM(' . self::OPEN . ' AND (t.sla_breached > 0 OR COALESCE(t.next_response_due, t.resolution_due, t.due_at) < NOW())) AS overdue,
                SUM(t.status_category = \'pending\') AS pending
             FROM tickets t WHERE ' . $w,
            $p
        ) ?: [];
        return ['cur' => $cur, 'prev' => $prev, 'now' => array_map('intval', $now)];
    }

    private static function periodKpis(array $f, string $s, string $e): array
    {
        [$w, $p] = self::where($f);
        $r = db()->first(
            "SELECT SUM(t.created_at >= ? AND t.created_at < ?) AS created,
                SUM(t.resolved_at >= ? AND t.resolved_at < ?) AS resolved,
                SUM(t.resolved_at >= ? AND t.resolved_at < ? AND t.reopened > 0) AS reopened,
                SUM(t.resolved_at >= ? AND t.resolved_at < ? AND t.replies = 1 AND t.reopened = 0) AS fcr,
                SUM(t.created_at >= ? AND t.created_at < ? AND t.sla_policy_id IS NOT NULL) AS sla_total,
                SUM(t.created_at >= ? AND t.created_at < ? AND t.sla_policy_id IS NOT NULL AND t.sla_breached > 0) AS sla_breached
             FROM tickets t WHERE {$w} AND ((t.created_at >= ? AND t.created_at < ?) OR (t.resolved_at >= ? AND t.resolved_at < ?))",
            array_merge([$s, $e, $s, $e, $s, $e, $s, $e, $s, $e, $s, $e], $p, [$s, $e, $s, $e])
        ) ?: [];
        $frt = array_map('intval', array_column(db()->all(
            "SELECT TIMESTAMPDIFF(MINUTE, t.created_at, t.first_responded_at) AS m FROM tickets t
             WHERE {$w} AND t.created_at >= ? AND t.created_at < ? AND t.first_responded_at IS NOT NULL LIMIT 200000",
            array_merge($p, [$s, $e])
        ), 'm'));
        $res = array_map('intval', array_column(db()->all(
            "SELECT TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) AS m FROM tickets t
             WHERE {$w} AND t.resolved_at >= ? AND t.resolved_at < ? LIMIT 200000",
            array_merge($p, [$s, $e])
        ), 'm'));
        $csat = db()->first(
            "SELECT COUNT(*) AS n, AVG(s.score) AS avg, SUM(s.score >= 4) AS happy FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
             WHERE {$w} AND s.answered_at >= ? AND s.answered_at < ? AND s.score IS NOT NULL",
            array_merge($p, [$s, $e])
        ) ?: [];
        $sent = db()->first(
            "SELECT COUNT(*) AS sent, SUM(s.answered_at IS NOT NULL) AS answered FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
             WHERE {$w} AND s.sent_at >= ? AND s.sent_at < ?",
            array_merge($p, [$s, $e])
        ) ?: [];

        $created = (int) ($r['created'] ?? 0);
        $resolved = (int) ($r['resolved'] ?? 0);
        $slaTotal = (int) ($r['sla_total'] ?? 0);
        $csatN = (int) ($csat['n'] ?? 0);
        return [
            'created'      => $created,
            'resolved'     => $resolved,
            'frt_avg'      => self::avg($frt),
            'frt_median'   => self::median($frt),
            'frt_n'        => count($frt),
            'res_avg'      => self::avg($res),
            'res_median'   => self::median($res),
            'sla_total'    => $slaTotal,
            'sla_breached' => (int) ($r['sla_breached'] ?? 0),
            'sla_pct'      => $slaTotal ? round(100 * ($slaTotal - (int) $r['sla_breached']) / $slaTotal, 1) : null,
            'reopen_pct'   => $resolved ? round(100 * (int) $r['reopened'] / $resolved, 1) : null,
            'fcr_pct'      => $resolved ? round(100 * (int) $r['fcr'] / $resolved, 1) : null,
            'csat_n'       => $csatN,
            'csat_avg'     => $csatN ? round((float) $csat['avg'], 2) : null,
            'csat_pct'     => $csatN ? round(100 * (int) $csat['happy'] / $csatN, 1) : null,
            'csat_sent'    => (int) ($sent['sent'] ?? 0),
            'csat_rate'    => (int) ($sent['sent'] ?? 0) ? round(100 * (int) $sent['answered'] / (int) $sent['sent'], 1) : null,
        ];
    }

    // ================================================================== χρονοσειρές

    /** Τα διαστήματα του γραφήματος: [κλειδί => ετικέτα] */
    public static function buckets(array $f): array
    {
        $out = [];
        $ts = strtotime($f['from']);
        $last = strtotime($f['to']);
        while ($ts <= $last) {
            $k = self::bucketKey(date('Y-m-d', $ts), $f['bucket']);
            if (!isset($out[$k])) {
                $out[$k] = self::bucketLabel($k, $f['bucket']);
            }
            $ts = strtotime('+1 day', $ts);
        }
        return $out;
    }

    public static function bucketKey(string $date, string $bucket): string
    {
        $ts = strtotime($date);
        return match ($bucket) {
            'week'  => date('Y-m-d', strtotime('-' . ((int) date('N', $ts) - 1) . ' days', $ts)),
            'month' => date('Y-m', $ts),
            default => date('Y-m-d', $ts),
        };
    }

    private static function bucketLabel(string $k, string $bucket): string
    {
        if ($bucket === 'month') {
            [$y, $m] = explode('-', $k);
            return self::MONTHS[(int) $m] . ' ' . substr($y, 2);
        }
        $ts = strtotime($k);
        return date('j', $ts) . ' ' . self::MONTHS[(int) date('n', $ts)];
    }

    /** Νέα / επιλυμένα / μέσος χρόνος πρώτης απάντησης ανά διάστημα */
    public static function trend(array $f): array
    {
        [$w, $p] = self::where($f);
        $range = [$f['start'], $f['end']];
        $buckets = self::buckets($f);
        $zero = array_fill_keys(array_keys($buckets), 0);
        $created = $resolved = $frtSum = $frtN = $zero;
        foreach (db()->all("SELECT DATE(t.created_at) AS d, COUNT(*) AS n, SUM(CASE WHEN t.first_responded_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.first_responded_at) END) AS fs, SUM(t.first_responded_at IS NOT NULL) AS fn
            FROM tickets t WHERE {$w} AND t.created_at >= ? AND t.created_at < ? GROUP BY d", array_merge($p, $range)) as $r) {
            $k = self::bucketKey((string) $r['d'], $f['bucket']);
            if (isset($created[$k])) {
                $created[$k] += (int) $r['n'];
                $frtSum[$k] += (int) $r['fs'];
                $frtN[$k] += (int) $r['fn'];
            }
        }
        foreach (db()->all("SELECT DATE(t.resolved_at) AS d, COUNT(*) AS n FROM tickets t WHERE {$w} AND t.resolved_at >= ? AND t.resolved_at < ? GROUP BY d", array_merge($p, $range)) as $r) {
            $k = self::bucketKey((string) $r['d'], $f['bucket']);
            if (isset($resolved[$k])) {
                $resolved[$k] += (int) $r['n'];
            }
        }
        $frt = [];
        foreach ($frtSum as $k => $sum) {
            $frt[$k] = $frtN[$k] ? round($sum / $frtN[$k] / 60, 1) : null;
        }
        return [
            'keys' => array_keys($buckets), 'labels' => array_values($buckets),
            'created' => array_values($created), 'resolved' => array_values($resolved),
            'frt_hours' => array_values($frt), 'frt_n' => array_values($frtN),
        ];
    }

    // ================================================================== κατανομές

    /**
     * Νέα tickets του διαστήματος ανά διάσταση: [['id','label','value','sub'], …] (φθίνουσα),
     * με τα πέρα από τα $limit μαζεμένα στο «Άλλα».
     */
    public static function breakdown(array $f, string $dim, int $limit = 10): array
    {
        [$w, $p] = self::where($f);
        $p = array_merge($p, [$f['start'], $f['end']]);
        $created = "{$w} AND t.created_at >= ? AND t.created_at < ?";
        $rows = [];
        switch ($dim) {
            case 'channel':
                foreach (db()->all("SELECT t.channel AS k, COUNT(*) AS n FROM tickets t WHERE {$created} GROUP BY t.channel", $p) as $r) {
                    $rows[] = ['id' => (string) $r['k'], 'label' => Lists::CHANNELS[$r['k']][0] ?? (string) $r['k'], 'value' => (int) $r['n']];
                }
                break;
            case 'priority':
            case 'type':
            case 'category':
            case 'department':
                $col = $dim . '_id';
                $list = ['priority' => 'priorities', 'type' => 'types', 'category' => 'categories', 'department' => 'departments'][$dim];
                foreach (db()->all("SELECT t.{$col} AS k, COUNT(*) AS n FROM tickets t WHERE {$created} GROUP BY t.{$col}", $p) as $r) {
                    $rows[] = ['id' => $r['k'] === null ? '' : (string) $r['k'], 'label' => $r['k'] === null ? 'Χωρίς ' . mb_strtolower(self::BREAKDOWNS[$dim]) : Lists::name($list, $r['k'], '#' . $r['k']), 'value' => (int) $r['n']];
                }
                break;
            case 'tag':
                $count = [];
                $label = [];
                foreach (db()->all("SELECT t.tags FROM tickets t WHERE {$created} AND t.tags IS NOT NULL AND t.tags <> '' LIMIT 50000", $p) as $r) {
                    foreach (array_filter(array_map('trim', explode(',', (string) $r['tags']))) as $tag) {
                        $k = mb_strtolower($tag);
                        $count[$k] = ($count[$k] ?? 0) + 1;
                        $label[$k] ??= $tag;
                    }
                }
                foreach ($count as $k => $n) {
                    $rows[] = ['id' => $k, 'label' => $label[$k], 'value' => $n];
                }
                break;
            case 'company':
                foreach (db()->all("SELECT t.company_id AS k, co.name, COUNT(*) AS n, SUM(" . self::OPEN . ") AS open_n FROM tickets t LEFT JOIN crm_companies co ON co.id = t.company_id
                    WHERE {$created} GROUP BY t.company_id, co.name ORDER BY n DESC LIMIT 200", $p) as $r) {
                    $rows[] = ['id' => $r['k'] === null ? '' : (string) $r['k'], 'label' => $r['k'] === null ? 'Χωρίς πελάτη' : (string) ($r['name'] ?? '#' . $r['k']), 'value' => (int) $r['n'], 'sub' => (int) $r['open_n'] . ' ανοιχτά'];
                }
                break;
            default:
                return [];
        }
        usort($rows, static fn ($a, $b) => $b['value'] <=> $a['value'] ?: strcmp($a['label'], $b['label']));
        if (count($rows) > $limit) {
            $rest = array_slice($rows, $limit - 1);
            $rows = array_slice($rows, 0, $limit - 1);
            $rows[] = ['id' => null, 'label' => 'Άλλα (' . count($rest) . ')', 'value' => array_sum(array_column($rest, 'value'))];
        }
        return $rows;
    }

    /** Ανοιχτά tickets ανά ηλικία (τώρα, ανεξάρτητα από το διάστημα) */
    public static function aging(array $f): array
    {
        [$w, $p] = self::where($f);
        $cases = [];
        foreach (self::AGING as $i => [, $min, $max]) {
            $cases[] = "SUM(TIMESTAMPDIFF(HOUR, t.created_at, NOW()) >= {$min}" . ($max !== null ? " AND TIMESTAMPDIFF(HOUR, t.created_at, NOW()) < {$max}" : '') . ") AS b{$i}";
        }
        $r = db()->first('SELECT ' . implode(', ', $cases) . ' FROM tickets t WHERE ' . $w . ' AND ' . self::OPEN, $p) ?: [];
        $out = [];
        foreach (self::AGING as $i => [$label]) {
            $out[] = ['label' => $label, 'value' => (int) ($r["b{$i}"] ?? 0)];
        }
        return $out;
    }

    /** Νέα tickets ανά ημέρα εβδομάδας × ώρα: [7][24] */
    public static function heatmap(array $f): array
    {
        [$w, $p] = self::where($f);
        $grid = array_fill(0, 7, array_fill(0, 24, 0));
        foreach (db()->all("SELECT WEEKDAY(t.created_at) AS wd, HOUR(t.created_at) AS h, COUNT(*) AS n FROM tickets t
            WHERE {$w} AND t.created_at >= ? AND t.created_at < ? GROUP BY wd, h", array_merge($p, [$f['start'], $f['end']])) as $r) {
            $grid[(int) $r['wd']][(int) $r['h']] = (int) $r['n'];
        }
        return $grid;
    }

    // ================================================================== ομάδα

    /** Κοινές στήλες απόδοσης (6 ζεύγη παραμέτρων διαστήματος) */
    private static function metricSql(): string
    {
        return 'SUM(' . self::OPEN . ') AS open_now,
            SUM(t.created_at >= ? AND t.created_at < ?) AS created,
            SUM(t.resolved_at >= ? AND t.resolved_at < ?) AS resolved,
            AVG(CASE WHEN t.created_at >= ? AND t.created_at < ? AND t.first_responded_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.first_responded_at) END) AS frt,
            AVG(CASE WHEN t.resolved_at >= ? AND t.resolved_at < ? THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.resolved_at) END) AS res,
            SUM(t.created_at >= ? AND t.created_at < ? AND t.sla_policy_id IS NOT NULL) AS sla_total,
            SUM(t.created_at >= ? AND t.created_at < ? AND t.sla_policy_id IS NOT NULL AND t.sla_breached > 0) AS sla_breached';
    }

    private static function metricParams(array $f): array
    {
        return array_merge(...array_fill(0, 6, [$f['start'], $f['end']]));
    }

    private static function metricRow(array $r): array
    {
        $slaTotal = (int) ($r['sla_total'] ?? 0);
        return [
            'open_now' => (int) ($r['open_now'] ?? 0), 'created' => (int) ($r['created'] ?? 0), 'resolved' => (int) ($r['resolved'] ?? 0),
            'frt' => isset($r['frt']) ? (float) $r['frt'] : null, 'res' => isset($r['res']) ? (float) $r['res'] : null,
            'sla_total' => $slaTotal, 'sla_breached' => (int) ($r['sla_breached'] ?? 0),
            'sla_pct' => $slaTotal ? round(100 * ($slaTotal - (int) $r['sla_breached']) / $slaTotal, 1) : null,
            'csat_n' => 0, 'csat_avg' => null, 'replies' => 0, 'minutes' => 0,
        ];
    }

    /**
     * Απόδοση ανά συνεργάτη (κάθε υπεύθυνος μετρά) και σύνολο ομάδας (κάθε ticket μία φορά).
     *
     * @return array{rows: array<int, array>, team: array}
     */
    public static function agents(array $f): array
    {
        [$w, $p] = self::where($f);
        $range = [$f['start'], $f['end']];
        $names = array_column(tenant_members(), 'name', 'id');
        $rows = [];
        $row = static function (int $uid) use (&$rows, $names): void {
            $rows[$uid] ??= ['user_id' => $uid, 'name' => $names[$uid] ?? ('#' . $uid)] + self::metricRow([]);
        };

        foreach (db()->all('SELECT a.user_id, ' . self::metricSql() . " FROM ticket_assignees a JOIN tickets t ON t.id = a.ticket_id WHERE {$w} GROUP BY a.user_id", array_merge(self::metricParams($f), $p)) as $r) {
            $rows[(int) $r['user_id']] = ['user_id' => (int) $r['user_id'], 'name' => $names[(int) $r['user_id']] ?? ('#' . $r['user_id'])] + self::metricRow($r);
        }
        foreach (db()->all("SELECT a.user_id, COUNT(*) AS n, AVG(s.score) AS avg FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id JOIN ticket_assignees a ON a.ticket_id = t.id
            WHERE {$w} AND s.answered_at >= ? AND s.answered_at < ? AND s.score IS NOT NULL GROUP BY a.user_id", array_merge($p, $range)) as $r) {
            $row((int) $r['user_id']);
            $rows[(int) $r['user_id']]['csat_n'] = (int) $r['n'];
            $rows[(int) $r['user_id']]['csat_avg'] = round((float) $r['avg'], 2);
        }
        foreach (db()->all("SELECT m.user_id, COUNT(*) AS n FROM ticket_messages m JOIN tickets t ON t.id = m.ticket_id
            WHERE {$w} AND m.kind IN ('reply','forward') AND m.deleted_at IS NULL AND m.user_id IS NOT NULL AND m.created_at >= ? AND m.created_at < ? GROUP BY m.user_id", array_merge($p, $range)) as $r) {
            $row((int) $r['user_id']);
            $rows[(int) $r['user_id']]['replies'] = (int) $r['n'];
        }
        foreach (db()->all("SELECT e.user_id, SUM(e.minutes) AS m FROM ticket_time_entries e JOIN tickets t ON t.id = e.ticket_id
            WHERE {$w} AND e.user_id IS NOT NULL AND e.worked_on >= ? AND e.worked_on <= ? GROUP BY e.user_id", array_merge($p, [$f['from'], $f['to']])) as $r) {
            $row((int) $r['user_id']);
            $rows[(int) $r['user_id']]['minutes'] = (int) $r['m'];
        }
        if (!empty($f['agent'])) {
            $rows = array_intersect_key($rows, [(int) $f['agent'] => 1]);
        }
        uasort($rows, static fn ($a, $b) => [$b['resolved'], $b['open_now']] <=> [$a['resolved'], $a['open_now']] ?: strcmp($a['name'], $b['name']));

        // Σύνολο ομάδας: tickets με τουλάχιστον έναν υπεύθυνο, το καθένα μία φορά
        $has = 'EXISTS (SELECT 1 FROM ticket_assignees ta_t WHERE ta_t.ticket_id = t.id)';
        $team = self::metricRow(db()->first('SELECT ' . self::metricSql() . " FROM tickets t WHERE {$w} AND {$has}", array_merge(self::metricParams($f), $p)) ?: []);
        $c = db()->first("SELECT COUNT(*) AS n, AVG(s.score) AS avg FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
            WHERE {$w} AND {$has} AND s.answered_at >= ? AND s.answered_at < ? AND s.score IS NOT NULL", array_merge($p, $range)) ?: [];
        $team['csat_n'] = (int) ($c['n'] ?? 0);
        $team['csat_avg'] = $team['csat_n'] ? round((float) $c['avg'], 2) : null;
        $team['replies'] = array_sum(array_column($rows, 'replies'));
        $team['minutes'] = array_sum(array_column($rows, 'minutes'));
        return ['rows' => array_values($rows), 'team' => $team];
    }

    /** Απόδοση ανά τμήμα· κάθε ticket ανήκει σε ένα τμήμα, άρα μετρά μία φορά. Σύνολο: όλα τα tickets. */
    public static function departments(array $f): array
    {
        [$w, $p] = self::where($f);
        $range = [$f['start'], $f['end']];
        $csat = [];
        foreach (db()->all("SELECT t.department_id AS k, COUNT(*) AS n, AVG(s.score) AS avg FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
            WHERE {$w} AND s.answered_at >= ? AND s.answered_at < ? AND s.score IS NOT NULL GROUP BY t.department_id", array_merge($p, $range)) as $r) {
            $csat[(string) $r['k']] = $r;
        }
        $rows = [];
        foreach (db()->all('SELECT t.department_id AS k, ' . self::metricSql() . " FROM tickets t WHERE {$w} GROUP BY t.department_id", array_merge(self::metricParams($f), $p)) as $r) {
            $m = self::metricRow($r);
            if (!$m['open_now'] && !$m['created'] && !$m['resolved']) {
                continue;
            }
            $c = $csat[(string) $r['k']] ?? null;
            $m['csat_n'] = $c ? (int) $c['n'] : 0;
            $m['csat_avg'] = $c ? round((float) $c['avg'], 2) : null;
            $rows[] = ['id' => $r['k'] === null ? null : (int) $r['k'], 'name' => $r['k'] === null ? 'Χωρίς τμήμα' : Lists::name('departments', $r['k'], '#' . $r['k'])] + $m;
        }
        usort($rows, static fn ($a, $b) => [$a['id'] === null, -$a['created']] <=> [$b['id'] === null, -$b['created']]);
        $total = self::metricRow(db()->first('SELECT ' . self::metricSql() . " FROM tickets t WHERE {$w}", array_merge(self::metricParams($f), $p)) ?: []);
        $c = db()->first("SELECT COUNT(*) AS n, AVG(s.score) AS avg FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
            WHERE {$w} AND s.answered_at >= ? AND s.answered_at < ? AND s.score IS NOT NULL", array_merge($p, $range)) ?: [];
        $total['csat_n'] = (int) ($c['n'] ?? 0);
        $total['csat_avg'] = $total['csat_n'] ? round((float) $c['avg'], 2) : null;
        return ['rows' => $rows, 'total' => $total];
    }

    // ================================================================== SLA & CSAT

    /** Τήρηση SLA ανά προτεραιότητα (tickets του διαστήματος με πολιτική SLA) */
    public static function slaByPriority(array $f): array
    {
        [$w, $p] = self::where($f);
        $rows = [];
        foreach (db()->all("SELECT t.priority_id AS k, COUNT(*) AS n, SUM(t.sla_breached > 0) AS breached,
                AVG(CASE WHEN t.first_responded_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_at, t.first_responded_at) END) AS frt,
                SUM(t.first_response_due IS NOT NULL AND t.first_responded_at IS NOT NULL AND t.first_responded_at <= t.first_response_due) AS fr_met,
                SUM(t.first_response_due IS NOT NULL AND t.first_responded_at IS NOT NULL) AS fr_n
            FROM tickets t WHERE {$w} AND t.created_at >= ? AND t.created_at < ? AND t.sla_policy_id IS NOT NULL GROUP BY t.priority_id", array_merge($p, [$f['start'], $f['end']])) as $r) {
            $n = (int) $r['n'];
            $prio = $r['k'] !== null ? (Lists::get('priorities')[(int) $r['k']] ?? null) : null;
            $rows[] = [
                'id' => $r['k'] === null ? null : (int) $r['k'], 'name' => $prio['name'] ?? ($r['k'] === null ? 'Χωρίς προτεραιότητα' : '#' . $r['k']),
                'weight' => (int) ($prio['weight'] ?? 0), 'total' => $n, 'breached' => (int) $r['breached'],
                'pct' => $n ? round(100 * ($n - (int) $r['breached']) / $n, 1) : null,
                'fr_pct' => (int) $r['fr_n'] ? round(100 * (int) $r['fr_met'] / (int) $r['fr_n'], 1) : null,
                'frt' => $r['frt'] !== null ? (float) $r['frt'] : null,
            ];
        }
        usort($rows, static fn ($a, $b) => $b['weight'] <=> $a['weight'] ?: strcmp($a['name'], $b['name']));
        return $rows;
    }

    /** Πρόσφατες παραβιάσεις SLA του διαστήματος */
    public static function recentBreaches(array $f, int $limit = 8): array
    {
        [$w, $p] = self::where($f);
        return db()->all("SELECT t.id, t.number, t.subject, t.priority_id, t.status_category, t.created_at, t.assignee_id, u.name AS assignee_name
            FROM tickets t LEFT JOIN users u ON u.id = t.assignee_id
            WHERE {$w} AND t.sla_breached > 0 AND t.created_at >= ? AND t.created_at < ? ORDER BY t.created_at DESC LIMIT " . max(1, $limit), array_merge($p, [$f['start'], $f['end']]));
    }

    /** Κατανομή βαθμολογιών (1–5) και πρόσφατα σχόλια */
    public static function csat(array $f, int $limit = 6): array
    {
        [$w, $p] = self::where($f);
        $range = [$f['start'], $f['end']];
        $dist = array_fill(1, 5, 0);
        foreach (db()->all("SELECT s.score, COUNT(*) AS n FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
            WHERE {$w} AND s.answered_at >= ? AND s.answered_at < ? AND s.score BETWEEN 1 AND 5 GROUP BY s.score", array_merge($p, $range)) as $r) {
            $dist[(int) $r['score']] = (int) $r['n'];
        }
        $comments = db()->all("SELECT s.score, s.comment, s.answered_at, t.id AS ticket_id, t.number, t.subject FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
            WHERE {$w} AND s.answered_at >= ? AND s.answered_at < ? AND s.comment IS NOT NULL AND s.comment <> '' ORDER BY s.score ASC, s.answered_at DESC LIMIT " . max(1, $limit), array_merge($p, $range));
        return ['dist' => $dist, 'comments' => $comments];
    }

    // ================================================================== πίνακας ελέγχου (widgets)

    /** Μετρητές «τώρα» για την αρχική οθόνη (ορατά tickets) */
    public static function snapshot(int $uid): array
    {
        [$w, $p] = self::where([]);
        $r = db()->first('SELECT SUM(' . self::OPEN . ') AS open_now, SUM(' . self::OPEN . ' AND t.assignee_id IS NULL) AS unassigned,
                SUM(' . self::OPEN . ' AND (t.sla_breached > 0 OR COALESCE(t.next_response_due, t.resolution_due, t.due_at) < NOW())) AS overdue,
                SUM(' . self::OPEN . ' AND ' . Assignees::sql('t') . ') AS mine,
                SUM(t.created_at >= CURDATE()) AS today_new, SUM(t.resolved_at >= CURDATE()) AS today_resolved
            FROM tickets t WHERE ' . $w, array_merge([$uid], $p)) ?: [];
        return array_map('intval', $r);
    }

    /** Ανοιχτά tickets ανά υπεύθυνο (κάθε υπεύθυνος μετρά) */
    public static function workload(): array
    {
        [$w, $p] = self::where([]);
        $names = array_column(tenant_members(), 'name', 'id');
        $out = [];
        foreach (db()->all('SELECT a.user_id, COUNT(*) AS n, SUM(t.sla_breached > 0 OR COALESCE(t.next_response_due, t.resolution_due, t.due_at) < NOW()) AS late
            FROM ticket_assignees a JOIN tickets t ON t.id = a.ticket_id WHERE ' . $w . ' AND ' . self::OPEN . ' GROUP BY a.user_id ORDER BY n DESC', $p) as $r) {
            $out[] = ['user_id' => (int) $r['user_id'], 'name' => $names[(int) $r['user_id']] ?? '#' . $r['user_id'], 'open' => (int) $r['n'], 'late' => (int) $r['late']];
        }
        return $out;
    }

    // ================================================================== μορφοποίηση

    /** Διάρκεια από λεπτά: «45 λ», «3,5 ώ», «2,1 ημ» */
    public static function duration(?float $min): string
    {
        if ($min === null) {
            return '—';
        }
        if ($min < 60) {
            return number_el(round($min)) . ' λ';
        }
        if ($min < 48 * 60) {
            return number_el($min / 60, $min < 600 ? 1 : 0) . ' ώ';
        }
        return number_el($min / 1440, 1) . ' ημ';
    }

    /** Μεταβολή έναντι προηγούμενου διαστήματος: ['text','dir' (up|down|flat),'good' (?bool)] */
    public static function delta(int|float|null $cur, int|float|null $prev, bool $higherIsBetter = true, bool $points = false): ?array
    {
        if ($cur === null || $prev === null) {
            return null;
        }
        if ($points) {
            $d = round($cur - $prev, 1);
            $text = ($d > 0 ? '+' : ($d < 0 ? '−' : '±')) . number_el(abs($d), 1) . ' μον.';
        } else {
            if ((float) $prev === 0.0) {
                return (float) $cur === 0.0 ? ['text' => '±0%', 'dir' => 'flat', 'good' => null] : ['text' => 'νέο', 'dir' => 'up', 'good' => $higherIsBetter];
            }
            $d = round(100 * ($cur - $prev) / $prev);
            $text = ($d > 0 ? '+' : ($d < 0 ? '−' : '±')) . number_el(abs($d)) . '%';
        }
        $dir = $d > 0 ? 'up' : ($d < 0 ? 'down' : 'flat');
        return ['text' => $text, 'dir' => $dir, 'good' => $dir === 'flat' ? null : (($dir === 'up') === $higherIsBetter)];
    }

    private static function avg(array $v): ?float
    {
        return $v ? array_sum($v) / count($v) : null;
    }

    private static function median(array $v): ?float
    {
        if (!$v) {
            return null;
        }
        sort($v);
        $n = count($v);
        return $n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    }
}

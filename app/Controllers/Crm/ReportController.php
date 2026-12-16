<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Database;
use App\Crm\Lists;
use App\Crm\Scope;
use DateTimeImmutable;

/**
 * Αναφορές πωλήσεων: έσοδα ανά μήνα, απόδοση ανά υπεύθυνο, πηγές, λόγοι απώλειας,
 * σταθμισμένη πρόβλεψη και δραστηριότητες. Όλα tenant-filtered + Scope.
 */
final class ReportController extends CrmController
{
    public const PRESETS = [
        'this_month'   => 'Αυτός ο μήνας',
        'last_month'   => 'Προηγούμενος μήνας',
        'this_quarter' => 'Αυτό το τρίμηνο',
        'this_year'    => 'Φέτος',
        'last_12'      => 'Τελευταίοι 12 μήνες',
        'custom'       => 'Προσαρμοσμένο',
    ];

    private const MONTHS_SHORT = [1 => 'Ιαν', 'Φεβ', 'Μάρ', 'Απρ', 'Μάι', 'Ιούν', 'Ιούλ', 'Αύγ', 'Σεπ', 'Οκτ', 'Νοέ', 'Δεκ'];
    private const MONTHS_LONG = [1 => 'Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];

    /** "2026-03" → "Μάρ 26" (ή "Μάρτιος 2026") */
    public static function monthLabel(string $ym, bool $long = false): string
    {
        [$y, $m] = array_map('intval', explode('-', $ym) + [1 => 1]);
        return $long ? self::MONTHS_LONG[$m] . ' ' . $y : self::MONTHS_SHORT[$m] . ' ' . substr((string) $y, -2);
    }

    public function index(): void
    {
        $f = $this->filters();
        $tid = $this->tid();
        [$dw, $dp] = $this->dealWhere($f);
        $closed = ' AND d.closed_at >= ? AND d.closed_at < ?';
        $cp = [$f['from'] . ' 00:00:00', $f['toExcl'] . ' 00:00:00'];

        // ------------------------------------------------ Σύνοψη
        $sum = db()->first(
            "SELECT COUNT(CASE WHEN d.status = 'won' THEN 1 END) won_n,
                    COALESCE(SUM(CASE WHEN d.status = 'won' THEN d.amount END), 0) won_total,
                    COUNT(CASE WHEN d.status = 'lost' THEN 1 END) lost_n,
                    COALESCE(SUM(CASE WHEN d.status = 'lost' THEN d.amount END), 0) lost_total,
                    AVG(CASE WHEN d.status = 'won' THEN DATEDIFF(d.closed_at, d.created_at) END) cycle
             FROM crm_deals d WHERE {$dw} AND d.status IN ('won', 'lost'){$closed}",
            [...$dp, ...$cp]
        );
        $open = db()->first(
            "SELECT COUNT(*) n, COALESCE(SUM(d.amount), 0) total, COALESCE(SUM(d.amount * COALESCE(d.probability, s.probability) / 100), 0) weighted
             FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id WHERE {$dw} AND d.status = 'open'",
            $dp
        );
        $wonN = (int) $sum['won_n'];
        $lostN = (int) $sum['lost_n'];
        $summary = [
            'won_n'      => $wonN,
            'won_total'  => (float) $sum['won_total'],
            'lost_n'     => $lostN,
            'lost_total' => (float) $sum['lost_total'],
            'win_rate'   => $wonN + $lostN ? round($wonN / ($wonN + $lostN) * 100, 1) : null,
            'avg_deal'   => $wonN ? (float) $sum['won_total'] / $wonN : null,
            'cycle'      => $sum['cycle'] !== null ? (float) $sum['cycle'] : null,
            'open_n'     => (int) $open['n'],
            'open_total' => (float) $open['total'],
            'weighted'   => (float) $open['weighted'],
        ];

        // ------------------------------------------------ Έσοδα ανά μήνα
        $months = [];
        $cursor = new DateTimeImmutable(substr($f['from'], 0, 7) . '-01');
        $last = substr($f['to'], 0, 7);
        while (($ym = $cursor->format('Y-m')) <= $last && count($months) < 60) {
            $months[$ym] = ['won' => 0.0, 'n' => 0];
            $cursor = $cursor->modify('+1 month');
        }
        foreach (db()->all(
            "SELECT DATE_FORMAT(d.closed_at, '%Y-%m') ym, COUNT(*) n, SUM(d.amount) total
             FROM crm_deals d WHERE {$dw} AND d.status = 'won'{$closed} GROUP BY ym",
            [...$dp, ...$cp]
        ) as $r) {
            if (isset($months[$r['ym']])) {
                $months[$r['ym']] = ['won' => (float) $r['total'], 'n' => (int) $r['n']];
            }
        }
        $byMonth = [
            'type'   => 'bar',
            'money'  => true,
            'labels' => array_map(static fn ($ym) => self::monthLabel((string) $ym), array_keys($months)),
            'series' => [['name' => 'Κερδισμένα έσοδα', 'color' => 'var(--primary)', 'values' => array_column($months, 'won')]],
            'extra'  => ['name' => 'Ευκαιρίες', 'values' => array_column($months, 'n')],
        ];

        // ------------------------------------------------ Πηγές & λόγοι απώλειας
        $bySource = $this->listBreakdown('source', 'd.source_id', "d.status = 'won'", $dw, $dp, $closed, $cp, 'Χωρίς πηγή');
        $lostReasons = $this->listBreakdown('lost_reason', 'd.lost_reason_id', "d.status = 'lost'", $dw, $dp, $closed, $cp, 'Χωρίς αιτιολογία');

        // ------------------------------------------------ Σταθμισμένη πρόβλεψη (επόμενοι 6 μήνες)
        $fMonths = [];
        for ($i = 0; $i < 6; $i++) {
            $fMonths[date('Y-m', strtotime(date('Y-m-01') . " +{$i} months"))] = ['total' => 0.0, 'weighted' => 0.0, 'n' => 0];
        }
        $fStart = date('Y-m-01');
        $fEnd = date('Y-m-01', strtotime(date('Y-m-01') . ' +6 months'));
        foreach (db()->all(
            "SELECT DATE_FORMAT(d.expected_close, '%Y-%m') ym, COUNT(*) n, SUM(d.amount) total,
                    SUM(d.amount * COALESCE(d.probability, s.probability) / 100) weighted
             FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
             WHERE {$dw} AND d.status = 'open' AND d.expected_close >= ? AND d.expected_close < ? GROUP BY ym",
            [...$dp, $fStart, $fEnd]
        ) as $r) {
            if (isset($fMonths[$r['ym']])) {
                $fMonths[$r['ym']] = ['total' => (float) $r['total'], 'weighted' => (float) $r['weighted'], 'n' => (int) $r['n']];
            }
        }
        $overdueClose = db()->first(
            "SELECT COUNT(*) n, COALESCE(SUM(d.amount), 0) total FROM crm_deals d WHERE {$dw} AND d.status = 'open' AND d.expected_close < ?",
            [...$dp, $fStart]
        );
        $forecast = [
            'type'   => 'bar',
            'money'  => true,
            'labels' => array_map(static fn ($ym) => self::monthLabel((string) $ym), array_keys($fMonths)),
            'series' => [
                ['name' => 'Συνολική αξία', 'color' => 'color-mix(in srgb, var(--primary) 35%, transparent)', 'values' => array_column($fMonths, 'total')],
                ['name' => 'Σταθμισμένη', 'color' => 'var(--primary)', 'values' => array_column($fMonths, 'weighted')],
            ],
            'extra'  => ['name' => 'Ευκαιρίες', 'values' => array_column($fMonths, 'n')],
        ];

        // ------------------------------------------------ Δραστηριότητες
        [$aw, $ap] = $this->activityWhere($f);
        $types = activity_types();
        $actByType = [];
        foreach (db()->all("SELECT a.type, COUNT(*) n FROM crm_activities a WHERE {$aw} GROUP BY a.type ORDER BY n DESC", $ap) as $r) {
            $actByType[] = ['label' => $types[$r['type']][0] ?? $r['type'], 'value' => (int) $r['n'], 'color' => $types[$r['type']][2] ?? '#64748b'];
        }
        $actByUser = [];
        foreach (db()->all(
            "SELECT a.assigned_to, u.name, COUNT(*) n FROM crm_activities a LEFT JOIN users u ON u.id = a.assigned_to
             WHERE {$aw} GROUP BY a.assigned_to, u.name ORDER BY n DESC LIMIT 15",
            $ap
        ) as $r) {
            $actByUser[] = ['label' => $r['name'] ?? 'Χωρίς ανάθεση', 'value' => (int) $r['n'], 'color' => 'var(--info)'];
        }

        view('crm/reports/index', [
            'title'       => 'Αναφορές',
            'f'           => $f,
            'pipelines'   => db()->all('SELECT id, name FROM crm_pipelines WHERE tenant_id = ? ORDER BY position, id', [$tid]),
            'summary'     => $summary,
            'byMonth'     => $byMonth,
            'owners'      => $this->ownerRows($f),
            'bySource'    => $bySource,
            'lostReasons' => $lostReasons,
            'forecast'    => $forecast,
            'fTotals'     => ['total' => array_sum(array_column($fMonths, 'total')), 'weighted' => array_sum(array_column($fMonths, 'weighted'))],
            'overdueClose' => ['n' => (int) $overdueClose['n'], 'total' => (float) $overdueClose['total']],
            'actByType'   => $actByType,
            'actByUser'   => $actByUser,
            'actTotal'    => array_sum(array_column($actByType, 'value')),
            'scopeLabel'  => Scope::label(),
            'currency'    => tenant_setting('currency', 'EUR'),
        ]);
    }

    /** CSV: απόδοση ανά υπεύθυνο για το επιλεγμένο διάστημα */
    public function export(): void
    {
        $f = $this->filters();
        $rows = $this->ownerRows($f);
        Audit::log('crm.report_exported', 'Εξαγωγή αναφοράς απόδοσης (' . $f['from'] . ' – ' . $f['to'] . ')');
        $this->csv(
            'crm-report-' . str_replace('-', '', $f['from']) . '-' . str_replace('-', '', $f['to']) . '.csv',
            ['Υπεύθυνος', 'Email', 'Κερδισμένες', 'Έσοδα', 'Χαμένες', 'Win rate %', 'Μέσο μέγεθος', 'Μέσος κύκλος (ημ.)', 'Ανοιχτές', 'Ανοιχτό pipeline', 'Δραστηριότητες'],
            (static function () use ($rows) {
                foreach ($rows as $r) {
                    yield [
                        $r['name'], $r['email'], $r['won_n'], number_format($r['won_total'], 2, ',', ''), $r['lost_n'],
                        $r['win_rate'] !== null ? number_format($r['win_rate'], 1, ',', '') : '',
                        $r['avg_deal'] !== null ? number_format($r['avg_deal'], 2, ',', '') : '',
                        $r['cycle'] !== null ? number_format($r['cycle'], 1, ',', '') : '',
                        $r['open_n'], number_format($r['open_total'], 2, ',', ''), $r['acts'],
                    ];
                }
            })()
        );
    }

    // ------------------------------------------------------------------
    /** Φίλτρα: range (preset) / from / to, pipeline, owner */
    private function filters(): array
    {
        $preset = (string) input('range', 'this_month');
        $preset = isset(self::PRESETS[$preset]) ? $preset : 'this_month';
        $today = new DateTimeImmutable('today');
        $monthStart = $today->modify('first day of this month');
        $qStartMonth = (int) (floor(((int) $today->format('n') - 1) / 3) * 3 + 1);
        $qStart = $today->setDate((int) $today->format('Y'), $qStartMonth, 1);

        [$from, $to] = match ($preset) {
            'last_month'   => [$monthStart->modify('-1 month'), $monthStart->modify('-1 day')],
            'this_quarter' => [$qStart, $qStart->modify('+3 months -1 day')],
            'this_year'    => [$today->setDate((int) $today->format('Y'), 1, 1), $today->setDate((int) $today->format('Y'), 12, 31)],
            'last_12'      => [$monthStart->modify('-11 months'), $monthStart->modify('+1 month -1 day')],
            'custom'       => [self::date((string) input('from', '')) ?? $monthStart, self::date((string) input('to', '')) ?? $today],
            default        => [$monthStart, $monthStart->modify('+1 month -1 day')],
        };
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diff($to)->days > 366 * 5) {
            $from = $to->modify('-5 years');
        }

        $pipeline = $this->relatedOrNull('crm_pipelines', input('pipeline'));
        $owner = $this->memberOrNull(input('owner'));
        return [
            'range'    => $preset,
            'from'     => $from->format('Y-m-d'),
            'to'       => $to->format('Y-m-d'),
            'toExcl'   => $to->modify('+1 day')->format('Y-m-d'),
            'pipeline' => $pipeline,
            'owner'    => $owner,
            'query'    => array_filter([
                'range'    => $preset,
                'from'     => $preset === 'custom' ? $from->format('Y-m-d') : null,
                'to'       => $preset === 'custom' ? $to->format('Y-m-d') : null,
                'pipeline' => $pipeline,
                'owner'    => $owner,
            ]),
        ];
    }

    private static function date(string $v): ?DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $d : null;
    }

    /** @return array{0: string, 1: array} WHERE για crm_deals d (tenant + scope + pipeline + owner) */
    private function dealWhere(array $f): array
    {
        $w = ['d.tenant_id = ?', 'd.deleted_at IS NULL'];
        $p = [$this->tid()];
        [$s, $sp] = $this->scope('d.owner_id');
        $w[] = $s;
        array_push($p, ...$sp);
        if ($f['pipeline']) {
            $w[] = 'd.pipeline_id = ?';
            $p[] = $f['pipeline'];
        }
        if ($f['owner']) {
            $w[] = 'd.owner_id = ?';
            $p[] = $f['owner'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** @return array{0: string, 1: array} WHERE για ολοκληρωμένες δραστηριότητες a στο διάστημα */
    private function activityWhere(array $f): array
    {
        $w = ['a.tenant_id = ?', 'a.done_at >= ?', 'a.done_at < ?', "a.type <> 'note'"];
        $p = [$this->tid(), $f['from'] . ' 00:00:00', $f['toExcl'] . ' 00:00:00'];
        [$s, $sp] = $this->scope('a.assigned_to', 'a.created_by');
        $w[] = $s;
        array_push($p, ...$sp);
        if ($f['owner']) {
            $w[] = 'a.assigned_to = ?';
            $p[] = $f['owner'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** Κατανομή ποσών ανά τιμή λίστας (source / lost_reason) */
    private function listBreakdown(string $list, string $col, string $statusSql, string $dw, array $dp, string $closed, array $cp, string $emptyLabel): array
    {
        $items = [];
        foreach (Lists::get($list) as $li) {
            $items[(int) $li['id']] = $li;
        }
        $out = [];
        foreach (db()->all(
            "SELECT {$col} AS item_id, COUNT(*) n, SUM(d.amount) total FROM crm_deals d
             WHERE {$dw} AND {$statusSql}{$closed} GROUP BY {$col} ORDER BY total DESC, n DESC",
            [...$dp, ...$cp]
        ) as $r) {
            $li = $items[(int) $r['item_id']] ?? null;
            $out[] = [
                'label' => $li['label'] ?? $emptyLabel,
                'color' => $li['color'] ?? '#94a3b8',
                'n'     => (int) $r['n'],
                'total' => (float) $r['total'],
            ];
        }
        return $out;
    }

    /** Πίνακας απόδοσης ανά υπεύθυνο */
    private function ownerRows(array $f): array
    {
        [$dw, $dp] = $this->dealWhere($f);
        $rows = [];
        $blank = static fn () => [
            'won_n' => 0, 'won_total' => 0.0, 'lost_n' => 0, 'cycle' => null, 'open_n' => 0, 'open_total' => 0.0, 'acts' => 0,
        ];

        foreach (db()->all(
            "SELECT d.owner_id, COUNT(CASE WHEN d.status = 'won' THEN 1 END) won_n,
                    COALESCE(SUM(CASE WHEN d.status = 'won' THEN d.amount END), 0) won_total,
                    COUNT(CASE WHEN d.status = 'lost' THEN 1 END) lost_n,
                    AVG(CASE WHEN d.status = 'won' THEN DATEDIFF(d.closed_at, d.created_at) END) cycle
             FROM crm_deals d WHERE {$dw} AND d.status IN ('won', 'lost') AND d.closed_at >= ? AND d.closed_at < ?
             GROUP BY d.owner_id",
            [...$dp, $f['from'] . ' 00:00:00', $f['toExcl'] . ' 00:00:00']
        ) as $r) {
            $k = (int) $r['owner_id'];
            $rows[$k] = array_merge($rows[$k] ?? $blank(), [
                'won_n' => (int) $r['won_n'], 'won_total' => (float) $r['won_total'], 'lost_n' => (int) $r['lost_n'],
                'cycle' => $r['cycle'] !== null ? (float) $r['cycle'] : null,
            ]);
        }
        foreach (db()->all("SELECT d.owner_id, COUNT(*) n, SUM(d.amount) total FROM crm_deals d WHERE {$dw} AND d.status = 'open' GROUP BY d.owner_id", $dp) as $r) {
            $k = (int) $r['owner_id'];
            $rows[$k] = array_merge($rows[$k] ?? $blank(), ['open_n' => (int) $r['n'], 'open_total' => (float) $r['total']]);
        }
        [$aw, $ap] = $this->activityWhere($f);
        foreach (db()->all("SELECT a.assigned_to, COUNT(*) n FROM crm_activities a WHERE {$aw} GROUP BY a.assigned_to", $ap) as $r) {
            $k = (int) $r['assigned_to'];
            $rows[$k] = array_merge($rows[$k] ?? $blank(), ['acts' => (int) $r['n']]);
        }

        $ids = array_values(array_filter(array_keys($rows)));
        $users = [];
        if ($ids) {
            foreach (db()->all('SELECT id, name, email FROM users WHERE id IN (' . Database::in($ids) . ')', $ids) as $u) {
                $users[(int) $u['id']] = $u;
            }
        }
        $out = [];
        foreach ($rows as $k => $r) {
            $closedN = $r['won_n'] + $r['lost_n'];
            $out[] = $r + [
                'owner_id' => $k ?: null,
                'name'     => $k ? ($users[$k]['name'] ?? 'Χρήστης #' . $k) : 'Χωρίς υπεύθυνο',
                'email'    => $k ? ($users[$k]['email'] ?? '') : '',
                'win_rate' => $closedN ? round($r['won_n'] / $closedN * 100, 1) : null,
                'avg_deal' => $r['won_n'] ? $r['won_total'] / $r['won_n'] : null,
            ];
        }
        usort($out, static fn ($a, $b) => [$b['won_total'], $b['open_total'], $b['acts']] <=> [$a['won_total'], $a['open_total'], $a['acts']]);
        return $out;
    }
}

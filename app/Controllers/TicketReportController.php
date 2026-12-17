<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Crm\CrmController;
use App\Core\Audit;
use App\Tickets\Lists;
use App\Tickets\Reports;
use App\Tickets\Setup;

/**
 * Αναφορές tickets: δείκτες με σύγκριση, τάση, κατανομές, ομάδα, τμήματα, SLA, CSAT, ηλικία, ώρες αιχμής.
 * Βλ. App\Tickets\Reports για τους κανόνες μέτρησης.
 */
final class TicketReportController extends CrmController
{
    public const EXPORTS = ['agents' => 'Συνεργάτες', 'departments' => 'Τμήματα', 'trend' => 'Τάση'];

    public function index(): void
    {
        $this->authorize('tickets.reports');
        Setup::ensure($this->tid());
        $f = Reports::filters($_GET);
        $breakdowns = [];
        foreach (array_keys(Reports::BREAKDOWNS) as $dim) {
            $breakdowns[$dim] = Reports::breakdown($f, $dim);
        }
        view('tickets/reports', [
            'title'       => 'Αναφορές tickets',
            'f'           => $f,
            'kpis'        => Reports::kpis($f),
            'trend'       => Reports::trend($f),
            'breakdowns'  => $breakdowns,
            'agents'      => Reports::agents($f),
            'departments' => Reports::departments($f),
            'sla'         => Reports::slaByPriority($f),
            'breaches'    => Reports::recentBreaches($f),
            'csat'        => Reports::csat($f),
            'aging'       => Reports::aging($f),
            'heatmap'     => Reports::heatmap($f),
            'lists'       => [
                'departments' => Lists::get('departments'), 'priorities' => Lists::get('priorities'), 'types' => Lists::get('types'),
            ],
        ]);
    }

    public function export(): void
    {
        $this->authorize('tickets.reports');
        Setup::ensure($this->tid());
        $f = Reports::filters($_GET);
        $section = (string) input('section', 'agents');
        if (!isset(self::EXPORTS[$section])) {
            abort(404);
        }
        Audit::log('tickets.report_exported', 'Εξαγωγή αναφοράς tickets: ' . self::EXPORTS[$section] . " ({$f['from']} – {$f['to']})", null, null, ['section' => $section] + $f['query']);
        $name = "tickets-{$section}-{$f['from']}-{$f['to']}.csv";
        $num = static fn (?float $v, int $d = 1): string => $v === null ? '' : number_format($v, $d, ',', '');
        $perf = static fn (array $r): array => [
            $r['open_now'], $r['created'], $r['resolved'],
            $num($r['frt'] !== null ? $r['frt'] / 60 : null), $num($r['res'] !== null ? $r['res'] / 60 : null),
            $r['sla_total'], $r['sla_breached'], $num($r['sla_pct']),
            $r['csat_n'], $num($r['csat_avg'], 2),
        ];
        $perfHead = ['Ανοιχτά τώρα', 'Νέα', 'Επιλυμένα', 'Μ.Ο. πρώτης απάντησης (ώρες)', 'Μ.Ο. επίλυσης (ώρες)', 'Με SLA', 'Παραβιάσεις SLA', 'Τήρηση SLA %', 'Απαντήσεις CSAT', 'Μ.Ο. CSAT'];

        if ($section === 'agents') {
            $a = Reports::agents($f);
            $rows = array_map(static fn ($r) => [$r['name'], ...$perf($r), $r['replies'], $num($r['minutes'] / 60)], $a['rows']);
            $rows[] = ['Σύνολο ομάδας (κάθε ticket μία φορά)', ...$perf($a['team']), $a['team']['replies'], $num($a['team']['minutes'] / 60)];
            $this->csv($name, ['Συνεργάτης', ...$perfHead, 'Απαντήσεις', 'Χρόνος εργασίας (ώρες)'], $rows);
        }
        if ($section === 'departments') {
            $d = Reports::departments($f);
            $rows = array_map(static fn ($r) => [$r['name'], ...$perf($r)], $d['rows']);
            $rows[] = ['Σύνολο', ...$perf($d['total'])];
            $this->csv($name, ['Τμήμα', ...$perfHead], $rows);
        }
        $t = Reports::trend($f);
        $rows = [];
        foreach ($t['keys'] as $i => $k) {
            $rows[] = [$k, $t['created'][$i], $t['resolved'][$i], $num($t['frt_hours'][$i])];
        }
        $this->csv($name, ['Διάστημα από', 'Νέα', 'Επιλυμένα', 'Μ.Ο. πρώτης απάντησης (ώρες)'], $rows);
    }
}

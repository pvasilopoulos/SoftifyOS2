<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Crm\Scope;

/**
 * Επισκόπηση CRM: KPIs, ατζέντα, funnel, έσοδα, top performers.
 * Όλα φιλτράρονται με tenant + ορατότητα (Scope) και κρύβονται χωρίς το αντίστοιχο δικαίωμα.
 */
final class DashboardController extends CrmController
{
    public function index(): void
    {
        $tid = $this->tid();
        $canDeals = can('crm.deals.view');
        $canActs = can('crm.activities.view');
        $canInvoices = can('crm.invoices.view');
        $canContacts = can('crm.contacts.view');

        $monthStart = date('Y-m-01 00:00:00');
        $lastMonthStart = date('Y-m-01 00:00:00', strtotime('first day of last month'));
        $kpi = [];
        $funnel = null;
        $topPerformers = $recentDeals = $closingSoon = [];

        if ($canDeals) {
            [$ds, $dp] = $this->scope('d.owner_id');
            $base = "FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
                     WHERE d.tenant_id = ? AND d.deleted_at IS NULL AND {$ds}";
            $bp = [$tid, ...$dp];

            $open = db()->first(
                "SELECT COUNT(*) n, COALESCE(SUM(d.amount), 0) total,
                        COALESCE(SUM(d.amount * COALESCE(d.probability, s.probability) / 100), 0) weighted
                 {$base} AND d.status = 'open'",
                $bp
            );
            $won = db()->first(
                "SELECT COALESCE(SUM(CASE WHEN d.closed_at >= ? THEN d.amount END), 0) this_month,
                        COALESCE(SUM(CASE WHEN d.closed_at >= ? AND d.closed_at < ? THEN d.amount END), 0) last_month,
                        COUNT(CASE WHEN d.closed_at >= ? THEN 1 END) this_count
                 {$base} AND d.status = 'won' AND d.closed_at >= ?",
                [$monthStart, $lastMonthStart, $monthStart, $monthStart, ...$bp, $lastMonthStart]
            );
            $rate = db()->first(
                "SELECT COUNT(CASE WHEN d.status = 'won' THEN 1 END) won, COUNT(CASE WHEN d.status = 'lost' THEN 1 END) lost
                 {$base} AND d.status IN ('won', 'lost') AND d.closed_at >= ?",
                [...$bp, date('Y-m-d H:i:s', strtotime('-90 days'))]
            );
            $closed = (int) $rate['won'] + (int) $rate['lost'];
            $kpi['open_value'] = (float) $open['total'];
            $kpi['open_count'] = (int) $open['n'];
            $kpi['weighted'] = (float) $open['weighted'];
            $kpi['won_month'] = (float) $won['this_month'];
            $kpi['won_month_count'] = (int) $won['this_count'];
            $kpi['won_last'] = (float) $won['last_month'];
            $kpi['won_change'] = $kpi['won_last'] > 0 ? round(($kpi['won_month'] - $kpi['won_last']) / $kpi['won_last'] * 100) : null;
            $kpi['win_rate'] = $closed ? round((int) $rate['won'] / $closed * 100) : null;
            $kpi['win_won'] = (int) $rate['won'];
            $kpi['win_closed'] = $closed;

            // Funnel προεπιλεγμένου pipeline (ανοιχτά στάδια)
            $pipeline = db()->first('SELECT id, name FROM crm_pipelines WHERE tenant_id = ? ORDER BY is_default DESC, position, id LIMIT 1', [$tid]);
            if ($pipeline) {
                $stages = db()->all(
                    "SELECT s.id, s.name, s.color, s.probability, COUNT(d.id) n, COALESCE(SUM(d.amount), 0) total
                     FROM crm_stages s
                     LEFT JOIN crm_deals d ON d.stage_id = s.id AND d.tenant_id = s.tenant_id AND d.deleted_at IS NULL AND d.status = 'open' AND {$ds}
                     WHERE s.tenant_id = ? AND s.pipeline_id = ? AND s.kind = 'open'
                     GROUP BY s.id, s.name, s.color, s.probability, s.position
                     ORDER BY s.position, s.id",
                    [...$dp, $tid, $pipeline['id']]
                );
                $funnel = ['pipeline' => $pipeline, 'stages' => $stages];
            }

            $quarterStart = date('Y-m-d 00:00:00', mktime(0, 0, 0, (int) (floor(((int) date('n') - 1) / 3) * 3 + 1), 1, (int) date('Y')));
            $topPerformers = db()->all(
                "SELECT d.owner_id, u.name, u.email, COUNT(*) n, SUM(d.amount) total
                 FROM crm_deals d LEFT JOIN users u ON u.id = d.owner_id
                 WHERE d.tenant_id = ? AND d.deleted_at IS NULL AND d.status = 'won' AND d.closed_at >= ? AND {$ds}
                 GROUP BY d.owner_id, u.name, u.email ORDER BY total DESC LIMIT 5",
                [$tid, $quarterStart, ...$dp]
            );
            $dealSelect = "SELECT d.id, d.title, d.amount, d.currency, d.status, d.expected_close, d.created_at,
                                  COALESCE(d.probability, s.probability) AS prob,
                                  s.name AS stage_name, s.color AS stage_color, u.name AS owner_name, u.email AS owner_email,
                                  co.name AS company_name
                           FROM crm_deals d JOIN crm_stages s ON s.id = d.stage_id AND s.tenant_id = d.tenant_id
                           LEFT JOIN users u ON u.id = d.owner_id
                           LEFT JOIN crm_companies co ON co.id = d.company_id AND co.tenant_id = d.tenant_id
                           WHERE d.tenant_id = ? AND d.deleted_at IS NULL AND {$ds}";
            $recentDeals = db()->all("{$dealSelect} ORDER BY d.created_at DESC, d.id DESC LIMIT 6", $bp);
            $closingSoon = db()->all(
                "{$dealSelect} AND d.status = 'open' AND d.expected_close BETWEEN ? AND ? ORDER BY d.expected_close, d.amount DESC LIMIT 8",
                [...$bp, date('Y-m-d'), date('Y-m-d', strtotime('+30 days'))]
            );
        }

        if ($canContacts) {
            [$cs, $cp] = $this->scope('owner_id');
            $kpi['new_contacts'] = (int) db()->value(
                "SELECT COUNT(*) FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL AND created_at >= ? AND {$cs}",
                [$tid, $monthStart, ...$cp]
            );
            $kpi['new_contacts_last'] = (int) db()->value(
                "SELECT COUNT(*) FROM crm_contacts WHERE tenant_id = ? AND deleted_at IS NULL AND created_at >= ? AND created_at < ? AND {$cs}",
                [$tid, $lastMonthStart, $monthStart, ...$cp]
            );
        }

        $agenda = [];
        $agendaCount = 0;
        if ($canActs) {
            [$as, $ap] = $this->scope('a.assigned_to', 'a.created_by');
            $kpi['overdue'] = (int) db()->value(
                "SELECT COUNT(*) FROM crm_activities a WHERE a.tenant_id = ? AND a.done_at IS NULL AND a.due_at < ? AND {$as}",
                [$tid, now(), ...$ap]
            );
            $me = $this->userId();
            $rows = db()->all(
                'SELECT ' . ActivityController::ROW_SELECT . ' FROM crm_activities a ' . ActivityController::ROW_JOINS . "
                 WHERE a.tenant_id = ? AND a.done_at IS NULL AND a.type <> 'note' AND a.due_at IS NOT NULL AND a.due_at < ?
                   AND (a.assigned_to = ? OR (a.assigned_to IS NULL AND a.created_by = ?)) AND {$as}
                 ORDER BY a.due_at, a.id LIMIT 40",
                [$tid, date('Y-m-d 00:00:00', strtotime('+8 days')), $me, $me, ...$ap]
            );
            $today = date('Y-m-d');
            $labels = ['overdue' => 'Ληξιπρόθεσμες', 'today' => 'Σήμερα', 'week' => 'Επόμενες 7 ημέρες'];
            foreach ($rows as $r) {
                $day = substr((string) $r['due_at'], 0, 10);
                $key = strtotime((string) $r['due_at']) < time() ? 'overdue' : ($day === $today ? 'today' : 'week');
                $agenda[$key] ??= ['label' => $labels[$key], 'items' => []];
                $agenda[$key]['items'][] = $r;
            }
            uksort($agenda, static fn ($x, $y) => array_search($x, array_keys($labels), true) <=> array_search($y, array_keys($labels), true));
            $agendaCount = count($rows);
        }

        // Έσοδα 12 μηνών: κερδισμένες ευκαιρίες (closed_at) + εξοφλημένα τιμολόγια (paid_at)
        $revenue = [];
        if ($canDeals || $canInvoices) {
            $from = date('Y-m-01', strtotime(date('Y-m-01') . ' -11 months'));
            $months = [];
            for ($i = 0; $i < 12; $i++) {
                $ym = date('Y-m', strtotime("{$from} +{$i} months"));
                $months[$ym] = ['label' => ReportController::monthLabel($ym), 'won' => 0.0, 'paid' => 0.0];
            }
            if ($canDeals) {
                [$ds, $dp] = $this->scope('d.owner_id');
                foreach (db()->all(
                    "SELECT DATE_FORMAT(d.closed_at, '%Y-%m') ym, SUM(d.amount) total FROM crm_deals d
                     WHERE d.tenant_id = ? AND d.deleted_at IS NULL AND d.status = 'won' AND d.closed_at >= ? AND {$ds} GROUP BY ym",
                    [$tid, $from, ...$dp]
                ) as $r) {
                    if (isset($months[$r['ym']])) {
                        $months[$r['ym']]['won'] = (float) $r['total'];
                    }
                }
            }
            if ($canInvoices) {
                [$is, $ip] = $this->scope('i.owner_id');
                foreach (db()->all(
                    "SELECT DATE_FORMAT(i.paid_at, '%Y-%m') ym, SUM(i.total) total FROM crm_documents i
                     WHERE i.tenant_id = ? AND i.type = 'invoice' AND i.status = 'paid' AND i.deleted_at IS NULL AND i.paid_at >= ? AND {$is} GROUP BY ym",
                    [$tid, $from, ...$ip]
                ) as $r) {
                    if (isset($months[$r['ym']])) {
                        $months[$r['ym']]['paid'] = (float) $r['total'];
                    }
                }
            }
            $series = [];
            if ($canDeals) {
                $series[] = ['name' => 'Κερδισμένες ευκαιρίες', 'color' => 'var(--primary)', 'values' => array_column($months, 'won')];
            }
            if ($canInvoices) {
                $series[] = ['name' => 'Εξοφλημένα τιμολόγια', 'color' => 'var(--success)', 'values' => array_column($months, 'paid')];
            }
            $revenue = [
                'type'   => 'bar',
                'money'  => true,
                'labels' => array_column($months, 'label'),
                'series' => $series,
                'totals' => array_map('array_sum', array_column($series, 'values')),
            ];
        }

        view('crm/dashboard/index', [
            'title'         => 'Επισκόπηση CRM',
            'scopeLabel'    => Scope::label(),
            'canDeals'      => $canDeals,
            'canActs'       => $canActs,
            'canInvoices'   => $canInvoices,
            'canContacts'   => $canContacts,
            'kpi'           => $kpi,
            'agenda'        => $agenda,
            'agendaCount'   => $agendaCount,
            'funnel'        => $funnel,
            'revenue'       => $revenue,
            'topPerformers' => $topPerformers,
            'recentDeals'   => $recentDeals,
            'closingSoon'   => $closingSoon,
            'currency'      => tenant_setting('currency', 'EUR'),
        ]);
    }
}

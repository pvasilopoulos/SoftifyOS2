<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Notifications\Notifier;
use RuntimeException;

/**
 * Συμβόλαια υποστήριξης πελατών: τράπεζα ωρών (συνολικά / ανά μήνα / ανά έτος), τιμή ώρας και υπέρβασης,
 * SLA του συμβολαίου, ειδοποίηση όταν καταναλωθεί ένα ποσοστό των ωρών.
 *
 * Ο χρόνος που καταγράφεται σε ticket με συμβόλαιο «χρεώνεται» πρώτα στην τράπεζα ωρών (χωρίς χρέωση)·
 * ό,τι περισσεύει τιμολογείται με την τιμή υπέρβασης (on_exhausted = overage) ή δεν χρεώνεται (free).
 * Συμβόλαιο χωρίς ώρες (hours_included = 0) τιμολογεί όλο τον χρόνο με την τιμή ώρας του.
 */
final class Contracts
{
    public const PERIODS = ['total' => 'Για όλη τη διάρκεια', 'monthly' => 'Ανά μήνα', 'yearly' => 'Ανά έτος'];
    public const STATUSES = ['active' => 'Ενεργό', 'suspended' => 'Σε αναστολή', 'expired' => 'Έληξε'];
    public const ON_EXHAUSTED = ['overage' => 'Χρέωση υπέρβασης', 'free' => 'Χωρίς χρέωση (σταθερή τιμή)'];

    public static function find(int $id, int $tid): ?array
    {
        return db()->first('SELECT c.*, co.name AS company_name FROM ticket_contracts c LEFT JOIN crm_companies co ON co.id = c.company_id
            WHERE c.id = ? AND c.tenant_id = ?', [$id, $tid]);
    }

    /** Συμβόλαια ενός πελάτη (ενεργά πρώτα) */
    public static function forCompany(int $tid, ?int $companyId, bool $activeOnly = false): array
    {
        if (!$companyId) {
            return [];
        }
        $rows = db()->all("SELECT * FROM ticket_contracts WHERE tenant_id = ? AND company_id = ? ORDER BY status = 'active' DESC, starts_on DESC, id DESC", [$tid, $companyId]);
        return $activeOnly ? array_values(array_filter($rows, static fn ($c) => self::isActive($c))) : $rows;
    }

    /** Ενεργό σήμερα (κατάσταση active και μέσα στο διάστημα ισχύος) */
    public static function isActive(array $c, ?string $date = null): bool
    {
        $date ??= date('Y-m-d');
        return $c['status'] === 'active' && (!$c['starts_on'] || $c['starts_on'] <= $date) && (!$c['ends_on'] || $c['ends_on'] >= $date);
    }

    /** Το συμβόλαιο που συνδέεται αυτόματα σε νέο ticket του πελάτη (μόνο αν είναι ένα το ενεργό) */
    public static function autoFor(int $tid, ?int $companyId): ?int
    {
        if (!$companyId || Setup::get('contract_auto', $tid) !== '1') {
            return null;
        }
        $active = self::forCompany($tid, $companyId, true);
        return count($active) === 1 ? (int) $active[0]['id'] : null;
    }

    /** Αρχή της τρέχουσας περιόδου της τράπεζας ωρών (null = από την αρχή) */
    public static function periodStart(array $c, ?string $date = null): ?string
    {
        $date ??= date('Y-m-d');
        $start = match ($c['period'] ?? 'total') {
            'monthly' => substr($date, 0, 7) . '-01',
            'yearly'  => substr($date, 0, 4) . '-01-01',
            default   => null,
        };
        if ($c['starts_on'] && (!$start || $start < $c['starts_on'])) {
            $start = (string) $c['starts_on'];
        }
        return $start;
    }

    public static function periodEnd(array $c, ?string $date = null): ?string
    {
        $date ??= date('Y-m-d');
        $end = match ($c['period'] ?? 'total') {
            'monthly' => date('Y-m-t', (int) strtotime($date)),
            'yearly'  => substr($date, 0, 4) . '-12-31',
            default   => null,
        };
        if ($c['ends_on'] && (!$end || $end > $c['ends_on'])) {
            $end = (string) $c['ends_on'];
        }
        return $end;
    }

    /** Λεπτά που χρεώθηκαν στην τράπεζα ωρών στην περίοδο της ημερομηνίας (χωρίς τη χρέωση υπέρβασης) */
    public static function usedMinutes(array $c, ?string $date = null): int
    {
        [$sql, $args] = self::periodWhere($c, $date);
        return (int) db()->value("SELECT COALESCE(SUM(minutes), 0) FROM ticket_time_entries WHERE contract_id = ? AND billable = 0{$sql}", array_merge([(int) $c['id']], $args));
    }

    /** Λεπτά υπέρβασης στην περίοδο */
    public static function overageMinutes(array $c, ?string $date = null): int
    {
        [$sql, $args] = self::periodWhere($c, $date);
        return (int) db()->value("SELECT COALESCE(SUM(minutes), 0) FROM ticket_time_entries WHERE contract_id = ? AND billable = 1{$sql}", array_merge([(int) $c['id']], $args));
    }

    private static function periodWhere(array $c, ?string $date): array
    {
        $from = self::periodStart($c, $date);
        $to = self::periodEnd($c, $date);
        $sql = '';
        $args = [];
        if ($from) {
            $sql .= ' AND worked_on >= ?';
            $args[] = $from;
        }
        if ($to) {
            $sql .= ' AND worked_on <= ?';
            $args[] = $to;
        }
        return [$sql, $args];
    }

    public static function includedMinutes(array $c): int
    {
        return (int) round((float) $c['hours_included'] * 60);
    }

    /** Σύνοψη για προβολή: [included, used, left, overage, percent] σε λεπτά */
    public static function usage(array $c, ?string $date = null): array
    {
        $inc = self::includedMinutes($c);
        $used = self::usedMinutes($c, $date);
        $over = self::overageMinutes($c, $date);
        return [
            'included' => $inc,
            'used'     => $used,
            'left'     => max(0, $inc - $used),
            'overage'  => $over,
            'percent'  => $inc > 0 ? (int) min(999, round(($used + $over) * 100 / $inc)) : 0,
        ];
    }

    /** Τιμή ώρας του συμβολαίου (ή του οργανισμού) */
    public static function rate(?array $c, int $tid): string
    {
        $r = $c ? (float) $c['hourly_rate'] : 0.0;
        return number_format($r > 0 ? $r : (float) Setup::get('hourly_rate', $tid), 2, '.', '');
    }

    public static function overageRate(array $c, int $tid): string
    {
        return (float) $c['overage_rate'] > 0 ? number_format((float) $c['overage_rate'], 2, '.', '') : self::rate($c, $tid);
    }

    /**
     * Πώς μοιράζεται ένας χρόνος εργασίας στο συμβόλαιο: λίστα από [λεπτά, χρεώσιμο, τιμή].
     * Πρώτα η τράπεζα ωρών της περιόδου, μετά η υπέρβαση.
     */
    public static function split(array $c, int $minutes, string $workedOn, int $tid): array
    {
        $inc = self::includedMinutes($c);
        if ($inc <= 0) {
            return [[$minutes, true, self::rate($c, $tid)]];
        }
        $left = max(0, $inc - self::usedMinutes($c, $workedOn));
        $covered = min($left, $minutes);
        $out = [];
        if ($covered > 0) {
            $out[] = [$covered, false, '0.00'];
        }
        if ($minutes - $covered > 0) {
            $out[] = $c['on_exhausted'] === 'free' ? [$minutes - $covered, false, '0.00'] : [$minutes - $covered, true, self::overageRate($c, $tid)];
        }
        return $out;
    }

    /** Ειδοποίηση μία φορά ανά περίοδο όταν η κατανάλωση φτάσει το όριο */
    public static function checkAlert(array $c, ?int $ticketId = null): bool
    {
        $inc = self::includedMinutes($c);
        $pct = (int) $c['alert_percent'];
        if ($inc <= 0 || $pct <= 0) {
            return false;
        }
        $u = self::usage($c);
        if ($u['percent'] < $pct) {
            return false;
        }
        $start = self::periodStart($c) ?? '1970-01-01';
        if ($c['alerted_at'] && substr((string) $c['alerted_at'], 0, 10) >= $start) {
            return false;
        }
        db()->update('ticket_contracts', ['alerted_at' => now()], 'id = ?', [$c['id']]);
        $company = (string) db()->value('SELECT name FROM crm_companies WHERE id = ?', [$c['company_id']]);
        $users = array_filter([(int) $c['created_by'], $ticketId ? (int) db()->value('SELECT assignee_id FROM tickets WHERE id = ?', [$ticketId]) : 0]);
        if ($users) {
            Notifier::send(array_values(array_unique($users)), 'tickets', 'ticket.contract_hours', [
                'title' => "Συμβόλαιο «{$c['name']}»: {$u['percent']}% των ωρών",
                'body' => "{$company} · χρησιμοποιήθηκαν " . self::hm($u['used'] + $u['overage']) . ' από ' . self::hm($inc),
                'url' => url('/contracts/' . (int) $c['id']), 'icon' => 'clock',
                'entity_type' => 'ticket', 'entity_id' => $ticketId, 'priority' => $u['percent'] >= 100 ? 'high' : 'normal',
            ], (int) $c['tenant_id']);
        }
        return true;
    }

    /** Συμβόλαια που έληξαν → κατάσταση «Έληξε» (καθημερινά από το cron) */
    public static function expire(int $tid): ?string
    {
        $n = db()->query("UPDATE ticket_contracts SET status = 'expired', updated_at = ? WHERE tenant_id = ? AND status = 'active' AND ends_on IS NOT NULL AND ends_on < ?", [now(), $tid, date('Y-m-d')])->rowCount();
        return $n ? "συμβόλαια που έληξαν: {$n}" : null;
    }

    /** Έλεγχος ότι το συμβόλαιο ανήκει στον πελάτη του ticket */
    public static function validFor(int $contractId, array $t): array
    {
        $c = self::find($contractId, (int) $t['tenant_id']);
        if (!$c) {
            throw new RuntimeException('Το συμβόλαιο δεν βρέθηκε.');
        }
        if ((int) $c['company_id'] !== (int) $t['company_id']) {
            throw new RuntimeException('Το συμβόλαιο ανήκει σε άλλον πελάτη.');
        }
        return $c;
    }

    public static function label(array $c): string
    {
        return $c['name'] . (self::isActive($c) ? '' : ' (' . mb_strtolower(self::STATUSES[$c['status']] ?? $c['status']) . ($c['status'] === 'active' ? ', εκτός ισχύος' : '') . ')');
    }

    public static function hm(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $h ? ($m ? "{$h}ω {$m}′" : "{$h}ω") : "{$m}′";
    }

    public static function register(): void
    {
        Cron::$tasks[] = static fn (int $tid): ?string => self::expire($tid);
        // Αλλαγή πελάτη: το συμβόλαιο άλλου πελάτη αποσυνδέεται και μπαίνει το ενεργό του νέου
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            if (!isset($changes['company_id'])) {
                return;
            }
            $tid = (int) $after['tenant_id'];
            $in = [];
            if ($after['contract_id'] && (int) db()->value('SELECT company_id FROM ticket_contracts WHERE id = ?', [$after['contract_id']]) !== (int) $after['company_id']) {
                $in['contract_id'] = null;
            }
            if ((!$after['contract_id'] || array_key_exists('contract_id', $in)) && ($auto = self::autoFor($tid, $after['company_id'] ? (int) $after['company_id'] : null))) {
                $in['contract_id'] = $auto;
            }
            if ($after['asset_id'] && (int) db()->value('SELECT company_id FROM ticket_assets WHERE id = ?', [$after['asset_id']]) !== (int) $after['company_id']) {
                $in['asset_id'] = null;
            }
            if ($in) {
                Tickets::asSystem(static fn () => Tickets::update($after, $in, null, true, true));
            }
        };
    }
}

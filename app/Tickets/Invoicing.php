<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Audit;
use App\Crm\Billing;
use App\Crm\BillingSettings;
use App\Crm\Events;
use App\Crm\Sequence;
use RuntimeException;

/**
 * Χρεώσιμος χρόνος → πρόχειρο τιμολόγιο (crm_documents).
 * Χρόνος σε τιμολόγιο που διαγράφηκε ή ακυρώθηκε θεωρείται ξανά ατιμολόγητος.
 */
final class Invoicing
{
    public const GROUPING = ['ticket' => 'Μία γραμμή ανά ticket', 'entry' => 'Μία γραμμή ανά καταγραφή', 'total' => 'Μία γραμμή για όλο τον χρόνο'];

    private const OPEN = "(e.invoice_id IS NULL OR NOT EXISTS (SELECT 1 FROM crm_documents d WHERE d.id = e.invoice_id AND d.deleted_at IS NULL AND d.status <> 'cancelled'))";

    /**
     * Ατιμολόγητος χρεώσιμος χρόνος. $f: company_id, contract_id, from, to (Y-m-d).
     */
    public static function unbilled(int $tid, array $f = []): array
    {
        $where = ['e.tenant_id = ?', 'e.billable = 1', 'e.rate > 0', 't.deleted_at IS NULL', 't.company_id IS NOT NULL', self::OPEN];
        $args = [$tid];
        foreach (['company_id' => 't.company_id', 'contract_id' => 'e.contract_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $where[] = "{$col} = ?";
                $args[] = (int) $f[$k];
            }
        }
        if (!empty($f['from'])) {
            $where[] = 'e.worked_on >= ?';
            $args[] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where[] = 'e.worked_on <= ?';
            $args[] = $f['to'];
        }
        return db()->all('SELECT e.*, t.number, t.subject, t.company_id, co.name AS company_name, u.name AS user_name, c.name AS contract_name
            FROM ticket_time_entries e JOIN tickets t ON t.id = e.ticket_id JOIN crm_companies co ON co.id = t.company_id
            LEFT JOIN users u ON u.id = e.user_id LEFT JOIN ticket_contracts c ON c.id = e.contract_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY co.name, t.number, e.worked_on, e.id', $args);
    }

    /** Ποσό μιας εγγραφής (χωρίς ΦΠΑ) */
    public static function amount(array $e, int $tid): float
    {
        return round(self::billedMinutes((int) $e['minutes'], $tid) / 60 * (float) $e['rate'], 2);
    }

    /** Στρογγυλοποίηση προς τα πάνω στη μονάδα τιμολόγησης */
    public static function billedMinutes(int $minutes, int $tid): int
    {
        $unit = max(1, (int) Setup::get('invoice_round', $tid));
        return (int) (ceil($minutes / $unit) * $unit);
    }

    /**
     * Δημιουργεί πρόχειρο τιμολόγιο για έναν πελάτη από τις επιλεγμένες εγγραφές. Επιστρέφει το id του.
     */
    public static function createInvoice(int $tid, int $companyId, array $entryIds, ?int $uid): int
    {
        $entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds))));
        if (!$entryIds) {
            throw new RuntimeException('Επιλέξτε χρόνο για τιμολόγηση.');
        }
        $grouping = Setup::get('invoice_grouping', $tid);
        $vat = Setup::get('invoice_vat', $tid);
        $vat = $vat !== '' ? $vat : BillingSettings::get('default_vat');
        $productId = (int) Setup::get('invoice_product_id', $tid);
        if ($productId && !db()->value('SELECT 1 FROM crm_products WHERE id = ? AND tenant_id = ? AND active = 1', [$productId, $tid])) {
            $productId = 0;
        }

        $id = db()->transaction(function () use ($tid, $companyId, $entryIds, $uid, $grouping, $vat, $productId) {
            $in = implode(',', array_fill(0, count($entryIds), '?'));
            // κλείδωμα των εγγραφών: δύο ταυτόχρονες τιμολογήσεις δεν παίρνουν τον ίδιο χρόνο
            $rows = db()->all("SELECT e.*, t.number, t.subject, t.company_id FROM ticket_time_entries e JOIN tickets t ON t.id = e.ticket_id
                WHERE e.id IN ({$in}) AND e.tenant_id = ? AND e.billable = 1 AND e.rate > 0 AND t.deleted_at IS NULL AND " . self::OPEN . '
                ORDER BY t.number, e.worked_on, e.id FOR UPDATE', array_merge($entryIds, [$tid]));
            if (count($rows) !== count($entryIds)) {
                throw new RuntimeException('Κάποιες καταγραφές δεν είναι πια διαθέσιμες για τιμολόγηση. Ανανεώστε τη σελίδα.');
            }
            foreach ($rows as $r) {
                if ((int) $r['company_id'] !== $companyId) {
                    throw new RuntimeException('Όλες οι καταγραφές πρέπει να είναι του ίδιου πελάτη.');
                }
            }
            $lines = self::lines($rows, $grouping, $tid);
            $calc = Billing::calculate(array_map(static fn ($l) => $l + ['product_id' => $productId ?: null, 'unit' => 'ώρες', 'discount_pct' => 0, 'vat_rate' => $vat], $lines));
            $today = date('Y-m-d');
            $days = array_column($rows, 'worked_on');
            $period = min($days) === max($days) ? format_date(min($days), 'd/m/Y') : format_date(min($days), 'd/m/Y') . ' – ' . format_date(max($days), 'd/m/Y');
            $dueDays = max(0, min(3650, (int) BillingSettings::get('invoice_due_days')));
            $id = db()->insert('crm_documents', [
                'tenant_id' => $tid, 'uuid' => uuid4(), 'type' => 'invoice', 'number' => Sequence::next('invoice', (int) date('Y')),
                'status' => 'draft', 'company_id' => $companyId,
                'title' => 'Υπηρεσίες υποστήριξης ' . $period, 'issue_date' => $today, 'due_date' => date('Y-m-d', strtotime("+{$dueDays} days")),
                'subtotal' => $calc['subtotal'], 'discount_total' => $calc['discount_total'], 'vat_total' => $calc['vat_total'], 'total' => $calc['total'],
                'notes' => BillingSettings::notes('invoice') ?: null, 'terms' => BillingSettings::terms('invoice') ?: null,
                'owner_id' => $uid, 'created_by' => $uid, 'created_at' => now(),
            ]);
            foreach ($calc['items'] as $i => $it) {
                db()->insert('crm_document_items', [
                    'document_id' => $id, 'product_id' => $it['product_id'], 'description' => mb_substr((string) $it['description'], 0, 500),
                    'quantity' => $it['quantity'], 'unit' => $it['unit'], 'unit_price' => $it['unit_price'], 'discount_pct' => $it['discount_pct'],
                    'vat_rate' => $it['vat_rate'], 'line_net' => $it['line_net'], 'line_vat' => $it['line_vat'], 'line_total' => $it['line_total'], 'position' => $i,
                ]);
            }
            db()->query("UPDATE ticket_time_entries SET invoice_id = ? WHERE id IN ({$in})", array_merge([$id], $entryIds));
            $number = (string) db()->value('SELECT number FROM crm_documents WHERE id = ?', [$id]);
            $minutes = array_sum(array_column($rows, 'minutes'));
            Audit::log('crm.invoice_created', "Νέο τιμολόγιο {$number} από χρόνο υποστήριξης (" . Contracts::hm((int) $minutes) . ')', 'invoice', $id, ['entries' => count($rows), 'total' => $calc['total']], $uid);
            foreach (array_unique(array_map('intval', array_column($rows, 'ticket_id'))) as $ticketId) {
                Tickets::event($ticketId, 'invoiced', null, null, $number, $uid);
            }
            return $id;
        });
        $d = db()->first('SELECT number, total FROM crm_documents WHERE id = ?', [$id]);
        Events::emit('invoice.created', 'invoice', $id, ['id' => $id, 'number' => $d['number'], 'name' => $d['number'], 'company_id' => $companyId, 'total' => $d['total'], 'status' => 'draft', 'url' => url("/crm/invoices/{$id}")]);
        return $id;
    }

    /** Γραμμές [description, quantity (ώρες), unit_price] ανά ομαδοποίηση και τιμή */
    private static function lines(array $rows, string $grouping, int $tid): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $rate = number_format((float) $r['rate'], 2, '.', '');
            $key = match ($grouping) {
                'entry' => 'e' . $r['id'],
                'total' => 'r' . $rate,
                default => 't' . $r['ticket_id'] . '|' . $rate,
            };
            $groups[$key] ??= ['rows' => [], 'rate' => $rate];
            $groups[$key]['rows'][] = $r;
        }
        $out = [];
        foreach ($groups as $g) {
            $first = $g['rows'][0];
            $minutes = 0;
            foreach ($g['rows'] as $r) {
                $minutes += self::billedMinutes((int) $r['minutes'], $tid);
            }
            $over = $first['contract_id'] ? ' (υπέρβαση συμβολαίου)' : '';
            $desc = match ($grouping) {
                'entry' => "{$first['number']} · " . format_date($first['worked_on'], 'd/m/Y') . ' · ' . ($first['note'] ?: $first['subject']),
                'total' => 'Υπηρεσίες υποστήριξης · ' . count(array_unique(array_column($g['rows'], 'ticket_id'))) . ' tickets',
                default => "{$first['number']} · {$first['subject']}",
            };
            $out[] = ['description' => $desc . $over, 'quantity' => number_format($minutes / 60, 3, '.', ''), 'unit_price' => $g['rate']];
        }
        return $out;
    }
}

<?php
declare(strict_types=1);

namespace App\Actions;

use App\Core\Tenant;
use Throwable;

/**
 * ACS Courier: πού βρίσκεται η αποστολή. Αριθμός voucher από το κείμενο του χρήστη ή,
 * αν είναι κενό, ο τελευταίος «ACS voucher …» στο ιστορικό της εγγραφής.
 */
final class AcsTrackingAction implements RecordAction
{
    private const STATUS = [1 => 'Δεν παραδόθηκε', 2 => 'Καθ\' οδόν', 3 => 'Απών παραλήπτης', 4 => 'Παραδόθηκε', 5 => 'Νέα ημερομηνία παράδοσης', 6 => 'Επιστρέφεται', 7 => 'Επιστράφηκε στον αποστολέα'];

    public function label(): string
    {
        return 'ACS: πορεία αποστολής';
    }

    public function description(): string
    {
        return 'Δείχνει την κατάσταση της αποστολής ACS (τελευταίο voucher της εγγραφής ή αυτό που θα γράψει ο χρήστης).';
    }

    public function entities(): array
    {
        return ['company', 'branch', 'contact'];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function outputs(): array
    {
        return ['status' => 'Κατάσταση αποστολής', 'delivered' => 'Παραδόθηκε (1/0)'];
    }

    public function run(array $record, string $entity, string $input): array
    {
        $voucher = strtoupper(trim($input));
        if ($voucher === '') {
            $col = ['company' => 'company_id', 'branch' => 'branch_id', 'contact' => 'contact_id'][$entity];
            $subject = (string) db()->value(
                "SELECT subject FROM crm_activities WHERE tenant_id = ? AND {$col} = ? AND subject LIKE 'ACS voucher %' ORDER BY id DESC LIMIT 1",
                [Tenant::id(), (int) $record['id']]
            );
            $voucher = trim(substr($subject, strlen('ACS voucher ')));
        }
        if (!AcsClient::validVoucher($voucher)) {
            return ['ok' => false, 'message' => $voucher === '' ? 'Δεν βρέθηκε voucher ACS σε αυτή την εγγραφή.' : 'Μη έγκυρος αριθμός voucher.'];
        }
        try {
            $t = AcsClient::tracking($voucher);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        if (!$t) {
            return ['ok' => false, 'message' => "Η ACS δεν βρήκε το voucher {$voucher}."];
        }
        $status = !empty($t['delivery_flag']) ? 'Παραδόθηκε' : (self::STATUS[(int) ($t['shipment_status'] ?? 0)] ?? 'Σε εξέλιξη');
        $parts = array_filter([
            "Voucher {$voucher}: {$status}",
            !empty($t['delivery_date']) && !empty($t['delivery_flag']) ? 'στις ' . format_date((string) $t['delivery_date']) : null,
            !empty($t['consignee']) ? 'παρέλαβε: ' . $t['consignee'] : null,
            !empty($t['delivery_info']) ? (string) $t['delivery_info'] : null,
        ]);
        return ['message' => mb_substr(implode(' · ', $parts), 0, 480), 'values' => ['status' => $status, 'delivered' => !empty($t['delivery_flag']) ? '1' : '0']];
    }
}

<?php
declare(strict_types=1);

namespace App\Actions;

use App\Core\Auth;
use App\Core\Tenant;
use Throwable;

/**
 * ACS Courier: νέο voucher αποστολής προς την εγγραφή (διεύθυνση, Τ.Κ., τηλέφωνο της εγγραφής).
 * Ο αριθμός γράφεται ως σημείωση στο ιστορικό («ACS voucher …»), για παρακολούθηση από το AcsTrackingAction.
 *
 * Κείμενο χρήστη (προαιρετικό, αν το κουμπί ζητά): «βάρος=2 τεμάχια=1 αντικαταβολή=50 σημείωση=…»
 * ή απλό κείμενο που μπαίνει ως σημείωση παράδοσης.
 */
final class AcsVoucherAction implements RecordAction
{
    public function label(): string
    {
        return 'ACS: νέο voucher αποστολής';
    }

    public function description(): string
    {
        return 'Δημιουργεί voucher στην ACS Courier με τη διεύθυνση της εγγραφής και το γράφει στο ιστορικό. Κείμενο χρήστη: π.χ. «βάρος=2 τεμάχια=1 αντικαταβολή=50».';
    }

    public function entities(): array
    {
        return ['company', 'branch', 'contact'];
    }

    public function permission(): ?string
    {
        return 'crm.activities.create';
    }

    /** Τιμές που μπορούν να γραφτούν σε πεδία / να χρησιμοποιηθούν ως {php.voucher_no} */
    public function outputs(): array
    {
        return ['voucher_no' => 'Αριθμός voucher ACS', 'voucher_date' => 'Ημερομηνία voucher'];
    }

    public function run(array $record, string $entity, string $input): array
    {
        $r = $this->recipient($record, $entity);
        $missing = array_keys(array_filter(['διεύθυνση' => $r['address'], 'Τ.Κ.' => $r['zip'], 'πόλη' => $r['city'], 'τηλέφωνο' => $r['phone']], static fn ($v) => trim((string) $v) === ''));
        if ($missing) {
            return ['ok' => false, 'message' => 'Λείπουν στοιχεία για την ACS: ' . implode(', ', $missing) . '.'];
        }
        $opt = $this->options($input);
        [$street, $number] = AcsClient::splitAddress($r['address']);

        try {
            $voucher = AcsClient::createVoucher([
                'Recipient_Name'           => mb_substr($r['name'], 0, 60),
                'Recipient_Address'        => $street,
                'Recipient_Address_Number' => $number,
                'Recipient_Zipcode'        => preg_replace('/\D/', '', $r['zip']),
                'Recipient_Region'         => $r['city'],
                'Recipient_Phone'          => preg_replace('/[^\d+]/', '', $r['phone']),
                'Recipient_Cell_Phone'     => preg_replace('/[^\d+]/', '', $r['mobile']) ?: null,
                'Recipient_Company_Name'   => $r['company'] ?: null,
                'Recipient_Email'          => $r['email'] ?: null,
                'Item_Quantity'            => $opt['pieces'],
                'Weight'                   => $opt['weight'],
                'Cod_Ammount'              => $opt['cod'],
                'Cod_Payment_Way'          => $opt['cod'] !== null ? 0 : null,
                'Acs_Delivery_Products'    => $opt['cod'] !== null ? 'COD' : null,
                'Delivery_Notes'           => $opt['notes'] ? mb_substr($opt['notes'], 0, 100) : null,
                'Reference_Key1'           => strtoupper(substr($entity, 0, 2)) . '-' . $record['id'],
            ]);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        db()->insert('crm_activities', [
            'tenant_id'  => Tenant::id(),
            'type'       => 'note',
            'subject'    => 'ACS voucher ' . $voucher,
            'body'       => implode("\n", array_filter([
                'Αποστολή ACS προς ' . $r['name'],
                $r['address'] . ', ' . $r['zip'] . ' ' . $r['city'],
                'Τεμάχια: ' . $opt['pieces'] . ' · Βάρος: ' . $opt['weight'] . ' kg' . ($opt['cod'] !== null ? ' · Αντικαταβολή: ' . money($opt['cod']) : ''),
                $opt['notes'] ? 'Σημείωση: ' . $opt['notes'] : null,
                AcsClient::fake() ? '(δοκιμαστική λειτουργία: δεν στάλθηκε στην ACS)' : null,
            ])),
            'company_id' => $entity === 'company' ? (int) $record['id'] : ((int) ($record['company_id'] ?? 0) ?: null),
            'contact_id' => $entity === 'contact' ? (int) $record['id'] : null,
            'branch_id'  => $entity === 'branch' ? (int) $record['id'] : null,
            'done_at'    => now(),
            'created_by' => Auth::id(),
            'created_at' => now(),
        ]);
        return ['message' => 'Δημιουργήθηκε voucher ACS ' . $voucher . (AcsClient::fake() ? ' (δοκιμαστικό)' : ''), 'reload' => true, 'values' => ['voucher_no' => $voucher, 'voucher_date' => date('Y-m-d')]];
    }

    /** Παραλήπτης από τα στοιχεία της εγγραφής */
    private function recipient(array $row, string $entity): array
    {
        $tid = Tenant::id();
        $company = null;
        if ($entity !== 'company' && !empty($row['company_id'])) {
            $company = db()->first('SELECT name, address, city, postal_code, phone, mobile, email FROM crm_companies WHERE id = ? AND tenant_id = ?', [(int) $row['company_id'], $tid]);
        }
        $pick = static fn (string $k) => trim((string) ($row[$k] ?? '')) !== '' ? trim((string) $row[$k]) : trim((string) ($company[$k] ?? ''));
        return [
            'name'    => $entity === 'contact' ? trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) : (string) $row['name'],
            'company' => $entity === 'company' ? '' : (string) ($company['name'] ?? ''),
            'address' => $pick('address'),
            'zip'     => $pick('postal_code'),
            'city'    => $pick('city'),
            'phone'   => $pick('phone') ?: $pick('mobile'),
            'mobile'  => $pick('mobile'),
            'email'   => $pick('email'),
        ];
    }

    /** «βάρος=2 τεμάχια=3 αντικαταβολή=45,50 σημείωση=…» → επιλογές· αλλιώς όλο το κείμενο ως σημείωση */
    private function options(string $input): array
    {
        $o = ['weight' => 0.5, 'pieces' => 1, 'cod' => null, 'notes' => ''];
        $num = static fn ($v) => (float) str_replace(',', '.', (string) $v);
        if (preg_match('/(?:βάρος|βαρος|weight)\s*=\s*([\d.,]+)/iu', $input, $m)) {
            $o['weight'] = max(0.5, min(1000, $num($m[1])));
        }
        if (preg_match('/(?:τεμάχια|τεμαχια|pieces)\s*=\s*(\d+)/iu', $input, $m)) {
            $o['pieces'] = max(1, min(99, (int) $m[1]));
        }
        if (preg_match('/(?:αντικαταβολή|αντικαταβολη|cod)\s*=\s*([\d.,]+)/iu', $input, $m)) {
            $o['cod'] = round($num($m[1]), 2) ?: null;
        }
        if (preg_match('/(?:σημείωση|σημειωση|notes)\s*=\s*(.+)$/iu', $input, $m)) {
            $o['notes'] = trim($m[1]);
        } elseif (!preg_match('/=\s*/u', $input)) {
            $o['notes'] = trim($input);
        }
        return $o;
    }
}

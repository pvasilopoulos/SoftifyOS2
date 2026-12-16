<?php
declare(strict_types=1);

namespace App\Actions;

use RuntimeException;

/**
 * Επικοινωνία με το ACS Courier REST API (ACSAutoRest).
 *
 * Κάθε κλήση: POST https://webservices.acscourier.net/ACSRestServices/api/ACSAutoRest
 *   header  ACSApiKey: <κλειδί από την ACS>
 *   body    {"ACSAlias": "ACS_Create_Voucher", "ACSInputParameters": {Company_ID, Company_Password, User_ID, User_Password, Language, ...}}
 * Απάντηση: {"ACSExecution_HasError": false, "ACSExecutionErrorMessage": "", "ACSOutputResponce": {"ACSValueOutput": [...], "ACSTableOutput": {"Table_Data": [...]}}}
 *
 * Στοιχεία σύνδεσης στο config/config.php (ΔΕΝ μπαίνουν στο Git):
 *   'acs' => [
 *       'api_key' => '', 'company_id' => '', 'company_password' => '', 'user_id' => '', 'user_password' => '',
 *       'billing_code' => '',          // κωδικός χρέωσης πελάτη ACS
 *       'sender'       => 'Η εταιρεία μου',
 *       'fake'         => true,        // true = χωρίς κλήσεις στην ACS (δοκιμαστικά vouchers)
 *   ],
 *
 * Το αρχείο δεν τελειώνει σε «Action», οπότε δεν εμφανίζεται ως κουμπί· το χρησιμοποιούν οι Acs*Action.
 */
final class AcsClient
{
    public const URL = 'https://webservices.acscourier.net/ACSRestServices/api/ACSAutoRest';

    public static function configured(): bool
    {
        return self::fake() || (self::cfg('api_key') !== '' && self::cfg('company_id') !== '' && self::cfg('user_id') !== '');
    }

    public static function fake(): bool
    {
        return (bool) config('acs.fake', false);
    }

    public static function cfg(string $k): string
    {
        return trim((string) config('acs.' . $k, ''));
    }

    /**
     * Κλήση ενός ACSAlias. Επιστρέφει το ACSOutputResponce (ACSValueOutput / ACSTableOutput).
     * @throws RuntimeException με μήνυμα για τον χρήστη
     */
    public static function call(string $alias, array $params): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Η ACS δεν έχει ρυθμιστεί (config/config.php → acs).');
        }
        if (self::fake()) {
            return self::fakeResponse($alias, $params);
        }
        $body = json_encode([
            'ACSAlias' => $alias,
            'ACSInputParameters' => [
                'Company_ID'       => self::cfg('company_id'),
                'Company_Password' => self::cfg('company_password'),
                'User_ID'          => self::cfg('user_id'),
                'User_Password'    => self::cfg('user_password'),
                'Language'         => 'GR',
            ] + $params,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init(self::URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json', 'ACSApiKey: ' . self::cfg('api_key')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Δεν υπάρχει σύνδεση με την ACS: ' . $err);
        }
        if ($status === 403) {
            throw new RuntimeException('Η ACS απέρριψε το κλειδί API (403).');
        }
        if ($status === 406) {
            throw new RuntimeException('Πολλές ταυτόχρονες κλήσεις στην ACS· δοκιμάστε ξανά σε λίγο.');
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            throw new RuntimeException('Μη αναμενόμενη απάντηση από την ACS (HTTP ' . $status . ').');
        }
        if (!empty($json['ACSExecution_HasError'])) {
            throw new RuntimeException('ACS: ' . ($json['ACSExecutionErrorMessage'] ?: 'άγνωστο σφάλμα'));
        }
        // η τεκμηρίωση γράφει και «Responce» και «Response»
        $out = $json['ACSOutputResponce'] ?? $json['ACSOutputResponse'] ?? [];
        $val = $out['ACSValueOutput'][0] ?? [];
        $msg = $val['Error_Message'] ?? $val['Error_message'] ?? $val['Error_msg'] ?? null;
        if ($msg) {
            throw new RuntimeException('ACS: ' . $msg);
        }
        return is_array($out) ? $out : [];
    }

    // ------------------------------------------------------------------ βοηθητικά

    /** Δημιουργία voucher· επιστρέφει τον αριθμό */
    public static function createVoucher(array $p): string
    {
        $out = self::call('ACS_Create_Voucher', $p + [
            'Pickup_Date'                    => date('Y-m-d'),
            'Sender'                         => self::cfg('sender'),
            'Billing_Code'                   => self::cfg('billing_code'),
            'Recipient_Country'              => 'GR',
            'Acs_Station_Destination'        => null,
            'Acs_Station_Branch_Destination' => 1,
            'Charge_Type'                    => 2,
            'Item_Quantity'                  => 1,
            'Weight'                         => 0.5,
            'Cod_Ammount'                    => null,
            'Cod_Payment_Way'                => null,
            'Acs_Delivery_Products'          => null,
            'Reference_Key1'                 => null,
            'Content_Type_ID'                => null,
        ]);
        $no = (string) ($out['ACSValueOutput'][0]['Voucher_No'] ?? '');
        if ($no === '') {
            throw new RuntimeException('Η ACS δεν επέστρεψε αριθμό voucher.');
        }
        return trim($no);
    }

    /** Σύνοψη πορείας αποστολής (ACS_Trackingsummary) */
    public static function tracking(string $voucher): ?array
    {
        $out = self::call('ACS_Trackingsummary', ['Voucher_No' => $voucher]);
        return $out['ACSTableOutput']['Table_Data'][0] ?? null;
    }

    /** Ακύρωση voucher (μόνο πριν μπει σε λίστα παραλαβής) */
    public static function deleteVoucher(string $voucher): void
    {
        self::call('ACS_Delete_Voucher', ['Voucher_No' => $voucher]);
    }

    /** Χωρίζει «Π. Ράλλη 45» σε οδό και αριθμό, όπως ζητά η ACS */
    public static function splitAddress(string $address): array
    {
        $address = trim(preg_replace('/\s+/u', ' ', $address));
        if (preg_match('/^(.*?)[\s,]+(\d+[\p{L}]?(?:-\d+)?)$/u', $address, $m)) {
            return [trim($m[1], ' ,'), $m[2]];
        }
        return [$address, ''];
    }

    public static function validVoucher(string $v): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{6,20}$/i', $v);
    }

    private static function fakeResponse(string $alias, array $p): array
    {
        return match ($alias) {
            'ACS_Create_Voucher'  => ['ACSValueOutput' => [['Voucher_No' => 'TEST' . random_int(100000, 999999), 'Error_Message' => '']]],
            'ACS_Trackingsummary' => ['ACSValueOutput' => [['Error_Message' => null]], 'ACSTableOutput' => ['Table_Data' => [[
                'voucher_no' => $p['Voucher_No'] ?? '', 'acs_station_origin_descr' => 'ΑΘΗΝΑ', 'acs_station_destination_descr' => 'ΑΘΗΝΑ',
                'pickup_date' => date('Y-m-d\T10:00:00'), 'delivery_flag' => 0, 'returned_flag' => 0, 'shipment_status' => 2,
                'delivery_info' => 'Δοκιμαστική λειτουργία: η αποστολή είναι καθ\' οδόν.', 'consignee' => '',
            ]]]],
            default               => ['ACSValueOutput' => [['Error_Message' => null]]],
        };
    }
}

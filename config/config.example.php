<?php
/**
 * Αντιγράψτε αυτό το αρχείο σε config/config.php και προσαρμόστε τις τιμές.
 */
return [
    'app' => [
        'env'      => 'local',            // local | production
        'debug'    => true,               // false σε production
        'timezone' => 'Europe/Athens',
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'softifyos',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'security' => [
        'session_name'  => 'softify_sid',
        'remember_days' => 30,
    ],
    // ACS Courier (Ρυθμίσεις → Κουμπιά ενεργειών → «ACS: νέο voucher» / «ACS: πορεία αποστολής»)
    // Τα στοιχεία τα δίνει η ACS. Με fake = true δεν γίνονται κλήσεις (δοκιμαστικά vouchers).
    'acs' => [
        'api_key'          => '',
        'company_id'       => '',
        'company_password' => '',
        'user_id'          => '',
        'user_password'    => '',
        'billing_code'     => '',
        'sender'           => '',
        'fake'             => false,
    ],
];

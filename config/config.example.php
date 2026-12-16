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
];

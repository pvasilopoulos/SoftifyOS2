<?php
/**
 * Βοηθητικά εμφάνισης για Email (αρχικά/χρώμα αποστολέα, ημερομηνίες, μέγεθος αρχείου).
 * Φορτώνεται με require_once από τις σελίδες του Email.
 */

if (!function_exists('ms_initials')) {
    function ms_initials(string $name, string $address = ''): string
    {
        $src = trim($name) !== '' ? $name : $address;
        $parts = preg_split('/[\s._@-]+/u', trim($src), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $ini = mb_substr($parts[0], 0, 1) . (isset($parts[1]) && trim($name) !== '' ? mb_substr($parts[1], 0, 1) : '');
        return mb_strtoupper($ini);
    }

    /** Σταθερή απόχρωση ανά διεύθυνση */
    function ms_hue(string $key): int
    {
        return (int) (hexdec(substr(md5(mb_strtolower($key)), 0, 6)) % 360);
    }

    function ms_avatar(string $name, string $address, string $cls = ''): string
    {
        return '<span class="mx-avatar ' . e($cls) . '" style="--h:' . ms_hue($address ?: $name) . '" aria-hidden="true">' . e(ms_initials($name, $address)) . '</span>';
    }

    /** Ώρα σήμερα, «Χθες», ημέρα της εβδομάδας, ή ημερομηνία */
    function ms_when(?string $dt): string
    {
        if (!$dt) {
            return '';
        }
        $t = strtotime($dt);
        $days = (int) floor((strtotime('today') - strtotime(date('Y-m-d', $t))) / 86400);
        return match (true) {
            $days <= 0 => date('H:i', $t),
            $days === 1 => 'Χθες',
            $days < 7 => ['Κυρ', 'Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ'][(int) date('w', $t)] . ' ' . date('H:i', $t),
            date('Y', $t) === date('Y') => date('d/m', $t),
            default => date('d/m/Y', $t),
        };
    }

    /** Ομάδα ημερομηνίας για τη λίστα */
    function ms_group(?string $dt): string
    {
        if (!$dt) {
            return 'Χωρίς ημερομηνία';
        }
        $days = (int) floor((strtotime('today') - strtotime(date('Y-m-d', strtotime($dt)))) / 86400);
        return match (true) {
            $days <= 0 => 'Σήμερα',
            $days === 1 => 'Χθες',
            $days < 7 => 'Αυτή την εβδομάδα',
            $days < 31 => 'Αυτόν τον μήνα',
            default => 'Παλαιότερα',
        };
    }

    function ms_size(int $b): string
    {
        return $b > 1048576 ? number_el($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }

    function ms_file_icon(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return match (true) {
            in_array($ext, ['pdf'], true) => 'PDF',
            in_array($ext, ['xls', 'xlsx', 'csv'], true) => 'XLS',
            in_array($ext, ['doc', 'docx'], true) => 'DOC',
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) => 'IMG',
            in_array($ext, ['zip', 'rar', '7z'], true) => 'ZIP',
            default => strtoupper(substr($ext ?: 'file', 0, 4)),
        };
    }
}

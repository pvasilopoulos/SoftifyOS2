<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Συμμετρική κρυπτογράφηση (libsodium secretbox) για μυστικά στη βάση: tokens OAuth, client secrets.
 *
 * Κλειδί: config security.app_key (base64, 32 bytes) ή, αν λείπει, storage/app.key που δημιουργείται μία φορά.
 * Αν χαθεί το κλειδί, τα κρυπτογραφημένα δεδομένα δεν ανακτώνται (οι χρήστες απλώς συνδέονται ξανά).
 */
final class Crypto
{
    private const PREFIX = 'v1:';
    private static ?string $key = null;

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return $plain;
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    /** null αν το κείμενο λείπει ή δεν αποκρυπτογραφείται (άλλο κλειδί / αλλοιωμένο) */
    public static function decrypt(?string $cipher): ?string
    {
        if ($cipher === null || $cipher === '' || !str_starts_with($cipher, self::PREFIX)) {
            return null;
        }
        $raw = base64_decode(substr($cipher, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            self::key()
        );
        return $plain === false ? null : $plain;
    }

    /** HMAC-SHA256 με κλειδί που παράγεται από το κλειδί της εφαρμογής (υπογραφή δημόσιων tokens) */
    public static function mac(string $data, string $purpose = 'mac'): string
    {
        return hash_hmac('sha256', $data, hash_hmac('sha256', $purpose, self::key(), true));
    }

    private static function key(): string
    {
        if (self::$key !== null) {
            return self::$key;
        }
        $configured = (string) config('security.app_key', '');
        if ($configured !== '') {
            $key = base64_decode($configured, true);
            if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new RuntimeException('Άκυρο security.app_key: χρειάζεται base64 32 bytes.');
            }
            return self::$key = $key;
        }
        $file = BASE_PATH . '/storage/app.key';
        if (!is_file($file)) {
            $new = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
            // x: δεν αντικαθιστά κλειδί που δημιούργησε παράλληλο αίτημα
            $h = @fopen($file, 'x');
            if ($h) {
                fwrite($h, $new);
                fclose($h);
                @chmod($file, 0600);
            }
        }
        $key = base64_decode(trim((string) file_get_contents($file)), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Άκυρο storage/app.key.');
        }
        return self::$key = $key;
    }
}

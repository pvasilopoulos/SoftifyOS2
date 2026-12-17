<?php
declare(strict_types=1);

namespace App\Tickets;

/**
 * Σύνδεση των ενοτήτων των tickets στα σημεία επέκτασης του πυρήνα (Tickets::$onCreate, $onUpdate, $onMessage, $closeChecks, Cron::$tasks).
 * Καλείται μία φορά ανά αίτημα από το Tickets::boot().
 */
final class Hooks
{
    public static function register(): void
    {
        // Email προς τον πελάτη όταν επιλύεται
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            if (isset($changes['status_id']) && $after['status_category'] === 'solved' && Lists::isOpenCategory((string) $before['status_category'])
                && $after['requester_email'] && $after['channel'] !== 'internal' && Mailboxes::setting('solved_enabled', (int) $after['tenant_id']) === '1') {
                Templates::sendAuto('solved', $after);
            }
        };
        foreach (self::$extra as $fn) {
            $fn();
        }
    }

    /** @var list<callable(): void> Καταχωρίσεις των επόμενων φάσεων (SLA, κανόνες, πεδία, συμβόλαια, AI) */
    public static array $extra = [];
}

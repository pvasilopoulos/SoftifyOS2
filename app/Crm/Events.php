<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;
use Throwable;

/**
 * Κεντρικός δίαυλος συμβάντων του CRM.
 * Κάθε emit τροφοδοτεί (α) τους αυτοματισμούς και (β) τα webhooks του οργανισμού.
 *
 *   Events::emit('deal.won', 'deal', $id, $dealRow, $changes);
 */
final class Events
{
    /** event => [ετικέτα, οντότητα] */
    public const EVENTS = [
        'contact.created'     => ['Νέα επαφή', 'contact'],
        'contact.updated'     => ['Ενημέρωση επαφής', 'contact'],
        'contact.deleted'     => ['Διαγραφή επαφής', 'contact'],
        'company.created'     => ['Νέος πελάτης', 'company'],
        'company.updated'     => ['Ενημέρωση πελάτη', 'company'],
        'company.deleted'     => ['Διαγραφή πελάτη', 'company'],
        'deal.created'        => ['Νέα ευκαιρία', 'deal'],
        'deal.updated'        => ['Ενημέρωση ευκαιρίας', 'deal'],
        'deal.stage_changed'  => ['Αλλαγή σταδίου ευκαιρίας', 'deal'],
        'deal.won'            => ['Ευκαιρία κερδήθηκε', 'deal'],
        'deal.lost'           => ['Ευκαιρία χάθηκε', 'deal'],
        'deal.deleted'        => ['Διαγραφή ευκαιρίας', 'deal'],
        'activity.created'    => ['Νέα δραστηριότητα', 'activity'],
        'activity.completed'  => ['Ολοκλήρωση δραστηριότητας', 'activity'],
        'quote.created'       => ['Νέα προσφορά', 'quote'],
        'quote.sent'          => ['Αποστολή προσφοράς', 'quote'],
        'quote.accepted'      => ['Αποδοχή προσφοράς', 'quote'],
        'quote.rejected'      => ['Απόρριψη προσφοράς', 'quote'],
        'invoice.created'     => ['Νέο τιμολόγιο', 'invoice'],
        'invoice.issued'      => ['Έκδοση τιμολογίου', 'invoice'],
        'invoice.paid'        => ['Εξόφληση τιμολογίου', 'invoice'],
        'invoice.cancelled'   => ['Ακύρωση τιμολογίου', 'invoice'],
    ];

    private static int $depth = 0;

    public static function emit(string $event, string $entityType, int $entityId, array $data = [], array $changes = []): void
    {
        $tid = Tenant::id();
        if (!$tid || self::$depth > 2) {
            return;
        }
        self::$depth++;
        try {
            Automations::handle($event, $entityType, $entityId, $data, $changes);
        } catch (Throwable $e) {
            self::logError($e);
        }
        try {
            Webhooks::dispatch($event, [
                'event'       => $event,
                'tenant'      => ['id' => $tid, 'slug' => Tenant::current()['slug'] ?? null],
                'entity_type' => $entityType,
                'entity_id'   => $entityId,
                'data'        => self::clean($data),
                'changes'     => $changes,
                'occurred_at' => date(DATE_ATOM),
            ]);
        } catch (Throwable $e) {
            self::logError($e);
        } finally {
            self::$depth--;
        }
    }

    public static function label(string $event): string
    {
        return self::EVENTS[$event][0] ?? $event;
    }

    /** Αφαίρεση εσωτερικών πεδίων πριν φύγουν εκτός συστήματος */
    private static function clean(array $data): array
    {
        unset($data['tenant_id'], $data['deleted_at']);
        foreach ($data as $k => $v) {
            if (is_string($v) && is_numeric($v) && in_array($k, ['amount', 'total', 'subtotal', 'vat_total', 'amount_paid', 'price'], true)) {
                $data[$k] = (float) $v;
            }
        }
        return $data;
    }

    private static function logError(Throwable $e): void
    {
        @file_put_contents(
            BASE_PATH . '/storage/logs/app.log',
            sprintf("[%s] CRM event error: %s in %s:%d\n", date('c'), $e->getMessage(), $e->getFile(), $e->getLine()),
            FILE_APPEND
        );
    }
}

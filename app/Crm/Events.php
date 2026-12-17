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
        'contact.owner_changed'     => ['Αλλαγή υπευθύνου επαφής', 'contact'],
        'contact.lifecycle_changed' => ['Αλλαγή κύκλου ζωής επαφής', 'contact'],
        'contact.email_changed'     => ['Αλλαγή email επαφής', 'contact'],
        'contact.score_changed'     => ['Αλλαγή lead score', 'contact'],
        'contact.tags_changed'      => ['Αλλαγή ετικετών επαφής', 'contact'],
        'contact.custom_changed'    => ['Αλλαγή «δικού σας» πεδίου επαφής', 'contact'],
        'company.created'     => ['Νέος πελάτης', 'company'],
        'company.updated'     => ['Ενημέρωση πελάτη', 'company'],
        'company.deleted'     => ['Διαγραφή πελάτη', 'company'],
        'company.owner_changed'   => ['Αλλαγή υπευθύνου πελάτη', 'company'],
        'company.address_changed' => ['Αλλαγή διεύθυνσης πελάτη', 'company'],
        'company.contact_info_changed' => ['Αλλαγή email / τηλεφώνου πελάτη', 'company'],
        'company.tags_changed'    => ['Αλλαγή ετικετών πελάτη', 'company'],
        'company.custom_changed'  => ['Αλλαγή «δικού σας» πεδίου πελάτη', 'company'],
        'branch.created'      => ['Νέο υποκατάστημα', 'branch'],
        'branch.updated'      => ['Ενημέρωση υποκαταστήματος', 'branch'],
        'branch.deleted'      => ['Διαγραφή υποκαταστήματος', 'branch'],
        'branch.address_changed' => ['Αλλαγή διεύθυνσης υποκαταστήματος', 'branch'],
        'branch.custom_changed'  => ['Αλλαγή «δικού σας» πεδίου υποκαταστήματος', 'branch'],
        'deal.created'        => ['Νέα ευκαιρία', 'deal'],
        'deal.updated'        => ['Ενημέρωση ευκαιρίας', 'deal'],
        'deal.stage_changed'  => ['Αλλαγή σταδίου ευκαιρίας', 'deal'],
        'deal.won'            => ['Ευκαιρία κερδήθηκε', 'deal'],
        'deal.lost'           => ['Ευκαιρία χάθηκε', 'deal'],
        'deal.deleted'        => ['Διαγραφή ευκαιρίας', 'deal'],
        'deal.reopened'       => ['Επαναφορά ευκαιρίας σε ανοιχτή', 'deal'],
        'deal.owner_changed'  => ['Αλλαγή υπευθύνου ευκαιρίας', 'deal'],
        'deal.amount_changed' => ['Αλλαγή ποσού ευκαιρίας', 'deal'],
        'deal.priority_changed' => ['Αλλαγή προτεραιότητας ευκαιρίας', 'deal'],
        'deal.close_date_changed' => ['Αλλαγή αναμ. κλεισίματος', 'deal'],
        'deal.tags_changed'   => ['Αλλαγή ετικετών ευκαιρίας', 'deal'],
        'deal.custom_changed' => ['Αλλαγή «δικού σας» πεδίου ευκαιρίας', 'deal'],
        'activity.created'    => ['Νέα δραστηριότητα', 'activity'],
        'activity.completed'  => ['Ολοκλήρωση δραστηριότητας', 'activity'],
        'activity.call_created'     => ['Νέα κλήση', 'activity'],
        'activity.meeting_created'  => ['Νέα συνάντηση', 'activity'],
        'activity.email_created'    => ['Νέο email (δραστηριότητα)', 'activity'],
        'activity.task_created'     => ['Νέα εργασία', 'activity'],
        'activity.deadline_created' => ['Νέα προθεσμία', 'activity'],
        'activity.note_created'     => ['Νέα σημείωση', 'activity'],
        'activity.call_completed'    => ['Ολοκλήρωση κλήσης', 'activity'],
        'activity.meeting_completed' => ['Ολοκλήρωση συνάντησης', 'activity'],
        'activity.task_completed'    => ['Ολοκλήρωση εργασίας', 'activity'],
        'quote.created'       => ['Νέα προσφορά', 'quote'],
        'quote.sent'          => ['Αποστολή προσφοράς', 'quote'],
        'quote.accepted'      => ['Αποδοχή προσφοράς', 'quote'],
        'quote.rejected'      => ['Απόρριψη προσφοράς', 'quote'],
        'invoice.created'     => ['Νέο τιμολόγιο', 'invoice'],
        'invoice.issued'      => ['Έκδοση τιμολογίου', 'invoice'],
        'invoice.paid'        => ['Εξόφληση τιμολογίου', 'invoice'],
        'invoice.cancelled'   => ['Ακύρωση τιμολογίου', 'invoice'],
        'invoice.partially_paid' => ['Μερική πληρωμή τιμολογίου', 'invoice'],
        'ticket.created'         => ['Νέο ticket', 'ticket'],
        'ticket.updated'         => ['Ενημέρωση ticket', 'ticket'],
        'ticket.assigned'        => ['Ανάθεση ticket', 'ticket'],
        'ticket.status_changed'  => ['Αλλαγή κατάστασης ticket', 'ticket'],
        'ticket.solved'          => ['Επίλυση ticket', 'ticket'],
        'ticket.reopened'        => ['Επανάνοιγμα ticket', 'ticket'],
        'ticket.replied'         => ['Απάντηση σε ticket', 'ticket'],
        'ticket.customer_replied' => ['Απάντηση πελάτη σε ticket', 'ticket'],
        'ticket.note_added'      => ['Εσωτερική σημείωση σε ticket', 'ticket'],
        'ticket.sla_warning'     => ['Κίνδυνος παραβίασης SLA', 'ticket'],
        'ticket.sla_breached'    => ['Παραβίαση SLA', 'ticket'],
        'ticket.csat'            => ['Αξιολόγηση πελάτη (CSAT)', 'ticket'],
        'ticket.automation'      => ['Αυτοματισμός ticket (ενέργεια «Webhook»)', 'ticket'],
    ];

    /** Συμβάντα που παράγονται από τις αλλαγές ενός «.updated»: συμβάν => πεδία (ένα αρκεί) */
    private const DERIVED = [
        'contact' => [
            'owner_changed' => ['owner_id'], 'lifecycle_changed' => ['lifecycle'], 'email_changed' => ['email'],
            'score_changed' => ['lead_score'], 'tags_changed' => ['tags'],
        ],
        'company' => [
            'owner_changed' => ['owner_id'], 'address_changed' => ['address', 'city', 'postal_code', 'region_id', 'country'],
            'contact_info_changed' => ['email', 'phone', 'mobile', 'website'], 'tags_changed' => ['tags'],
        ],
        'branch'  => ['address_changed' => ['address', 'city', 'postal_code', 'region_id', 'region', 'country']],
        'deal'    => [
            'owner_changed' => ['owner_id'], 'amount_changed' => ['amount'], 'priority_changed' => ['priority'],
            'close_date_changed' => ['expected_close'], 'tags_changed' => ['tags'],
        ],
    ];

    private static int $depth = 0;

    public static function emit(string $event, string $entityType, int $entityId, array $data = [], array $changes = []): void
    {
        self::fire($event, $entityType, $entityId, $data, $changes);
        foreach (self::derived($event, $entityType, $data, $changes) as $sub) {
            self::fire($sub, $entityType, $entityId, $data, $changes);
        }
    }

    /** Πιο συγκεκριμένα συμβάντα από ένα γενικό: π.χ. contact.updated με αλλαγή owner_id → contact.owner_changed */
    public static function derived(string $event, string $entityType, array $data, array $changes): array
    {
        $out = [];
        if ($event === $entityType . '.updated') {
            foreach (self::DERIVED[$entityType] ?? [] as $name => $fields) {
                if (array_intersect($fields, array_keys($changes))) {
                    $out[] = "{$entityType}.{$name}";
                }
            }
            if (isset(self::EVENTS["{$entityType}.custom_changed"]) && preg_grep('/^cf\./', array_keys($changes))) {
                $out[] = "{$entityType}.custom_changed";
            }
            if ($entityType === 'deal' && isset($changes['status']) && ($changes['status']['to'] ?? null) === 'open') {
                $out[] = 'deal.reopened';
            }
        }
        if ($entityType === 'activity' && in_array($event, ['activity.created', 'activity.completed'], true)) {
            $sub = $event === 'activity.created' ? 'created' : 'completed';
            $name = 'activity.' . ($data['type'] ?? '') . '_' . $sub;
            if (isset(self::EVENTS[$name])) {
                $out[] = $name;
            }
        }
        if ($event === 'invoice.paid' || ($entityType === 'invoice' && isset($changes['amount_paid']))) {
            $paid = (float) ($data['amount_paid'] ?? 0);
            if ($paid > 0 && $paid + 0.005 < (float) ($data['total'] ?? 0)) {
                $out[] = 'invoice.partially_paid';
            }
        }
        return array_values(array_unique($out));
    }

    private static function fire(string $event, string $entityType, int $entityId, array $data = [], array $changes = []): void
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
        // Ειδοποιήσεις χρηστών (ανάθεση, στάδιο ευκαιρίας, εξόφληση…)· ποτέ δεν σταματά τη ροή
        \App\Notifications\Notifier::onEvent($event, $entityType, $entityId, $data, $changes);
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

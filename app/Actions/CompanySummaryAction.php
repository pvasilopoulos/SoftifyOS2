<?php
declare(strict_types=1);

namespace App\Actions;

use App\Core\Auth;
use App\Core\Tenant;

/**
 * Παράδειγμα ενέργειας προγραμματιστή: γράφει στο ιστορικό του πελάτη μια σημείωση-σύνοψη
 * (ανοιχτές ευκαιρίες και αξία, εκκρεμείς δραστηριότητες, ανεξόφλητα τιμολόγια).
 */
final class CompanySummaryAction implements RecordAction
{
    public function label(): string
    {
        return 'Σύνοψη πελάτη ως σημείωση';
    }

    public function description(): string
    {
        return 'Μετρά ανοιχτές ευκαιρίες, εκκρεμείς δραστηριότητες και ανεξόφλητα τιμολόγια και τα γράφει ως σημείωση.';
    }

    public function entities(): array
    {
        return ['company'];
    }

    public function permission(): ?string
    {
        return 'crm.activities.create';
    }

    public function run(array $record, string $entity, string $input): array
    {
        $tid = Tenant::id();
        $id = (int) $record['id'];
        $deals = db()->first("SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM crm_deals WHERE tenant_id = ? AND company_id = ? AND status = 'open' AND deleted_at IS NULL", [$tid, $id]);
        $open = (int) db()->value('SELECT COUNT(*) FROM crm_activities WHERE tenant_id = ? AND company_id = ? AND done_at IS NULL AND type <> ?', [$tid, $id, 'note']);
        $inv = db()->first(
            "SELECT COUNT(*) AS n, COALESCE(SUM(total - amount_paid), 0) AS due FROM crm_documents
             WHERE tenant_id = ? AND company_id = ? AND type = 'invoice' AND status NOT IN ('paid', 'cancelled', 'draft') AND deleted_at IS NULL",
            [$tid, $id]
        );
        $lines = [
            'Ανοιχτές ευκαιρίες: ' . (int) $deals['n'] . ' · αξία ' . money($deals['total']),
            'Εκκρεμείς δραστηριότητες: ' . $open,
            'Ανεξόφλητα τιμολόγια: ' . (int) $inv['n'] . ' · υπόλοιπο ' . money($inv['due']),
        ];
        if ($input !== '') {
            $lines[] = '';
            $lines[] = $input;
        }
        db()->insert('crm_activities', [
            'tenant_id'  => $tid,
            'type'       => 'note',
            'subject'    => 'Σύνοψη πελάτη ' . date('d/m/Y'),
            'body'       => implode("\n", $lines),
            'company_id' => $id,
            'done_at'    => now(),
            'created_by' => Auth::id(),
            'created_at' => now(),
        ]);
        return ['message' => 'Η σύνοψη γράφτηκε στο ιστορικό', 'reload' => true];
    }
}

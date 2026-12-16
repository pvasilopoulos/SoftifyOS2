<?php
declare(strict_types=1);

namespace App\Actions;

/**
 * Ενέργεια προγραμματιστή για τα «Κουμπιά ενεργειών».
 *
 * Πώς προσθέτετε μία: φτιάξτε ένα αρχείο app/Actions/ΚάτιAction.php με κλάση που υλοποιεί αυτό το interface
 * (δείτε το CompanySummaryAction.php), ανεβάστε το με Git και διαλέξτε το στις Ρυθμίσεις → Κουμπιά ενεργειών.
 * Ο κώδικας ζει στο repository (έλεγχος/ιστορικό μέσω Git), ποτέ στη βάση.
 *
 * Η εγγραφή που παίρνει η run() έχει ήδη ελεγχθεί: ανήκει στον τρέχοντα οργανισμό και ο χρήστης τη βλέπει.
 * Ό,τι άλλο διαβάζετε/γράφετε, φιλτράρετε πάντα με tenant_id = Tenant::id().
 */
interface RecordAction
{
    /** Όνομα στη λίστα επιλογής */
    public function label(): string;

    /** Μία πρόταση: τι κάνει */
    public function description(): string;

    /** Τύποι εγγραφών: company, branch, contact, deal, quote, invoice */
    public function entities(): array;

    /** Δικαίωμα που χρειάζεται ο χρήστης (π.χ. 'crm.activities.create') ή null */
    public function permission(): ?string;

    /**
     * @param array  $record η εγγραφή (γραμμή του πίνακα)
     * @param string $input  ό,τι έγραψε ο χρήστης, αν το κουμπί ζητά κείμενο
     * @return array{ok?: bool, message: string, reload?: bool, url?: string}
     */
    public function run(array $record, string $entity, string $input): array;
}

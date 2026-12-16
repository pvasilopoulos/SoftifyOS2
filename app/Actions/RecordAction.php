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
 * Η εγγραφή που παίρνει η run() ανήκει πάντα στον τρέχοντα οργανισμό· από κουμπί, ο χρήστης τη βλέπει.
 * Από αυτοματισμό τρέχει χωρίς έλεγχο δικαιωμάτων χρήστη: μην κάνετε κάτι που θέλει έγκριση ανθρώπου.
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
     * Καλείται από κουμπί (ο χρήστης βλέπει την εγγραφή) ή από αυτοματισμό (χωρίς χρήστη-δικαιώματα).
     * Από πού ξεκίνησε: App\Actions\Context::source() / event() / changes().
     * Προαιρετικά: μέθοδος outputs(): array (κλειδί => ετικέτα) και 'values' στο αποτέλεσμα,
     * για να γράφονται τιμές σε πεδία και να είναι διαθέσιμες ως {php.κλειδί}.
     *
     * @param string $input  ό,τι έγραψε ο χρήστης ή το κείμενο εισόδου του αυτοματισμού
     * @return array{ok?: bool, message: string, reload?: bool, url?: string, values?: array<string, scalar>}
     */
    public function run(array $record, string $entity, string $input): array;
}

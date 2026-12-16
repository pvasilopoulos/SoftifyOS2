<?php
declare(strict_types=1);

namespace App\Integrations;

/** Ψεύτικες απαντήσεις AI για τοπική ανάπτυξη (config ai.fake = true, μόνο σε app.env = local) */
final class ClaudeFake
{
    public static function respond(string $feature, string $input): array
    {
        // Μόνο η ερώτηση του χρήστη (το τελευταίο <data>), όχι οι οδηγίες
        $input = preg_match('#<data>\s*(.*?)\s*</data>\s*$#su', $input, $m) ? $m[1] : $input;
        return match ($feature) {
            'company_summary' => [
                'summary'    => 'Ενεργός πελάτης με σταθερή συνεργασία. Τους τελευταίους μήνες έγιναν τηλεφωνήματα και μία επίσκεψη, ενώ υπάρχει ανοιχτή ευκαιρία σε στάδιο διαπραγμάτευσης. Η επικοινωνία είναι κυρίως με τον υπεύθυνο προμηθειών.',
                'highlights' => ['Ανοιχτή ευκαιρία σε διαπραγμάτευση', 'Τελευταία επίσκεψη πριν από 3 εβδομάδες', 'Θετική ανταπόκριση στην τελευταία προσφορά'],
                'risks'      => ['Δεν υπάρχει προγραμματισμένη επόμενη ενέργεια'],
                'sentiment'  => 'positive',
            ],
            'next_actions' => ['actions' => [
                ['type' => 'call', 'subject' => 'Τηλέφωνο για την ανοιχτή προσφορά', 'reason' => 'Η προσφορά εκκρεμεί χωρίς απάντηση πάνω από 10 ημέρες.', 'due_in_days' => 1, 'priority' => 'high'],
                ['type' => 'meeting', 'subject' => 'Επίσκεψη για παρουσίαση νέων προϊόντων', 'reason' => 'Η τελευταία επίσκεψη ήταν πριν από έναν μήνα.', 'due_in_days' => 7, 'priority' => 'normal'],
                ['type' => 'email', 'subject' => 'Αποστολή ενημερωμένου τιμοκαταλόγου', 'reason' => 'Ζητήθηκε στην τελευταία επικοινωνία.', 'due_in_days' => 2, 'priority' => 'normal'],
            ]],
            'mail_draft' => ['body' => "Καλησπέρα σας,\n\nσας ευχαριστούμε για το μήνυμά σας. Επιβεβαιώνουμε ότι λάβαμε το αίτημά σας και θα σας στείλουμε την ενημερωμένη προσφορά έως το τέλος της εβδομάδας.\n\nΑν χρειάζεστε κάτι επιπλέον στο μεταξύ, είμαστε στη διάθεσή σας.\n\nΜε εκτίμηση"],
            'mail_summary' => [
                'summary'      => 'Ο αποστολέας ζητά ενημερωμένη προσφορά και διαθεσιμότητα για παράδοση μέσα στον μήνα.',
                'intent'       => 'Αίτημα προσφοράς',
                'action_items' => ['Αποστολή ενημερωμένης προσφοράς', 'Επιβεβαίωση ημερομηνίας παράδοσης'],
                'urgency'      => 'normal',
            ],
            'search' => [
                'explanation' => 'Πελάτες χωρίς δραστηριότητα τις τελευταίες 90 ημέρες.',
                'filters'     => [
                    'text' => null, 'city' => null, 'region' => mb_stripos($input, 'αττικ') !== false ? 'Αττικής' : null, 'industry' => null, 'tag' => null,
                    'owner' => preg_match('/\bμου\b/u', $input) ? 'me' : 'any',
                    'no_activity_days' => preg_match('/\d+/', $input, $d) ? (int) $d[0] : 90, 'no_visit_days' => null, 'has_open_deals' => 'any', 'min_open_value' => null,
                    'created_within_days' => null, 'registry_active' => 'any',
                ],
                'sort' => 'last_activity',
            ],
            default => [],
        };
    }
}

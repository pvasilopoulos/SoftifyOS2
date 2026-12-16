<?php
/** Βοηθητικά για την προβολή της καταγραφής ενεργειών */

if (!function_exists('au_field_label')) {
    function au_field_label(string $k): string
    {
        static $map = [
            'name' => 'Επωνυμία / όνομα', 'trade_name' => 'Διακριτικός τίτλος', 'email' => 'Email', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό',
            'website' => 'Ιστότοπος', 'address' => 'Διεύθυνση', 'city' => 'Πόλη', 'postal_code' => 'Τ.Κ.', 'country' => 'Χώρα',
            'vat_number' => 'ΑΦΜ', 'tax_office' => 'ΔΟΥ', 'gemi_number' => 'ΓΕΜΗ', 'legal_form' => 'Νομική μορφή', 'kad_code' => 'ΚΑΔ', 'kad_descr' => 'Δραστηριότητα',
            'registry_status' => 'Κατάσταση μητρώου', 'registry_active' => 'Ενεργή στην ΑΑΔΕ',
            'industry_id' => 'Κλάδος', 'source_id' => 'Πηγή', 'region_id' => 'Νομός', 'owner_id' => 'Υπεύθυνος', 'created_by' => 'Δημιουργός',
            'description' => 'Περιγραφή', 'employees' => 'Εργαζόμενοι', 'annual_revenue' => 'Ετήσιος τζίρος', 'deleted_at' => 'Διαγραφή',
            'first_name' => 'Όνομα', 'last_name' => 'Επώνυμο', 'job_title' => 'Θέση', 'lifecycle' => 'Στάδιο σχέσης', 'lead_score' => 'Βαθμολογία',
            'company_id' => 'Πελάτης', 'contact_id' => 'Επαφή', 'branch_id' => 'Υποκατάστημα', 'deal_id' => 'Ευκαιρία', 'birthday' => 'Γενέθλια',
            'notes' => 'Σημειώσεις', 'do_not_contact' => 'Χωρίς επικοινωνία',
            'title' => 'Τίτλος', 'pipeline_id' => 'Pipeline', 'stage_id' => 'Στάδιο', 'amount' => 'Ποσό', 'currency' => 'Νόμισμα', 'probability' => 'Πιθανότητα %',
            'expected_close' => 'Αναμενόμενο κλείσιμο', 'status' => 'Κατάσταση', 'lost_reason_id' => 'Λόγος απώλειας', 'lost_note' => 'Σημείωση απώλειας',
            'priority' => 'Προτεραιότητα', 'closed_at' => 'Κλείσιμο', 'position' => 'Σειρά',
            'type' => 'Τύπος', 'subject' => 'Θέμα', 'body' => 'Σημειώσεις', 'due_at' => 'Προθεσμία', 'duration_min' => 'Διάρκεια (λ.)', 'outcome' => 'Αποτέλεσμα',
            'done_at' => 'Ολοκληρώθηκε', 'assigned_to' => 'Ανατέθηκε σε',
            'is_active' => 'Ενεργό', 'active' => 'Ενεργό', 'status_id' => 'Κατάσταση', 'label' => 'Ετικέτα', 'color' => 'Χρώμα', 'price' => 'Τιμή', 'sku' => 'Κωδικός',
            'password' => 'Κωδικός', 'two_factor_enabled' => '2FA', 'locked_until' => 'Κλείδωμα έως', 'must_change_password' => 'Υποχρεωτική αλλαγή κωδικού',
            'check_in_at' => 'Check-in', 'check_out_at' => 'Check-out', 'signer_name' => 'Υπογράφων', 'lat' => 'Γεωγρ. πλάτος', 'lng' => 'Γεωγρ. μήκος',
            'from' => 'Από', 'to' => 'Προς', 'required' => 'Απαιτούμενο δικαίωμα', 'message' => 'Μήνυμα', 'size' => 'Μέγεθος', 'table' => 'Πίνακας',
            'filters' => 'Φίλτρα', 'results' => 'Αποτελέσματα', 'mode' => 'Τρόπος', 'hint' => 'Με οδηγία',
        ];
        return $map[$k] ?? str_replace('_', ' ', $k);
    }

    /** Μορφοποίηση τιμής για ανάγνωση: ονόματα αντί για id, ημερομηνίες, ναι/όχι */
    function au_value(string $field, mixed $v, array $resolved): string
    {
        if ($v === null || $v === '') {
            return '<span class="au-null">—</span>';
        }
        if (is_bool($v)) {
            return $v ? 'Ναι' : 'Όχι';
        }
        if (is_array($v)) {
            $flat = array_is_list($v) ? implode(', ', array_map(static fn ($x) => is_scalar($x) ? (string) $x : json_encode($x, JSON_UNESCAPED_UNICODE), $v))
                : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return '<span class="au-mono">' . e(mb_strimwidth((string) $flat, 0, 300, '…')) . '</span>';
        }
        $s = (string) $v;
        if (isset($resolved[$field]) && is_numeric($s)) {
            $name = $resolved[$field][$s] ?? null;
            return $name !== null ? e($name) . ' <span class="au-id">#' . e($s) . '</span>' : '<span class="au-id">#' . e($s) . '</span>';
        }
        if ((str_starts_with($field, 'is_') || in_array($field, ['active', 'registry_active', 'do_not_contact', 'must_change_password', 'two_factor_enabled'], true)) && in_array($s, ['0', '1'], true)) {
            return $s === '1' ? 'Ναι' : 'Όχι';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $s)) {
            $t = strtotime($s);
            return e(date(strlen($s) > 10 ? 'd/m/Y H:i' : 'd/m/Y', $t));
        }
        if (in_array($field, ['amount', 'annual_revenue', 'price'], true) && is_numeric($s)) {
            return e(number_format((float) $s, 2, ',', '.')) . ' €';
        }
        return e(mb_strimwidth($s, 0, 400, '…'));
    }

    function au_day_label(string $date): string
    {
        static $days = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];
        $t = strtotime($date);
        $rel = match (date('Y-m-d', $t)) {
            date('Y-m-d') => 'Σήμερα · ',
            date('Y-m-d', strtotime('-1 day')) => 'Χθες · ',
            default => '',
        };
        return $rel . $days[(int) date('w', $t)] . ' ' . date('d/m/Y', $t);
    }
}

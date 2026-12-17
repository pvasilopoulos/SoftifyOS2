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
            'role_id' => 'Ρόλος', 'permission_id' => 'Δικαίωμα', 'user_id' => 'Χρήστης', 'key' => 'Κλειδί', 'value' => 'Τιμή',
            'ai_enabled' => 'AI ενεργό', 'ai_web_search' => 'AI: αναζήτηση στο διαδίκτυο', 'ai_model' => 'Μοντέλο AI', 'ai_api_key' => 'Κλειδί API AI', 'app_name' => 'Όνομα εφαρμογής',
            'columns' => 'Στήλες', 'sort' => 'Ταξινόμηση', 'scope' => 'Εμβέλεια', 'scope_id' => 'Αφορά', 'entity' => 'Οντότητα', 'list' => 'Λίστα',
            'field_key' => 'Κλειδί πεδίου', 'options' => 'Επιλογές', 'show_in_list' => 'Στη λίστα', 'help' => 'Βοήθεια', 'code' => 'Κωδικός',
            'floor' => 'Όροφος', 'area_m2' => 'Εμβαδόν m²', 'capacity' => 'Χωρητικότητα', 'season_months' => 'Μήνες λειτουργίας',
            'start_year' => 'Έτος έναρξης', 'end_year' => 'Έτος λήξης', 'is_headquarters' => 'Έδρα', 'opening_hours' => 'Ωράριο',
            'number' => 'Αριθμός', 'issue_date' => 'Ημ. έκδοσης', 'due_date' => 'Λήξη', 'total' => 'Σύνολο', 'subtotal' => 'Καθαρή αξία',
            'vat_total' => 'ΦΠΑ', 'amount_paid' => 'Εξοφλημένο', 'quantity' => 'Ποσότητα', 'unit_price' => 'Τιμή μονάδας', 'vat_rate' => 'ΦΠΑ %',
        ];
        if (!isset($map[$k]) && str_contains($k, '.')) {
            [$a, $b] = explode('.', $k, 2);
            return au_field_label($a) . ' › ' . au_field_label($b);
        }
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

    /** Πίνακας Πεδίο / Πριν → Μετά */
    function au_diff_table(array $changes, array $resolved): string
    {
        $h = '<table class="au-diff"><thead><tr><th>Πεδίο</th><th>Πριν</th><th></th><th>Μετά</th></tr></thead><tbody>';
        foreach ($changes as $f => $ch) {
            $from = is_array($ch) && array_key_exists('from', $ch) ? $ch['from'] : null;
            $to = is_array($ch) && array_key_exists('to', $ch) ? $ch['to'] : $ch;
            $h .= '<tr><th>' . e(au_field_label((string) $f)) . '</th><td class="au-old">' . au_value((string) $f, $from, $resolved)
                . '</td><td class="au-arrow">→</td><td class="au-new">' . au_value((string) $f, $to, $resolved) . '</td></tr>';
        }
        return $h . '</tbody></table>';
    }

    function au_table_label(string $t): string
    {
        static $map = [
            'settings' => 'Ρυθμίσεις εφαρμογής', 'tenant_settings' => 'Ρυθμίσεις οργανισμού', 'users' => 'Χρήστης', 'roles' => 'Ρόλος',
            'role_permissions' => 'Δικαίωμα ρόλου', 'user_roles' => 'Ρόλος χρήστη', 'user_permissions' => 'Δικαίωμα χρήστη', 'permissions' => 'Δικαίωμα',
            'tenants' => 'Οργανισμός', 'tenant_users' => 'Μέλος οργανισμού', 'crm_companies' => 'Πελάτης', 'crm_contacts' => 'Επαφή', 'crm_deals' => 'Ευκαιρία',
            'crm_activities' => 'Δραστηριότητα', 'crm_branches' => 'Υποκατάστημα', 'crm_spaces' => 'Χώρος', 'crm_products' => 'Προϊόν',
            'crm_documents' => 'Παραστατικό', 'crm_document_items' => 'Γραμμή παραστατικού', 'crm_lists' => 'Τιμή λίστας', 'crm_tags' => 'Ετικέτα',
            'crm_taggables' => 'Ετικέτα εγγραφής', 'crm_custom_fields' => 'Πεδίο', 'crm_custom_values' => 'Τιμή πεδίου', 'crm_stages' => 'Στάδιο',
            'crm_pipelines' => 'Pipeline', 'crm_list_views' => 'Προβολή λίστας', 'crm_nav_menus' => 'Μενού', 'crm_teams' => 'Ομάδα',
            'crm_team_members' => 'Μέλος ομάδας', 'crm_visits' => 'Επίσκεψη', 'crm_visit_photos' => 'Φωτογραφία επίσκεψης', 'crm_webhooks' => 'Webhook',
            'crm_automations' => 'Αυτοματισμός', 'crm_sequences' => 'Αρίθμηση',
        ];
        return $map[$t] ?? $t;
    }

    /** «role_id=3,permission_id=12» → «Ρόλος: Πωλητής · Δικαίωμα: crm.deals.edit» */
    function au_composite_label(string $id, array $resolved): string
    {
        if (!str_contains($id, '=')) {
            return '#' . $id;
        }
        $out = [];
        foreach (explode(',', $id) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            $out[] = au_field_label($k) . ': ' . ($resolved[$k][$v] ?? ('#' . $v));
        }
        return implode(' · ', $out);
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

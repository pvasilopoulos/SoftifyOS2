<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;

/**
 * Ρυθμίσεις tickets ανά οργανισμό (tenant settings «tickets_*») και προεπιλεγμένες λίστες.
 * Οι λίστες (καταστάσεις, προτεραιότητες, τύποι, αιτίες, ένα τμήμα) δημιουργούνται την πρώτη φορά που χρειάζονται.
 */
final class Setup
{
    /** κλειδί => [προεπιλογή, ετικέτα, κανόνας] */
    public const SETTINGS = [
        'number_format'        => ['T-{0000}', 'Μορφή αριθμού', 'max:40'],
        'number_reset'         => ['never', 'Μηδενισμός αρίθμησης', 'in:never,yearly'],
        'default_department'   => ['', 'Προεπιλεγμένο τμήμα', 'nullable|integer'],
        'require_category'     => ['0', 'Υποχρεωτική κατηγορία', 'in:0,1'],
        'require_customer'     => ['0', 'Υποχρεωτικός πελάτης', 'in:0,1'],
        'require_resolution'   => ['0', 'Υποχρεωτική αιτία επίλυσης', 'in:0,1'],
        'require_time_on_close' => ['0', 'Υποχρεωτικός χρόνος εργασίας στο κλείσιμο', 'in:0,1'],
        'block_close_children' => ['1', 'Όχι κλείσιμο με ανοιχτά θυγατρικά', 'in:0,1'],
        'block_close_checklist' => ['0', 'Όχι κλείσιμο με ανοιχτό checklist', 'in:0,1'],
        'block_close_blocked'  => ['1', 'Όχι κλείσιμο όταν μπλοκάρεται από ανοιχτό ticket', 'in:0,1'],
        'assign_on_reply'      => ['1', 'Ανάθεση σε όποιον απαντά πρώτος', 'in:0,1'],
        'status_after_reply'   => ['pending', 'Κατάσταση μετά από απάντηση', 'in:keep,open,pending'],
        'status_after_customer' => ['open', 'Κατάσταση μετά από απάντηση πελάτη', 'in:keep,open'],
        'autoclose_days'       => ['5', 'Αυτόματο κλείσιμο επιλυμένων (ημέρες)', 'integer|between:0,365'],
        'pending_autoclose_days' => ['0', 'Επίλυση όταν ο πελάτης δεν απαντά (ημέρες)', 'integer|between:0,365'],
        'reopen_days'          => ['14', 'Απάντηση σε κλειστό: νέο ticket μετά από (ημέρες)', 'integer|between:0,3650'],
        'retention_months'     => ['0', 'Διαγραφή κλειστών μετά από (μήνες)', 'integer|between:0,600'],
        'time_tracking'        => ['optional', 'Καταγραφή χρόνου', 'in:off,optional,required'],
        'time_unit'            => ['1', 'Ελάχιστη μονάδα χρόνου (λεπτά)', 'integer|between:1,60'],
        'billable_default'     => ['0', 'Χρεώσιμος χρόνος από προεπιλογή', 'in:0,1'],
        'hourly_rate'          => ['0', 'Τιμή ώρας (€)', 'numeric'],
        'contract_auto'        => ['1', 'Αυτόματη σύνδεση του ενεργού συμβολαίου', 'in:0,1'],
        'invoice_grouping'     => ['ticket', 'Γραμμές τιμολογίου', 'in:ticket,entry,total'],
        'invoice_round'        => ['1', 'Στρογγυλοποίηση χρόνου τιμολόγησης (λεπτά)', 'integer|between:1,60'],
        'invoice_vat'          => ['', 'ΦΠΑ γραμμών χρόνου', 'nullable|numeric'],
        'invoice_product_id'   => ['', 'Υπηρεσία τιμολογίου', 'nullable|integer'],
        'asset_kinds'          => ['', 'Επιπλέον είδη εξοπλισμού', 'nullable|max:2000'],
        'warranty_alert_days'  => ['30', 'Σήμανση λήξης εγγύησης (ημέρες πριν)', 'integer|between:0,365'],
        // SoftiAI (φάση 6)
        'ai_enabled'           => ['1', 'SoftiAI στα tickets', 'in:0,1'],
        'ai_classify'          => ['off', 'Ταξινόμηση νέων tickets', 'in:off,suggest,apply'],
        'ai_sentiment'         => ['0', 'Διάθεση πελάτη σε κάθε νέο μήνυμα', 'in:0,1'],
        'ai_reply_tone'        => ['formal', 'Ύφος προτεινόμενων απαντήσεων', 'in:formal,friendly,brief'],
        'ai_instructions'      => ['', 'Οδηγίες για τις απαντήσεις', 'nullable|max:3000'],
        'ai_kb'                => ['1', 'Γνώση από λυμένα tickets και macros', 'in:0,1'],
        'ai_notes'             => ['1', 'Εσωτερικές σημειώσεις στο πλαίσιο', 'in:0,1'],
        // Γνωσιακή βάση, πύλη πελατών, αξιολογήσεις (φάση 7)
        'kb_public'            => ['1', 'Δημόσια γνωσιακή βάση', 'in:0,1'],
        'portal_enabled'       => ['0', 'Πύλη πελατών', 'in:0,1'],
        'portal_title'         => ['Κέντρο υποστήριξης', 'Τίτλος πύλης', 'required|max:120'],
        'portal_intro'         => ['', 'Κείμενο καλωσορίσματος', 'nullable|max:1000'],
        'portal_access'        => ['contacts', 'Ποιοι συνδέονται', 'in:contacts,requesters'],
        'portal_new_tickets'   => ['1', 'Νέα αιτήματα από την πύλη', 'in:0,1'],
        'portal_company'       => ['0', 'Οι επαφές βλέπουν τα αιτήματα όλης της εταιρείας', 'in:0,1'],
        'portal_attachments'   => ['1', 'Συνημμένα από πελάτες', 'in:0,1'],
        'portal_close'         => ['1', 'Ο πελάτης μπορεί να κλείσει το αίτημά του', 'in:0,1'],
        'portal_assignees'     => ['none', 'Ποιους υπευθύνους βλέπει ο πελάτης', 'in:none,primary,all'],
        'csat_enabled'         => ['0', 'Αξιολόγηση μετά την επίλυση', 'in:0,1'],
        'csat_delay_hours'     => ['0', 'Αποστολή μετά από (ώρες)', 'integer|between:0,168'],
        'csat_scale'           => ['5', 'Κλίμακα', 'in:2,5'],
        'csat_comment'         => ['1', 'Σχόλιο με την αξιολόγηση', 'in:0,1'],
        'csat_expire_days'     => ['30', 'Ισχύς συνδέσμου (ημέρες)', 'integer|between:1,365'],
        // Πρότυπα email: σειρά των επιπέδων στο «Ποιο πρότυπο φεύγει»
        'template_order'       => ['type,category,priority,channel,department,mailbox', 'Σειρά επιλογής προτύπου email', 'max:120'],
    ];

    /** Ρυθμίσεις της σελίδας «Πύλη, φόρμα & CSAT» */
    public const PORTAL_KEYS = ['kb_public', 'portal_enabled', 'portal_title', 'portal_intro', 'portal_access', 'portal_new_tickets', 'portal_company',
        'portal_attachments', 'portal_close', 'portal_assignees', 'csat_enabled', 'csat_delay_hours', 'csat_scale', 'csat_comment', 'csat_expire_days'];

    /** Ρυθμίσεις της σελίδας «Χρόνος & χρέωση» (οι υπόλοιπες είναι στα «Γενικά») */
    public const BILLING_KEYS = ['time_tracking', 'time_unit', 'billable_default', 'hourly_rate', 'contract_auto', 'invoice_grouping', 'invoice_round', 'invoice_vat', 'invoice_product_id', 'asset_kinds', 'warranty_alert_days'];
    /** Ρυθμίσεις της σελίδας «SoftiAI» */
    /** Ρυθμίσεις της σελίδας «Ποιο πρότυπο φεύγει» */
    public const TEMPLATE_KEYS = ['template_order'];
    public const AI_KEYS = ['ai_enabled', 'ai_classify', 'ai_sentiment', 'ai_reply_tone', 'ai_instructions', 'ai_kb', 'ai_notes'];

    private static array $done = [];

    public static function get(string $key, ?int $tid = null): string
    {
        $def = self::SETTINGS[$key][0] ?? '';
        return (string) (Tenant::setting('tickets_' . $key, $def, $tid) ?? $def);
    }

    public static function set(string $key, string $value, ?int $tid = null): void
    {
        Tenant::setSetting('tickets_' . $key, $value, $tid);
    }

    public static function all(?int $tid = null): array
    {
        $out = [];
        foreach (self::SETTINGS as $k => $_) {
            $out[$k] = self::get($k, $tid);
        }
        return $out;
    }

    /** Προεπιλεγμένες λίστες του οργανισμού (μία φορά) */
    public static function ensure(?int $tid = null): void
    {
        $tid ??= (int) Tenant::id();
        if (!$tid || isset(self::$done[$tid])) {
            return;
        }
        self::$done[$tid] = true;
        if (db()->value('SELECT 1 FROM ticket_statuses WHERE tenant_id = ? LIMIT 1', [$tid])) {
            return;
        }
        $i = 0;
        foreach ([
            ['Νέο', '#3b82f6', 'new', 0, 1], ['Ανοιχτό', '#f59e0b', 'open', 0, 0], ['Σε αναμονή πελάτη', '#8b5cf6', 'pending', 1, 0],
            ['Σε αναμονή τρίτου', '#a855f7', 'pending', 1, 0], ['Επιλύθηκε', '#10b981', 'solved', 1, 0], ['Κλειστό', '#64748b', 'closed', 1, 0],
        ] as [$n, $c, $cat, $p, $d]) {
            db()->insert('ticket_statuses', ['tenant_id' => $tid, 'name' => $n, 'color' => $c, 'category' => $cat, 'pauses_sla' => $p, 'is_default' => $d, 'sort' => ++$i]);
        }
        $i = 0;
        foreach ([['Χαμηλή', '#94a3b8', 1, 0], ['Κανονική', '#3b82f6', 2, 1], ['Υψηλή', '#f59e0b', 3, 0], ['Επείγουσα', '#ef4444', 4, 0]] as [$n, $c, $w, $d]) {
            db()->insert('ticket_priorities', ['tenant_id' => $tid, 'name' => $n, 'color' => $c, 'weight' => $w, 'is_default' => $d, 'sort' => ++$i]);
        }
        $i = 0;
        foreach ([
            ['Αίτημα', 'inbox', '#3b82f6', 'request', 1], ['Βλάβη', 'alert', '#ef4444', 'incident', 0], ['Ερώτηση', 'info', '#0ea5e9', 'question', 0],
            ['Πρόβλημα', 'flag', '#f97316', 'problem', 0], ['Αλλαγή', 'refresh', '#8b5cf6', 'change', 0],
        ] as [$n, $ic, $c, $k, $d]) {
            db()->insert('ticket_types', ['tenant_id' => $tid, 'name' => $n, 'icon' => $ic, 'color' => $c, 'kind' => $k, 'is_default' => $d, 'sort' => ++$i]);
        }
        $i = 0;
        foreach (['Λύθηκε', 'Δόθηκαν οδηγίες στον πελάτη', 'Διπλό ticket', 'Χωρίς απάντηση πελάτη', 'Δεν αναπαράγεται', 'Εκτός αντικειμένου'] as $n) {
            db()->insert('ticket_resolutions', ['tenant_id' => $tid, 'name' => $n, 'sort' => ++$i]);
        }
        if (!db()->value('SELECT 1 FROM ticket_departments WHERE tenant_id = ? LIMIT 1', [$tid])) {
            db()->insert('ticket_departments', ['tenant_id' => $tid, 'name' => 'Υποστήριξη', 'color' => '#6366f1', 'visibility' => 'all', 'sort' => 1, 'created_at' => now()]);
        }
        Lists::flush();
    }
}

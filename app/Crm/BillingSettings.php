<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Ρυθμίσεις τιμολόγησης ανά οργανισμό (προσφορές & τιμολόγια), στον πίνακα tenant_settings.
 * Η σελίδα: /crm/billing/settings (δικαίωμα crm.billing.customize).
 */
final class BillingSettings
{
    public const DEFAULT_VAT_RATES = ['24', '13', '6', '0'];
    public const DEFAULT_UNITS = ['τεμ.', 'ώρα', 'ημέρα', 'μήνας', 'έτος', 'kg', 'm', 'm²', 'λίτρο', 'πακέτο', 'άδεια', 'project'];
    public const DEFAULT_METHODS = ['Τραπεζική κατάθεση', 'Μετρητά', 'Κάρτα', 'Επιταγή', 'Άλλο'];

    /** κλειδί => [προεπιλογή, κανόνας επικύρωσης] */
    public const FIELDS = [
        // Αρίθμηση
        'quote_prefix'           => ['ΠΡΦ-{Y}-', 'nullable|max:20'],
        'invoice_prefix'         => ['ΤΙΜ-{Y}-', 'nullable|max:20'],
        'number_padding'         => ['4', 'required|between:1,8'],
        // Προεπιλογές
        'default_vat'            => ['24', 'required|numeric'],
        'quote_validity_days'    => ['30', 'required|between:1,365'],
        'invoice_due_days'       => ['30', 'required|between:0,365'],
        'default_unit'           => ['τεμ.', 'nullable|max:20'],
        // Κείμενα
        'quote_notes'            => ['', 'nullable|max:3000'],
        'invoice_notes'          => ['', 'nullable|max:3000'],
        'quote_terms'            => ['', 'nullable|max:3000'],
        'invoice_terms'          => ['', 'nullable|max:3000'],
        'document_terms'         => ['', 'nullable|max:3000'],
        'document_footer'        => ['', 'nullable|max:500'],
        // Λίστες (JSON)
        'vat_rates'              => ['', 'nullable|max:500'],
        'units'                  => ['', 'nullable|max:2000'],
        'payment_methods'        => ['', 'nullable|max:2000'],
        // Κανόνες
        'max_discount_pct'       => ['0', 'required|between:0,100'],
        'require_company'        => ['0', 'required|in:0,1'],
        'quote_auto_expire'      => ['1', 'required|in:0,1'],
        'quote_edit_sent'        => ['1', 'required|in:0,1'],
        'quote_win_deal_default' => ['1', 'required|in:0,1'],
        'invoice_issue_requires_items' => ['1', 'required|in:0,1'],
        'print_show_iban'        => ['1', 'required|in:0,1'],
    ];

    public const FLAGS = ['require_company', 'quote_auto_expire', 'quote_edit_sent', 'quote_win_deal_default', 'invoice_issue_requires_items', 'print_show_iban'];

    public static function get(string $key): string
    {
        $v = Tenant::setting($key);
        return $v === null ? (string) (self::FIELDS[$key][0] ?? '') : (string) $v;
    }

    public static function flag(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $out[$k] = self::get($k);
        }
        return $out;
    }

    /** Λίστα αποθηκευμένη ως JSON (με προεπιλογή όταν λείπει/είναι κενή) */
    private static function list(string $key, array $default): array
    {
        $raw = self::get($key);
        $list = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($list) && $list ? array_values(array_map('strval', $list)) : $default;
    }

    /** Συντελεστές ΦΠΑ (κείμενο, π.χ. «24», «5.5») */
    public static function vatRates(): array
    {
        return self::list('vat_rates', self::DEFAULT_VAT_RATES);
    }

    public static function units(): array
    {
        return self::list('units', self::DEFAULT_UNITS);
    }

    public static function paymentMethods(): array
    {
        return self::list('payment_methods', self::DEFAULT_METHODS);
    }

    public static function defaultUnit(): string
    {
        return self::get('default_unit') ?: 'τεμ.';
    }

    /** Όροι για νέο έγγραφο: ειδικοί του τύπου, αλλιώς οι κοινοί */
    public static function terms(string $type): string
    {
        return self::get($type . '_terms') ?: self::get('document_terms');
    }

    public static function notes(string $type): string
    {
        return self::get($type . '_notes');
    }

    /** Μέγιστη έκπτωση γραμμής για τον τρέχοντα χρήστη (null = χωρίς όριο) */
    public static function maxDiscount(): ?float
    {
        $max = (float) str_replace(',', '.', self::get('max_discount_pct'));
        return $max > 0 && !can('crm.billing.discount') ? $max : null;
    }

    /** Ανάλυση λίστας από textarea (μία τιμή ανά γραμμή), χωρίς διπλότυπα */
    public static function parseLines(string $text, int $maxLen = 50): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line !== '' && mb_strlen($line) <= $maxLen && !in_array($line, $out, true)) {
                $out[] = $line;
            }
        }
        return $out;
    }

    /** Τα δικαιώματα της τιμολόγησης, για τον πίνακα της σελίδας ρυθμίσεων */
    public const PERMISSIONS = [
        'Προσφορές' => ['crm.quotes.view', 'crm.quotes.create', 'crm.quotes.edit', 'crm.quotes.send', 'crm.quotes.approve', 'crm.quotes.convert', 'crm.quotes.delete', 'crm.quotes.export'],
        'Τιμολόγια' => ['crm.invoices.view', 'crm.invoices.create', 'crm.invoices.edit', 'crm.invoices.issue', 'crm.invoices.payments', 'crm.invoices.cancel', 'crm.invoices.delete', 'crm.invoices.export'],
        'Γενικά'    => ['crm.billing.customize', 'crm.billing.discount'],
    ];
}

<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    private array $errors = [];
    private array $clean = [];

    public function __construct(private array $data, array $rules)
    {
        foreach ($rules as $field => $ruleString) {
            $this->check($field, explode('|', $ruleString));
        }
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    /** Καθαρισμένα δεδομένα (trim, κενά → null) μόνο για τα πεδία με κανόνες */
    public function validated(): array
    {
        return $this->clean;
    }

    private function check(string $field, array $rules): void
    {
        $value = $this->data[$field] ?? null;
        if (is_string($value)) {
            $value = trim($value);
        }
        $empty = $value === null || $value === '' || $value === [];
        $this->clean[$field] = $empty ? null : $value;

        if ($empty) {
            if (in_array('required', $rules, true)) {
                $this->errors[$field] = 'Το πεδίο είναι υποχρεωτικό.';
            }
            return;
        }

        foreach ($rules as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            $error = $this->rule($name, $arg, $field, $value);
            if ($error !== null) {
                $this->errors[$field] = $error;
                return;
            }
        }
    }

    private function rule(string $name, ?string $arg, string $field, mixed $value): ?string
    {
        $str = is_scalar($value) ? (string) $value : '';

        return match ($name) {
            'required', 'nullable' => null,
            'email'      => filter_var($str, FILTER_VALIDATE_EMAIL) ? null : 'Μη έγκυρη διεύθυνση email.',
            'min'        => mb_strlen($str) >= (int) $arg ? null : "Τουλάχιστον {$arg} χαρακτήρες.",
            'max'        => mb_strlen($str) <= (int) $arg ? null : "Το πολύ {$arg} χαρακτήρες.",
            'in'         => in_array($str, explode(',', (string) $arg), true) ? null : 'Μη έγκυρη επιλογή.',
            'integer'    => filter_var($str, FILTER_VALIDATE_INT) !== false ? null : 'Πρέπει να είναι ακέραιος αριθμός.',
            'between'    => $this->between($str, (string) $arg),
            'confirmed'  => $str === (string) ($this->data[$field . '_confirmation'] ?? '') ? null : 'Η επιβεβαίωση δεν ταιριάζει.',
            'alpha_dash' => preg_match('/^[A-Za-z0-9_.\-]+$/', $str) ? null : 'Επιτρέπονται λατινικά γράμματα, αριθμοί, _ . -',
            'slug'       => preg_match('/^[a-z][a-z0-9_]*$/', $str) ? null : 'Μόνο πεζά λατινικά, αριθμοί και _ (π.χ. sales_team).',
            'permission' => preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*(\.\*)?$/', $str) ? null : 'Μορφή: module.action (π.χ. reports.view ή reports.*).',
            'color'      => preg_match('/^#[0-9a-fA-F]{6}$/', $str) ? null : 'Μη έγκυρο χρώμα.',
            'date'       => strtotime($str) !== false ? null : 'Μη έγκυρη ημερομηνία.',
            'future'     => strtotime($str) > time() ? null : 'Η ημερομηνία πρέπει να είναι στο μέλλον.',
            'unique'     => $this->unique($str, (string) $arg),
            'password'   => $this->password($str),
            'numeric'    => is_numeric(str_contains($str, ',') ? str_replace(',', '.', str_replace('.', '', $str)) : $str) ? null : 'Πρέπει να είναι αριθμός.',
            'url'        => filter_var($str, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $str) ? null : 'Μη έγκυρη διεύθυνση (http/https).',
            'datetime'   => strtotime($str) !== false ? null : 'Μη έγκυρη ημερομηνία/ώρα.',
            default      => null,
        };
    }

    private function between(string $value, string $arg): ?string
    {
        [$min, $max] = array_map('intval', explode(',', $arg));
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < $min || (int) $value > $max) {
            return "Τιμή από {$min} έως {$max}.";
        }
        return null;
    }

    private function unique(string $value, string $arg): ?string
    {
        [$table, $column, $except] = array_pad(explode(',', $arg), 3, null);
        $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?";
        $params = [$value];
        if ($except !== null && $except !== '') {
            $sql .= ' AND id <> ?';
            $params[] = (int) $except;
        }
        return (int) db()->value($sql, $params) > 0 ? 'Η τιμή χρησιμοποιείται ήδη.' : null;
    }

    private function password(string $value): ?string
    {
        $min = max(6, (int) setting('password_min_length', 8));
        if (mb_strlen($value) < $min || !preg_match('/\pL/u', $value) || !preg_match('/\d/', $value)) {
            return "Τουλάχιστον {$min} χαρακτήρες, με γράμματα και αριθμούς.";
        }
        return null;
    }
}

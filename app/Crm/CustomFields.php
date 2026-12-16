<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Database;
use App\Core\Tenant;

/**
 * Προσαρμοσμένα πεδία (EAV) ανά οργανισμό για contact | company | branch | space | deal.
 * Στις φόρμες τα πεδία στέλνονται ως cf[<field_key>].
 */
final class CustomFields
{
    public const ENTITIES = ['contact' => 'Επαφές', 'company' => 'Πελάτες', 'branch' => 'Υποκαταστήματα', 'space' => 'Χώροι', 'deal' => 'Ευκαιρίες', 'quote' => 'Προσφορές', 'invoice' => 'Τιμολόγια'];

    public const TYPES = [
        'text'        => 'Κείμενο',
        'textarea'    => 'Πολύ κείμενο',
        'number'      => 'Αριθμός',
        'date'        => 'Ημερομηνία',
        'select'      => 'Λίστα επιλογής',
        'multiselect' => 'Πολλαπλή επιλογή',
        'checkbox'    => 'Ναι / Όχι',
        'email'       => 'Email',
        'url'         => 'Σύνδεσμος (URL)',
        'phone'       => 'Τηλέφωνο',
    ];

    private static array $cache = [];

    public static function fields(string $entity, bool $activeOnly = true): array
    {
        $tid = (int) Tenant::id();
        $key = $tid . $entity . (int) $activeOnly;
        if (!isset(self::$cache[$key])) {
            $rows = db()->all(
                'SELECT * FROM crm_custom_fields WHERE tenant_id = ? AND entity = ?' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY position, id',
                [$tid, $entity]
            );
            foreach ($rows as &$r) {
                $r['options'] = $r['options'] ? (json_decode($r['options'], true) ?: []) : [];
            }
            self::$cache[$key] = $rows;
        }
        return self::$cache[$key];
    }

    public static function listFields(string $entity): array
    {
        return array_values(array_filter(self::fields($entity), static fn ($f) => (int) $f['show_in_list'] === 1));
    }

    /** @return array<string, string|null> field_key => value */
    public static function values(string $entity, int $id): array
    {
        return self::valuesFor($entity, [$id])[$id] ?? [];
    }

    /** @return array<int, array<string, string|null>> */
    public static function valuesFor(string $entity, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $fields = self::fields($entity, false);
        if (!$ids || !$fields) {
            return [];
        }
        $byId = array_column($fields, 'field_key', 'id');
        $fids = array_keys($byId);
        $out = [];
        foreach (db()->all(
            'SELECT field_id, entity_id, value FROM crm_custom_values
             WHERE field_id IN (' . Database::in($fids) . ') AND entity_id IN (' . Database::in($ids) . ')',
            [...$fids, ...$ids]
        ) as $r) {
            $out[(int) $r['entity_id']][$byId[(int) $r['field_id']]] = $r['value'];
        }
        return $out;
    }

    /** Επικύρωση· επιστρέφει errors με κλειδί cf.<key> */
    public static function validate(string $entity, array $input): array
    {
        $errors = [];
        foreach (self::fields($entity) as $f) {
            $raw = $input[$f['field_key']] ?? null;
            $v = is_array($raw) ? implode(',', array_map('strval', $raw)) : trim((string) $raw);
            $key = 'cf.' . $f['field_key'];
            if ($v === '' && $f['type'] !== 'checkbox') {
                if ((int) $f['required'] === 1) {
                    $errors[$key] = "Το πεδίο «{$f['label']}» είναι υποχρεωτικό.";
                }
                continue;
            }
            $msg = match ($f['type']) {
                'number' => is_numeric(str_replace(',', '.', $v)) ? null : 'Πρέπει να είναι αριθμός.',
                'email'  => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Μη έγκυρο email.',
                'url'    => filter_var($v, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $v) ? null : 'Μη έγκυρη διεύθυνση (http/https).',
                'date'   => \DateTime::createFromFormat('Y-m-d', $v) ? null : 'Μη έγκυρη ημερομηνία.',
                'select' => in_array($v, $f['options'], true) ? null : 'Μη έγκυρη επιλογή.',
                'multiselect' => array_diff(explode(',', $v), $f['options']) ? 'Μη έγκυρη επιλογή.' : null,
                default  => mb_strlen($v) > 5000 ? 'Πολύ μεγάλο κείμενο.' : null,
            };
            if ($msg) {
                $errors[$key] = $msg;
            }
        }
        return $errors;
    }

    public static function save(string $entity, int $id, array $input): array
    {
        $before = self::values($entity, $id);
        $changes = [];
        foreach (self::fields($entity) as $f) {
            if (!array_key_exists($f['field_key'], $input) && $f['type'] !== 'checkbox' && $f['type'] !== 'multiselect') {
                continue;
            }
            $raw = $input[$f['field_key']] ?? null;
            $v = match ($f['type']) {
                'checkbox'    => !empty($raw) ? '1' : '0',
                'multiselect' => is_array($raw) ? implode(',', array_intersect(array_map('strval', $raw), $f['options'])) : '',
                'number'      => trim((string) $raw) === '' ? '' : (string) (float) str_replace(',', '.', (string) $raw),
                default       => trim((string) $raw),
            };
            if ($v === '') {
                db()->delete('crm_custom_values', 'field_id = ? AND entity_id = ?', [$f['id'], $id]);
            } else {
                db()->query(
                    'INSERT INTO crm_custom_values (field_id, entity_id, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
                    [$f['id'], $id, $v]
                );
            }
            if ((string) ($before[$f['field_key']] ?? '') !== $v) {
                $changes['cf.' . $f['field_key']] = ['from' => $before[$f['field_key']] ?? null, 'to' => $v === '' ? null : $v];
            }
        }
        return $changes;
    }

    public static function deleteFor(string $entity, int $id): void
    {
        db()->query(
            'DELETE cv FROM crm_custom_values cv JOIN crm_custom_fields cf ON cf.id = cv.field_id
             WHERE cf.tenant_id = ? AND cf.entity = ? AND cv.entity_id = ?',
            [Tenant::id(), $entity, $id]
        );
    }

    /** HTML inputs για τη φόρμα (μέσα σε .form-grid) */
    public static function formHtml(string $entity, array $values = [], string $idPrefix = 'cf_'): string
    {
        $old = \App\Core\Session::getFlash('_old', [])['cf'] ?? null;
        $errors = \App\Core\Session::getFlash('_errors', []);
        $html = '';
        foreach (self::fields($entity) as $f) {
            $k = $f['field_key'];
            $v = $old !== null ? ($old[$k] ?? '') : ($values[$k] ?? '');
            $name = 'cf[' . e($k) . ']';
            $id = e($idPrefix . $k);
            $req = (int) $f['required'] === 1 ? ' required' : '';
            $err = $errors['cf.' . $k] ?? null;
            $cls = 'input' . ($err ? ' is-invalid' : '');
            $wide = in_array($f['type'], ['textarea', 'multiselect'], true) ? ' span-2' : '';

            $control = match ($f['type']) {
                'textarea' => '<textarea class="' . $cls . '" id="' . $id . '" name="' . $name . '" rows="3"' . $req . '>' . e($v) . '</textarea>',
                'select'   => '<select class="' . $cls . '" id="' . $id . '" name="' . $name . '"' . $req . '><option value="">—</option>'
                    . implode('', array_map(static fn ($o) => '<option' . ((string) $v === (string) $o ? ' selected' : '') . '>' . e($o) . '</option>', $f['options']))
                    . '</select>',
                'multiselect' => '<div class="check-grid">' . implode('', array_map(
                    static fn ($o) => '<label class="check"><input type="checkbox" name="' . $name . '[]" value="' . e($o) . '"'
                        . (in_array((string) $o, is_array($v) ? $v : explode(',', (string) $v), true) ? ' checked' : '') . '> ' . e($o) . '</label>',
                    $f['options']
                )) . '</div>',
                'checkbox' => '<label class="switch-row"><span>' . e($f['label']) . '</span><span class="switch"><input type="checkbox" name="' . $name . '" value="1"' . ((string) $v === '1' ? ' checked' : '') . '><i></i></span></label>',
                default    => '<input class="' . $cls . '" id="' . $id . '" name="' . $name . '" value="' . e($v) . '" type="'
                    . (['date' => 'date', 'email' => 'email', 'url' => 'url', 'phone' => 'tel'][$f['type']] ?? 'text') . '"'
                    . ($f['type'] === 'number' ? ' inputmode="decimal"' : '') . $req . '>',
            };

            $html .= '<div class="field' . $wide . '">';
            if ($f['type'] !== 'checkbox') {
                $html .= '<label for="' . $id . '">' . e($f['label']) . ((int) $f['required'] === 1 ? ' <span class="req">*</span>' : '') . '</label>';
            }
            $html .= $control;
            if ($f['help']) {
                $html .= '<div class="help">' . e($f['help']) . '</div>';
            }
            if ($err) {
                $html .= '<div class="field-error">' . e($err) . '</div>';
            }
            $html .= '</div>';
        }
        return $html;
    }

    /** Εμφάνιση τιμής */
    public static function display(array $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '<span class="muted">—</span>';
        }
        return match ($field['type']) {
            'checkbox'    => $value === '1' ? '<span class="badge badge-success">Ναι</span>' : '<span class="badge badge-muted">Όχι</span>',
            'url'         => '<a href="' . e($value) . '" target="_blank" rel="noopener noreferrer">' . e(preg_replace('#^https?://#', '', $value)) . '</a>',
            'email'       => '<a href="mailto:' . e($value) . '">' . e($value) . '</a>',
            'phone'       => '<a href="tel:' . e($value) . '">' . e($value) . '</a>',
            'date'        => e(format_date($value, 'd/m/Y')),
            'number'      => e(number_el($value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2)),
            'multiselect' => implode(' ', array_map(static fn ($v) => '<span class="badge badge-muted">' . e($v) . '</span>', explode(',', $value))),
            'textarea'    => nl2br(e($value)),
            default       => e($value),
        };
    }

    /** Ετικέτα σφάλματος με το όνομα του πεδίου (για modals χωρίς inline σφάλματα) */
    public static function errorText(string $entity, array $errors): string
    {
        $labels = array_column(self::fields($entity), 'label', 'field_key');
        $out = [];
        foreach ($errors as $k => $msg) {
            $key = substr((string) $k, 3);
            $out[] = isset($labels[$key]) && !str_contains($msg, $labels[$key]) ? "«{$labels[$key]}»: {$msg}" : $msg;
        }
        return implode(' ', $out);
    }

    /** Απλό κείμενο (για CSV / API) */
    public static function plain(array $field, ?string $value): string
    {
        return $field['type'] === 'checkbox' ? ($value === '1' ? 'Ναι' : 'Όχι') : (string) $value;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}

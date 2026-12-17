<?php
declare(strict_types=1);

namespace App\Tickets;

use App\Core\Tenant;

/**
 * «Ποιο πρότυπο φεύγει»: για κάθε email-γεγονός (παραλαβή, εκτός ωραρίου, επίλυση, αξιολόγηση, σύνδεσμος πύλης)
 * επιλέγει ένα από τα ονομασμένα πρότυπα, με σειρά προτεραιότητας:
 *   επιλογή στο ticket → σετ του ticket → (τύπος, κατηγορία, προτεραιότητα, κανάλι, τμήμα, mailbox: σειρά από τις ρυθμίσεις) → προεπιλογή.
 * Κάθε επίπεδο δίνει πρότυπο, «κανένα email» ή τίποτα (συνέχεια στο επόμενο).
 */
final class TemplateMap
{
    /** Γεγονότα που αφορούν ticket (το portal_link στέλνεται χωρίς ticket και ορίζεται μόνο στην προεπιλογή και ανά τμήμα) */
    public const TICKET_EVENTS = ['ack', 'out_of_hours', 'solved', 'csat'];

    /** Γραμμές του πίνακα ανάθεσης: scope => [ετικέτα, ετικέτα ενός] */
    public const SCOPES = [
        'type'       => ['Τύπος', 'τύπος'],
        'category'   => ['Κατηγορία', 'κατηγορία'],
        'priority'   => ['Προτεραιότητα', 'προτεραιότητα'],
        'channel'    => ['Κανάλι', 'κανάλι'],
        'department' => ['Τμήμα', 'τμήμα'],
        'mailbox'    => ['Mailbox', 'mailbox'],
    ];

    /** Προεπιλεγμένη σειρά (ρύθμιση tickets_template_order) */
    public const DEFAULT_ORDER = ['type', 'category', 'priority', 'channel', 'department', 'mailbox'];

    /** Πεδίο του ticket ανά scope */
    private const FIELD = ['type' => 'type_id', 'category' => 'category_id', 'priority' => 'priority_id', 'channel' => 'channel', 'department' => 'department_id', 'mailbox' => 'mailbox_id'];

    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** Σειρά των μεσαίων επιπέδων (έγκυρη, χωρίς διπλά, με όσα λείπουν στο τέλος) */
    public static function order(?int $tid = null): array
    {
        $raw = array_map('trim', explode(',', Setup::get('template_order', $tid)));
        $out = array_values(array_unique(array_intersect($raw, self::DEFAULT_ORDER)));
        return array_merge($out, array_values(array_diff(self::DEFAULT_ORDER, $out)));
    }

    /** Όλες οι αναθέσεις: "scope|ref" => [event => template_id|null] */
    public static function all(int $tid): array
    {
        if (!isset(self::$cache['map'][$tid])) {
            $m = [];
            foreach (db()->all('SELECT scope, ref, event, template_id FROM ticket_template_map WHERE tenant_id = ?', [$tid]) as $r) {
                $m[$r['scope'] . '|' . $r['ref']][$r['event']] = $r['template_id'] !== null ? (int) $r['template_id'] : null;
            }
            self::$cache['map'][$tid] = $m;
        }
        return self::$cache['map'][$tid];
    }

    /** Πρότυπα του οργανισμού: id => γραμμή */
    public static function templates(int $tid): array
    {
        if (!isset(self::$cache['tpl'][$tid])) {
            $rows = db()->all('SELECT * FROM ticket_templates WHERE tenant_id = ? ORDER BY `key`, name, language, id', [$tid]);
            self::$cache['tpl'][$tid] = array_column($rows, null, 'id');
        }
        return self::$cache['tpl'][$tid];
    }

    /** Πρότυπα ενός γεγονότος για επιλογή (μία γραμμή ανά όνομα, προτιμάται η ελληνική): [id => όνομα] */
    public static function choices(string $event, int $tid): array
    {
        $out = [];
        $seen = [];
        $rows = array_filter(self::templates($tid), static fn ($r) => $r['key'] === $event);
        usort($rows, static fn ($a, $b) => [mb_strtolower((string) $a['name']), $a['language'] !== 'el', $a['id']] <=> [mb_strtolower((string) $b['name']), $b['language'] !== 'el', $b['id']]);
        foreach ($rows as $r) {
            $n = mb_strtolower((string) $r['name']);
            if (!isset($seen[$n])) {
                $seen[$n] = true;
                $out[(int) $r['id']] = (string) $r['name'];
            }
        }
        return $out;
    }

    /** Σετ προτύπων: id => όνομα */
    public static function sets(int $tid): array
    {
        if (!isset(self::$cache['sets'][$tid])) {
            self::$cache['sets'][$tid] = array_column(db()->all('SELECT id, name FROM ticket_template_sets WHERE tenant_id = ? ORDER BY name', [$tid]), 'name', 'id');
        }
        return self::$cache['sets'][$tid];
    }

    /** Επιλογές του ticket ανά γεγονός: [event => template_id (0 = κανένα email)] */
    public static function overrides(?array $t): array
    {
        $raw = json_decode((string) ($t['email_templates'] ?? ''), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $ev => $v) {
            if (in_array($ev, self::TICKET_EVENTS, true) && is_numeric($v)) {
                $out[$ev] = (int) $v;
            }
        }
        return $out;
    }

    public static function encodeOverrides(array $o): ?string
    {
        $o = array_intersect_key($o, array_flip(self::TICKET_EVENTS));
        return $o ? (string) json_encode(array_map('intval', $o)) : null;
    }

    /** Η μετάφραση του προτύπου στη γλώσσα του ticket (ίδιο γεγονός και όνομα), αλλιώς το ίδιο */
    public static function variant(array $tpl, string $lang, int $tid): array
    {
        if ($lang === '' || $tpl['language'] === $lang) {
            return $tpl;
        }
        foreach (self::templates($tid) as $r) {
            if ($r['key'] === $tpl['key'] && $r['language'] === $lang && mb_strtolower((string) $r['name']) === mb_strtolower((string) $tpl['name'])) {
                return $r;
            }
        }
        return $tpl;
    }

    /** Γονικά (για κατηγορία και τμήμα: το υπο-τμήμα / η υποκατηγορία κληρονομεί) */
    private static function chainIds(string $scope, string $ref): array
    {
        $ids = [$ref];
        $list = ['category' => 'categories', 'department' => 'departments'][$scope] ?? null;
        if ($list && ctype_digit($ref)) {
            $cur = Lists::one($list, (int) $ref);
            for ($i = 0; $cur && !empty($cur['parent_id']) && $i < 5; $i++) {
                $ids[] = (string) $cur['parent_id'];
                $cur = Lists::one($list, (int) $cur['parent_id']);
            }
        }
        return $ids;
    }

    /** Ετικέτα μιας γραμμής, π.χ. «Τύπος «Βλάβη»» */
    public static function rowLabel(string $scope, string $ref, int $tid): string
    {
        return match ($scope) {
            'ticket' => 'Επιλογή στο ticket',
            'default' => 'Προεπιλογή',
            'builtin' => 'Ενσωματωμένο κείμενο',
            'set' => 'Σετ «' . (self::sets($tid)[(int) $ref] ?? '#' . $ref) . '»',
            'channel' => 'Κανάλι «' . (Lists::CHANNELS[$ref][0] ?? $ref) . '»',
            'mailbox' => 'Mailbox «' . ((string) db()->value('SELECT address FROM ticket_mailboxes WHERE id = ? AND tenant_id = ?', [(int) $ref, $tid]) ?: '#' . $ref) . '»',
            default => (self::SCOPES[$scope][0] ?? $scope) . ' «' . Lists::name(['type' => 'types', 'category' => 'categories', 'priority' => 'priorities', 'department' => 'departments'][$scope] ?? '', (int) $ref, '#' . $ref) . '»',
        };
    }

    /**
     * Ποιο πρότυπο φεύγει για ένα γεγονός.
     * Επιστρέφει ['send' => bool, 'template' => γραμμή|null (null + send = ενσωματωμένο κείμενο), 'scope', 'ref', 'label' (πού βρέθηκε),
     *   'steps' => [[scope, ref, label, τιμή: null = συνέχεια | 0 = κανένα | id]]] για την εξήγηση στη «Δοκιμή».
     * $t μπορεί να είναι και ψευδο-ticket (π.χ. ['department_id' => 3] για τον σύνδεσμο πύλης).
     */
    public static function resolve(string $event, array $t, ?int $tid = null): array
    {
        $tid ??= (int) ($t['tenant_id'] ?? 0) ?: (int) Tenant::id();
        $map = self::all($tid);
        $tpls = self::templates($tid);
        $steps = [];
        $candidates = [];
        if (in_array($event, self::TICKET_EVENTS, true)) {
            $ov = self::overrides($t);
            $candidates[] = ['ticket', '', array_key_exists($event, $ov) ? $ov[$event] : null];
            if (!empty($t['email_set_id'])) {
                $candidates[] = ['set', (string) $t['email_set_id'], self::cell($map, 'set', (string) $t['email_set_id'], $event)];
            }
            foreach (self::order($tid) as $scope) {
                $v = $t[self::FIELD[$scope]] ?? null;
                if ($v === null || $v === '' || $v === 0 || $v === '0') {
                    continue;
                }
                foreach (self::chainIds($scope, (string) $v) as $ref) {
                    $candidates[] = [$scope, $ref, self::cell($map, $scope, $ref, $event)];
                }
            }
        } elseif (!empty($t['department_id'])) {
            foreach (self::chainIds('department', (string) $t['department_id']) as $ref) {
                $candidates[] = ['department', $ref, self::cell($map, 'department', $ref, $event)];
            }
        }
        $candidates[] = ['default', '', self::cell($map, 'default', '', $event)];

        $lang = (string) ($t['language'] ?? '') ?: 'el';
        foreach ($candidates as [$scope, $ref, $val]) {
            // πρότυπο που διαγράφηκε ή ανήκει σε άλλο γεγονός: σαν να μην έχει οριστεί
            if (is_int($val) && $val > 0 && (($tpls[$val]['key'] ?? null) !== $event)) {
                $val = null;
            }
            $steps[] = [$scope, $ref, self::rowLabel($scope, $ref, $tid), $val];
            if ($val === null) {
                continue;
            }
            $base = ['scope' => $scope, 'ref' => $ref, 'label' => self::rowLabel($scope, $ref, $tid), 'steps' => $steps];
            if ($val === 0) {
                return $base + ['send' => false, 'template' => null];
            }
            return $base + ['send' => true, 'template' => self::variant($tpls[$val], $lang, $tid)];
        }
        // καμία ανάθεση: το πρώτο πρότυπο του γεγονότος, αλλιώς το ενσωματωμένο κείμενο
        $first = null;
        foreach ($tpls as $r) {
            if ($r['key'] === $event && ($first === null || ($r['language'] === 'el' && $first['language'] !== 'el'))) {
                $first = $r;
            }
        }
        if ($first) {
            $steps[] = ['first', '', 'Πρώτο πρότυπο του γεγονότος', (int) $first['id']];
            return ['send' => true, 'template' => self::variant($first, $lang, $tid), 'scope' => 'default', 'ref' => '', 'label' => 'Προεπιλογή', 'steps' => $steps];
        }
        $steps[] = ['builtin', '', 'Ενσωματωμένο κείμενο', -1];
        return ['send' => isset(Templates::DEFAULTS[$event]), 'template' => null, 'scope' => 'builtin', 'ref' => '', 'label' => 'Ενσωματωμένο κείμενο', 'steps' => $steps];
    }

    /** null = δεν έχει οριστεί (συνέχεια), 0 = κανένα email, αλλιώς id προτύπου */
    private static function cell(array $map, string $scope, string $ref, string $event): ?int
    {
        $row = $map[$scope . '|' . $ref] ?? null;
        if ($row === null || !array_key_exists($event, $row)) {
            return null;
        }
        return $row[$event] ?? 0;
    }

    /** Αποθήκευση ενός κελιού: $value '' = συνέχεια (διαγραφή), 'none' = κανένα email, αλλιώς id προτύπου του γεγονότος */
    public static function setCell(int $tid, string $scope, string $ref, string $event, string $value): void
    {
        if ($value === '') {
            db()->query('DELETE FROM ticket_template_map WHERE tenant_id = ? AND scope = ? AND ref = ? AND event = ?', [$tid, $scope, $ref, $event]);
        } else {
            $id = $value === 'none' ? null : (int) $value;
            if ($id !== null && (self::templates($tid)[$id]['key'] ?? null) !== $event) {
                return;
            }
            db()->query('INSERT INTO ticket_template_map (tenant_id, scope, ref, event, template_id, updated_at) VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE template_id = VALUES(template_id), updated_at = VALUES(updated_at)', [$tid, $scope, $ref, $event, $id, now()]);
        }
        unset(self::$cache['map'][$tid]);
    }

    /** Όνομα τιμής επιλογής: null = αυτόματα, 0 = κανένα email, αλλιώς το όνομα του προτύπου */
    public static function valueName(?int $v, int $tid): string
    {
        return match (true) {
            $v === null => 'Αυτόματα',
            $v === 0 => 'Κανένα email',
            default => (string) (self::templates($tid)[$v]['name'] ?? '#' . $v),
        };
    }

    /** Επιλογές προτύπων στο ticket (σετ και ανά γεγονός), με καταγραφή στο ιστορικό ό,τι άλλαξε */
    public static function applyToTicket(array $t, array $overrides, ?int $setId, ?int $actor): bool
    {
        $tid = (int) $t['tenant_id'];
        $json = self::encodeOverrides($overrides);
        $old = self::overrides($t);
        $oldSet = !empty($t['email_set_id']) ? (int) $t['email_set_id'] : null;
        if ($json === ($t['email_templates'] ?? null) && $setId === $oldSet) {
            return false;
        }
        db()->update('tickets', ['email_templates' => $json, 'email_set_id' => $setId], 'id = ?', [$t['id']]);
        if ($setId !== $oldSet) {
            $sets = self::sets($tid);
            Tickets::event((int) $t['id'], 'field', 'Σετ προτύπων email', $oldSet ? ($sets[$oldSet] ?? '#' . $oldSet) : null, $setId ? ($sets[$setId] ?? '#' . $setId) : '', $actor);
        }
        foreach (self::TICKET_EVENTS as $ev) {
            $a = $old[$ev] ?? null;
            $b = $overrides[$ev] ?? null;
            if ($a !== $b) {
                Tickets::event((int) $t['id'], 'field', 'Πρότυπο email · ' . Templates::DEFAULTS[$ev][0], self::valueName($a, $tid), self::valueName($b, $tid), $actor);
            }
        }
        return true;
    }

    /** Επιλογές για τους αυτοματισμούς: $perEvent = «Γεγονός → πρότυπο / κανένα / αυτόματα» (τιμή "ev:id"), αλλιώς μόνο πρότυπα (id) */
    public static function actionOptions(int $tid, bool $perEvent): array
    {
        $out = [];
        foreach ($perEvent ? self::TICKET_EVENTS : array_keys(Templates::DEFAULTS) as $ev) {
            if (!$perEvent && in_array($ev, ['csat', 'portal_link'], true)) { // θέλουν σύνδεσμο που φτιάχνεται μόνο αυτόματα
                continue;
            }
            $label = Templates::DEFAULTS[$ev][0];
            foreach (self::choices($ev, $tid) as $id => $name) {
                $out[] = [$perEvent ? $ev . ':' . $id : (string) $id, $label . ' → ' . $name];
            }
            if ($perEvent) {
                $out[] = [$ev . ':none', $label . ' → Κανένα email'];
                $out[] = [$ev . ':auto', $label . ' → Αυτόματα (από τις ρυθμίσεις)'];
            }
        }
        return $out;
    }

    /** Σε πόσα κελιά (και tickets) χρησιμοποιείται ένα πρότυπο */
    public static function usage(int $templateId, int $tid): int
    {
        return (int) db()->value('SELECT COUNT(*) FROM ticket_template_map WHERE tenant_id = ? AND template_id = ?', [$tid, $templateId]);
    }

    /** Δημιουργία «Προεπιλογή» από το ενσωματωμένο κείμενο για γεγονότα χωρίς κανένα πρότυπο (π.χ. νέος οργανισμός) */
    public static function seed(int $tid): void
    {
        $have = array_flip(array_column(self::templates($tid), 'key'));
        $added = false;
        foreach (Templates::DEFAULTS as $key => [, , $subject, $body]) {
            if (isset($have[$key])) {
                continue;
            }
            $id = (int) db()->insert('ticket_templates', ['tenant_id' => $tid, 'key' => $key, 'name' => 'Προεπιλογή', 'language' => 'el', 'subject' => $subject,
                'body' => $body, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            // η προεπιλογή δείχνει στο νέο πρότυπο, εκτός αν έχει ήδη οριστεί (π.χ. «κανένα email»)
            db()->query('INSERT IGNORE INTO ticket_template_map (tenant_id, scope, ref, event, template_id, updated_at) VALUES (?, ?, ?, ?, ?, ?)', [$tid, 'default', '', $key, $id, now()]);
            $added = true;
        }
        if ($added) {
            self::flush();
        }
    }
}

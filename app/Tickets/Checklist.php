<?php
declare(strict_types=1);

namespace App\Tickets;

use RuntimeException;

/**
 * Checklist βημάτων ανά ticket και πρότυπα checklist (ανά τύπο / κατηγορία, προστίθενται αυτόματα στα νέα tickets).
 * Πρότυπο χωρίς τύπο και κατηγορία εφαρμόζεται μόνο χειροκίνητα.
 */
final class Checklist
{
    public const MAX_ITEMS = 100;

    public static function items(int $ticketId): array
    {
        return db()->all('SELECT c.*, u.name AS assignee_name, d.name AS done_name FROM ticket_checklist c
            LEFT JOIN users u ON u.id = c.assignee_id LEFT JOIN users d ON d.id = c.done_by WHERE c.ticket_id = ? ORDER BY c.sort, c.id', [$ticketId]);
    }

    public static function find(int $id, int $tid): ?array
    {
        return db()->first('SELECT c.* FROM ticket_checklist c JOIN tickets t ON t.id = c.ticket_id WHERE c.id = ? AND t.tenant_id = ?', [$id, $tid]);
    }

    /** [ολοκληρωμένα, σύνολο] */
    public static function progress(int $ticketId): array
    {
        $r = db()->first('SELECT COUNT(*) AS n, SUM(done_at IS NOT NULL) AS d FROM ticket_checklist WHERE ticket_id = ?', [$ticketId]);
        return [(int) ($r['d'] ?? 0), (int) ($r['n'] ?? 0)];
    }

    public static function add(array $t, string $title, ?int $assignee = null, ?string $due = null, ?int $actor = null): int
    {
        $title = mb_substr(trim($title), 0, 255);
        if ($title === '') {
            throw new RuntimeException('Γράψτε το βήμα.');
        }
        if ((int) db()->value('SELECT COUNT(*) FROM ticket_checklist WHERE ticket_id = ?', [$t['id']]) >= self::MAX_ITEMS) {
            throw new RuntimeException('Έως ' . self::MAX_ITEMS . ' βήματα ανά ticket.');
        }
        if ($assignee && !db()->value('SELECT 1 FROM tenant_users WHERE tenant_id = ? AND user_id = ?', [$t['tenant_id'], $assignee])) {
            $assignee = null;
        }
        $id = db()->insert('ticket_checklist', [
            'ticket_id' => $t['id'], 'title' => $title, 'assignee_id' => $assignee ?: null,
            'due_at' => $due ? date('Y-m-d H:i:s', (int) strtotime($due)) : null,
            'sort' => (int) db()->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM ticket_checklist WHERE ticket_id = ?', [$t['id']]), 'created_at' => now(),
        ]);
        if ($assignee && $assignee !== $actor) {
            Tickets::follow((int) $t['id'], $assignee);
        }
        return $id;
    }

    public static function toggle(array $item, int $uid, ?bool $done = null): bool
    {
        $done ??= $item['done_at'] === null;
        db()->update('ticket_checklist', ['done_at' => $done ? now() : null, 'done_by' => $done ? $uid : null], 'id = ?', [$item['id']]);
        Tickets::event((int) $item['ticket_id'], $done ? 'checklist_done' : 'checklist_undone', null, null, mb_substr((string) $item['title'], 0, 190), $uid);
        db()->query('UPDATE tickets SET updated_at = ?, last_activity_at = ? WHERE id = ?', [now(), now(), $item['ticket_id']]);
        return $done;
    }

    public static function remove(array $item): void
    {
        db()->query('DELETE FROM ticket_checklist WHERE id = ?', [$item['id']]);
    }

    public static function sort(int $ticketId, array $ids): void
    {
        $i = 0;
        foreach (array_map('intval', $ids) as $id) {
            db()->query('UPDATE ticket_checklist SET sort = ? WHERE id = ? AND ticket_id = ?', [++$i, $id, $ticketId]);
        }
    }

    // ================================================================== πρότυπα

    public static function templates(int $tid, bool $activeOnly = true): array
    {
        return db()->all('SELECT * FROM ticket_checklist_templates WHERE tenant_id = ?' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY name', [$tid]);
    }

    public static function templateItems(array $tpl): array
    {
        return array_slice(Fields::parseOptions((string) $tpl['items']), 0, self::MAX_ITEMS);
    }

    /** Προσθέτει τα βήματα ενός προτύπου (όσα δεν υπάρχουν ήδη με τον ίδιο τίτλο). Επιστρέφει πόσα πρόσθεσε. */
    public static function apply(array $t, array $tpl, ?int $actor = null): int
    {
        $have = array_map('mb_strtolower', array_column(db()->all('SELECT title FROM ticket_checklist WHERE ticket_id = ?', [$t['id']]), 'title'));
        $n = 0;
        foreach (self::templateItems($tpl) as $title) {
            if (in_array(mb_strtolower($title), $have, true)) {
                continue;
            }
            try {
                self::add($t, $title, null, null, $actor);
                $n++;
            } catch (RuntimeException) {
                break;
            }
        }
        if ($n) {
            Tickets::event((int) $t['id'], 'checklist_template', null, null, mb_substr((string) $tpl['name'], 0, 190), $actor);
        }
        return $n;
    }

    /** Πρότυπα που ταιριάζουν αυτόματα στο ticket (τύπος και/ή κατηγορία) */
    public static function automatic(array $t): array
    {
        return array_values(array_filter(self::templates((int) $t['tenant_id']), static fn ($p) => ($p['type_id'] || $p['category_id'])
            && (!$p['type_id'] || (int) $p['type_id'] === (int) $t['type_id'])
            && (!$p['category_id'] || (int) $p['category_id'] === (int) $t['category_id'])));
    }

    public static function register(): void
    {
        Tickets::$onCreate[] = static function (array $t): void {
            $t = db()->first('SELECT * FROM tickets WHERE id = ?', [$t['id']]) ?? $t; // μετά τους κανόνες
            Tickets::asSystem(static function () use ($t): void {
                foreach (self::automatic($t) as $tpl) {
                    self::apply($t, $tpl, null);
                }
            });
        };
        // Αλλαγή τύπου / κατηγορίας: προστίθενται τα βήματα των νέων προτύπων
        Tickets::$onUpdate[] = static function (array $before, array $after, array $changes): void {
            if (isset($changes['type_id']) || isset($changes['category_id'])) {
                Tickets::asSystem(static function () use ($after): void {
                    foreach (self::automatic($after) as $tpl) {
                        self::apply($after, $tpl, null);
                    }
                });
            }
        };
        Tickets::$closeChecks[] = static function (array $t): ?string {
            if (Setup::get('block_close_checklist', (int) $t['tenant_id']) !== '1') {
                return null;
            }
            [$done, $all] = self::progress((int) $t['id']);
            return $done < $all ? 'Ολοκληρώστε το checklist (' . ($all - $done) . ' βήματα ανοιχτά).' : null;
        };
    }
}

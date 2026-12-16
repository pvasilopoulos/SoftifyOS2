<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Database;
use App\Core\Tenant;

/** Ετικέτες ανά οργανισμό, πολυμορφικές (contact | company | deal) */
final class Tags
{
    private const PALETTE = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316', '#64748b'];

    public static function all(): array
    {
        return db()->all(
            'SELECT t.id, t.name, t.color, COUNT(tg.tag_id) AS uses FROM crm_tags t
             LEFT JOIN crm_taggables tg ON tg.tag_id = t.id
             WHERE t.tenant_id = ? GROUP BY t.id ORDER BY t.name',
            [Tenant::id()]
        );
    }

    /** @return array<int, array> entity_id => [tags] */
    public static function forEntities(string $type, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (db()->all(
            'SELECT tg.entity_id, t.id, t.name, t.color FROM crm_taggables tg JOIN crm_tags t ON t.id = tg.tag_id
             WHERE t.tenant_id = ? AND tg.entity_type = ? AND tg.entity_id IN (' . Database::in($ids) . ') ORDER BY t.name',
            [Tenant::id(), $type, ...$ids]
        ) as $r) {
            $out[(int) $r['entity_id']][] = $r;
        }
        return $out;
    }

    public static function names(string $type, int $id): array
    {
        return array_column(self::forEntities($type, [$id])[$id] ?? [], 'name');
    }

    /** Συγχρονισμός ετικετών από λίστα ονομάτων (δημιουργεί όσες λείπουν) */
    public static function sync(string $type, int $id, array|string $names): void
    {
        if (is_string($names)) {
            $names = explode(',', $names);
        }
        $names = array_values(array_unique(array_filter(array_map(
            static fn ($n) => mb_substr(trim((string) $n), 0, 50),
            $names
        ), static fn ($n) => $n !== '')));

        $tid = Tenant::id();
        db()->query(
            'DELETE tg FROM crm_taggables tg JOIN crm_tags t ON t.id = tg.tag_id
             WHERE t.tenant_id = ? AND tg.entity_type = ? AND tg.entity_id = ?',
            [$tid, $type, $id]
        );
        foreach ($names as $name) {
            $tagId = self::ensure($name);
            db()->query('INSERT IGNORE INTO crm_taggables (tag_id, entity_type, entity_id) VALUES (?, ?, ?)', [$tagId, $type, $id]);
        }
    }

    public static function attach(string $type, int $id, string $name): void
    {
        $tagId = self::ensure($name);
        db()->query('INSERT IGNORE INTO crm_taggables (tag_id, entity_type, entity_id) VALUES (?, ?, ?)', [$tagId, $type, $id]);
    }

    public static function ensure(string $name): int
    {
        $tid = Tenant::id();
        $name = mb_substr(trim($name), 0, 50);
        $id = db()->value('SELECT id FROM crm_tags WHERE tenant_id = ? AND name = ?', [$tid, $name]);
        if ($id) {
            return (int) $id;
        }
        return db()->insert('crm_tags', [
            'tenant_id' => $tid,
            'name'      => $name,
            'color'     => self::PALETTE[abs(crc32(mb_strtolower($name))) % count(self::PALETTE)],
        ]);
    }

    public static function chips(array $tags): string
    {
        if (!$tags) {
            return '';
        }
        $html = '<span class="tag-list">';
        foreach ($tags as $t) {
            $html .= '<span class="tag" style="--c:' . e($t['color']) . '">' . e($t['name']) . '</span>';
        }
        return $html . '</span>';
    }

    /** Τα ids οντοτήτων με την ετικέτα (για φίλτρα λίστας) */
    public static function filterSql(string $type, string $idColumn, string $tagName): array
    {
        return [
            "{$idColumn} IN (SELECT tg.entity_id FROM crm_taggables tg JOIN crm_tags t ON t.id = tg.tag_id WHERE t.tenant_id = ? AND tg.entity_type = ? AND t.name = ?)",
            [Tenant::id(), $type, $tagName],
        ];
    }
}

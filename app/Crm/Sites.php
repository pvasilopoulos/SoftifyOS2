<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Tenant;

/**
 * Ανάλυση χώρων: σύνολα, κατανομή ανά τύπο / υποκατάστημα / όροφο.
 * Όλα τα queries φιλτράρουν με tenant_id. Μετρούν μόνο μη διαγραμμένους χώρους.
 */
final class Sites
{
    /** Ανάλυση για όλα τα υποκαταστήματα ενός πελάτη */
    public static function forCompany(int $companyId): array
    {
        $tid = (int) Tenant::id();
        $branches = db()->all(
            "SELECT b.*, CONCAT(c.first_name, ' ', c.last_name) AS contact_name
             FROM crm_branches b LEFT JOIN crm_contacts c ON c.id = b.contact_id AND c.deleted_at IS NULL
             WHERE b.tenant_id = ? AND b.company_id = ? AND b.deleted_at IS NULL
             ORDER BY b.is_headquarters DESC, b.active DESC, b.name",
            [$tid, $companyId]
        );
        $spaces = $branches ? db()->all(
            'SELECT s.id, s.branch_id, s.name, s.code, s.type_id, s.floor, s.area_m2, s.capacity, s.active, s.position FROM crm_spaces s
             WHERE s.tenant_id = ? AND s.deleted_at IS NULL AND s.branch_id IN (' . implode(',', array_map(static fn ($b) => (int) $b['id'], $branches)) . ')',
            [$tid]
        ) : [];

        $per = [];
        foreach ($spaces as $s) {
            $per[(int) $s['branch_id']][] = $s;
        }
        $types = self::types();
        foreach ($branches as &$b) {
            $list = $per[(int) $b['id']] ?? [];
            $b['stats'] = self::summarize($list);
            $b['floors'] = self::groupByFloor($list, $types);
        }
        unset($b);

        $totals = self::summarize($spaces);
        $totals['branches'] = count($branches);
        $totals['branches_active'] = count(array_filter($branches, static fn ($b) => (int) $b['active'] === 1));
        return ['branches' => $branches, 'totals' => $totals];
    }

    /** Ανάλυση ενός συνόλου χώρων */
    public static function summarize(array $spaces): array
    {
        $types = self::types();
        $byType = [];
        $byFloor = [];
        $area = 0.0;
        $cap = 0;
        $areaWithCap = 0.0;
        $active = 0;
        foreach ($spaces as $s) {
            $a = (float) ($s['area_m2'] ?? 0);
            $c = (int) ($s['capacity'] ?? 0);
            $area += $a;
            $cap += $c;
            if ($c > 0) {
                $areaWithCap += $a;
            }
            $active += (int) $s['active'] === 1 ? 1 : 0;

            $tk = (int) ($s['type_id'] ?? 0);
            $byType[$tk] ??= [
                'id' => $tk, 'label' => $types[$tk]['label'] ?? 'Χωρίς τύπο', 'color' => $types[$tk]['color'] ?? '#94a3b8',
                'position' => $types[$tk]['position'] ?? 999, 'count' => 0, 'area' => 0.0, 'capacity' => 0,
            ];
            $byType[$tk]['count']++;
            $byType[$tk]['area'] += $a;
            $byType[$tk]['capacity'] += $c;

            $fk = trim((string) ($s['floor'] ?? '')) ?: '—';
            $byFloor[$fk] ??= ['label' => $fk, 'order' => self::floorOrder($fk), 'count' => 0, 'area' => 0.0];
            $byFloor[$fk]['count']++;
            $byFloor[$fk]['area'] += $a;
        }
        // Σταθερή σειρά τύπων (η σειρά της λίστας) — το χρώμα ακολουθεί τον τύπο, όχι την κατάταξη
        uasort($byType, static fn ($x, $y) => [$x['position'], $x['label']] <=> [$y['position'], $y['label']]);
        uasort($byFloor, static fn ($x, $y) => $x['order'] <=> $y['order']);
        foreach ($byType as &$t) {
            $t['share'] = $area > 0 ? $t['area'] / $area : 0;
        }
        unset($t);

        return [
            'spaces'   => count($spaces),
            'active'   => $active,
            'area'     => $area,
            'capacity' => $cap,
            'density'  => $cap > 0 ? $areaWithCap / $cap : null, // m² ανά άτομο (μόνο χώροι με χωρητικότητα)
            'byType'   => array_values($byType),
            'byFloor'  => array_values($byFloor),
        ];
    }

    /** [id => [label, color, position]] των τύπων χώρων του οργανισμού */
    /**
     * Χώροι ομαδοποιημένοι ανά όροφο (υπόγεια → ισόγειο → όροφοι), με τύπο/χρώμα και σύνολα ορόφου.
     * @return list<array{label:string,count:int,area:float,capacity:int,spaces:list<array>}>
     */
    public static function groupByFloor(array $spaces, ?array $types = null): array
    {
        $types ??= self::types();
        $floors = [];
        foreach ($spaces as $sp) {
            $fk = trim((string) ($sp['floor'] ?? '')) ?: '—';
            $tk = (int) ($sp['type_id'] ?? 0);
            $sp['type_label'] = $types[$tk]['label'] ?? 'Χωρίς τύπο';
            $sp['type_color'] = $types[$tk]['color'] ?? '#94a3b8';
            $floors[$fk] ??= ['label' => $fk === '—' ? 'Χωρίς όροφο' : $fk, 'order' => self::floorOrder($fk), 'count' => 0, 'area' => 0.0, 'capacity' => 0, 'spaces' => []];
            $floors[$fk]['count']++;
            $floors[$fk]['area'] += (float) ($sp['area_m2'] ?? 0);
            $floors[$fk]['capacity'] += (int) ($sp['capacity'] ?? 0);
            $floors[$fk]['spaces'][] = $sp;
        }
        uasort($floors, static fn ($x, $y) => $x['order'] <=> $y['order']);
        foreach ($floors as &$f) {
            usort($f['spaces'], static fn ($x, $y) => [(int) $y['active'], (int) ($x['position'] ?? 0), $x['name']] <=> [(int) $x['active'], (int) ($y['position'] ?? 0), $y['name']]);
        }
        unset($f);
        return array_values($floors);
    }

    public static function types(): array
    {
        $out = [];
        foreach (Lists::get('space_type') as $t) {
            $out[(int) $t['id']] = $t;
        }
        return $out;
    }

    /** Ταξινόμηση ορόφων: υπόγεια → ισόγειο → 1ος, 2ος … → άγνωστα */
    public static function floorOrder(string $floor): int
    {
        $f = mb_strtolower($floor);
        if ($f === '—') {
            return 10000;
        }
        if (str_contains($f, 'υπόγ') || str_contains($f, 'υπογ')) {
            return -1 - (int) preg_replace('/\D/', '', $f);
        }
        if (str_contains($f, 'ισόγ') || str_contains($f, 'ισογ')) {
            return 0;
        }
        if (preg_match('/-?\d+/', $f, $m)) {
            return (int) $m[0];
        }
        return 5000;
    }

    public static function area(float $m2): string
    {
        return number_el($m2, $m2 > 0 && $m2 < 10 && floor($m2) != $m2 ? 1 : 0) . ' m²';
    }
}

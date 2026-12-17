<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Ενότητες (modules) ανά οργανισμό: ενεργές ή όχι (tenant setting modules_disabled, JSON).
 * Μια απενεργοποιημένη ενότητα αφαιρεί τα δικαιώματά της (άρα και μενού / σελίδες / κουμπιά)
 * και μπλοκάρει τις διαδρομές της.
 */
final class Modules
{
    /** κλειδί => [τίτλος, περιγραφή, εικονίδιο, δικαιώματα που αφαιρούνται, διαδρομές (regex)] */
    public const ALL = [
        'billing'  => ['Τιμολόγηση', 'Προσφορές, τιμολόγια, πληρωμές και ρυθμίσεις τιμολόγησης.', 'receipt',
            ['crm.quotes.*', 'crm.invoices.*', 'crm.billing.*'], ['#^/crm/(quotes|invoices|billing)(/|$)#']],
        'messages' => ['Μηνύματα', 'Συνομιλίες ομάδας, κανάλια και αρχεία στο chat.', 'message',
            ['org.messages.*'], ['#^/messages(/|$)#']],
        'ai'       => ['SoftiAI', 'Βοηθός AI: συνόψεις, προτάσεις και αναζήτηση στο διαδίκτυο.', 'sparkles',
            ['ai.*'], ['#^/(ai|copilot)(/|$)#']],
        'tickets'  => ['Tickets υποστήριξης', 'Υποστήριξη πελατών: tickets, τμήματα, email, SLA, συμβόλαια, γνωσιακή βάση και πύλη πελατών.', 'inbox',
            ['tickets.*'], ['#^/tickets(/|$)#', '#^/kb(/|$)#', '#^/assets(/|$)#', '#^/contracts(/|$)#']],
        'registry' => ['ΑΑΔΕ / ΓΕΜΗ', 'Αναζήτηση και ενημέρωση στοιχείων πελατών από ΑΑΔΕ και ΓΕΜΗ.', 'refresh',
            [], ['#^/crm/registry(/|$)#', '#^/crm/companies/\d+/registry(/|$)#']],
    ];

    private static array $cache = [];

    /** Απενεργοποιημένες ενότητες του οργανισμού */
    public static function disabled(?int $tenantId = null): array
    {
        $tenantId ??= Tenant::id();
        if (!$tenantId) {
            return [];
        }
        if (isset(self::$cache[$tenantId])) {
            return self::$cache[$tenantId];
        }
        $list = [];
        try {
            $raw = Tenant::setting('modules_disabled', '', $tenantId);
            $list = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
        } catch (Throwable) {
        }
        return self::$cache[$tenantId] = array_values(array_intersect((array) $list, array_keys(self::ALL)));
    }

    public static function enabled(string $module, ?int $tenantId = null): bool
    {
        return !in_array($module, self::disabled($tenantId), true);
    }

    public static function save(int $tenantId, array $disabled): void
    {
        $disabled = array_values(array_intersect($disabled, array_keys(self::ALL)));
        Tenant::setSetting('modules_disabled', $disabled ? (string) json_encode($disabled) : '', $tenantId);
        unset(self::$cache[$tenantId]);
        Gate::flush();
    }

    /** Δικαιώματα που αφαιρούνται στον οργανισμό */
    public static function deniedPermissions(?int $tenantId): array
    {
        $out = [];
        foreach ($tenantId ? self::disabled($tenantId) : [] as $m) {
            array_push($out, ...self::ALL[$m][3]);
        }
        return $out;
    }

    /** Η διαδρομή ανήκει σε απενεργοποιημένη ενότητα; → κλειδί ενότητας ή null */
    public static function blockedPath(string $path, ?int $tenantId = null): ?string
    {
        foreach (self::disabled($tenantId) as $m) {
            foreach (self::ALL[$m][4] as $re) {
                if (preg_match($re, $path)) {
                    return $m;
                }
            }
        }
        return null;
    }
}

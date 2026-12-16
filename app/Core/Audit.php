<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class Audit
{
    /**
     * Καταγραφή ενέργειας. Δεν πετάει ποτέ exception ώστε να μη σπάει τη ροή.
     * $actorId: για περιπτώσεις χωρίς συνδεδεμένο χρήστη (π.χ. αποτυχημένη σύνδεση)
     */
    public static function log(
        string $action,
        string $description = '',
        ?string $entityType = null,
        int|string|null $entityId = null,
        array $meta = [],
        ?int $actorId = null,
        ?int $tenantId = null
    ): void {
        try {
            $actorId ??= Auth::id();
            db()->insert('audit_logs', [
                'user_id'         => $actorId,
                'tenant_id'       => $tenantId ?? ($actorId ? Tenant::id() : null),
                'impersonator_id' => Session::get('impersonator_id'),
                'action'          => $action,
                'entity_type'     => $entityType,
                'entity_id'       => $entityId !== null ? (string) $entityId : null,
                'description'     => mb_substr($description, 0, 500),
                'meta'            => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'ip'              => request_ip(),
                'user_agent'      => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255),
                'created_at'      => now(),
            ]);
        } catch (Throwable) {
            // σιωπηλά
        }
    }

    /** Διαφορές πριν/μετά για τα δοσμένα πεδία */
    public static function diff(array $before, array $after, array $keys): array
    {
        $changes = [];
        foreach ($keys as $k) {
            $old = $before[$k] ?? null;
            $new = $after[$k] ?? null;
            if ((string) $old !== (string) $new) {
                $changes[$k] = ['from' => $old, 'to' => $new];
            }
        }
        return $changes;
    }
}

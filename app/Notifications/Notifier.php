<?php
declare(strict_types=1);

namespace App\Notifications;

use App\Core\Auth;
use App\Core\Tenant;
use Throwable;

/**
 * Ειδοποιήσεις σε όλη την εφαρμογή.
 *
 *   Notifier::send([12, 15], 'assignments', 'assigned.deal', ['title' => '…', 'url' => '/crm/deals/3']);
 *
 * Κάθε ειδοποίηση ανήκει σε κατηγορία. Για κάθε κατηγορία ο χρήστης επιλέγει αν θα τη βλέπει στην εφαρμογή
 * και αν θα εμφανίζεται και ως ειδοποίηση browser· ο οργανισμός ορίζει προεπιλογές και ποιες είναι υποχρεωτικές.
 * Ο χρήστης που προκαλεί ένα γεγονός δεν ειδοποιείται για τη δική του ενέργεια.
 */
final class Notifier
{
    /** κατηγορία => [ετικέτα, περιγραφή, εικονίδιο, εφαρμογή, browser, υποχρεωτική πάντα] */
    public const CATEGORIES = [
        'assignments'   => ['Αναθέσεις', 'Όταν σας αναθέτουν εργασία, πελάτη, επαφή ή ευκαιρία.', 'user-check', 1, 1, false],
        'tasks'         => ['Εργασίες & υπενθυμίσεις', 'Εργασίες που λήγουν σε λίγο ή έληξαν, και ολοκλήρωση εργασιών που αναθέσατε.', 'clock', 1, 1, false],
        'deals'         => ['Ευκαιρίες', 'Αλλαγή σταδίου, κέρδος ή απώλεια στις ευκαιρίες σας.', 'target', 1, 0, false],
        'billing'       => ['Προσφορές & τιμολόγια', 'Αποδοχή ή απόρριψη προσφοράς, εξόφληση ή μερική πληρωμή τιμολογίου σας.', 'receipt', 1, 0, false],
        'messages'      => ['Μηνύματα', 'Όταν σας αναφέρουν (@) σε συνομιλία.', 'message', 1, 0, false],
        'automations'   => ['Αυτοματισμοί', 'Ειδοποιήσεις από κανόνες αυτοματισμών του οργανισμού.', 'zap', 1, 1, false],
        'announcements' => ['Ανακοινώσεις', 'Ανακοινώσεις της διοίκησης του οργανισμού.', 'megaphone', 1, 1, true],
        'tickets'       => ['Tickets υποστήριξης', 'Νέα tickets στα τμήματά σας, αναθέσεις, απαντήσεις πελατών, αναφορές (@), εγκρίσεις και SLA.', 'inbox', 1, 1, false],
        'security'      => ['Ασφάλεια λογαριασμού', 'Σύνδεση από νέα συσκευή, αλλαγή κωδικού, έλεγχος δύο βημάτων, νέο API token.', 'shield', 1, 1, true],
    ];

    /** Κατηγορίες που αφορούν τον λογαριασμό και όχι τον οργανισμό (tenant_id NULL) */
    private const ACCOUNT = ['security'];

    /** οντότητα => [url, ετικέτα] */
    public const ENTITY_URLS = [
        'company'  => ['/crm/companies/%d', 'Πελάτης'],
        'contact'  => ['/crm/contacts/%d', 'Επαφή'],
        'deal'     => ['/crm/deals/%d', 'Ευκαιρία'],
        'branch'   => ['/crm/branches/%d', 'Υποκατάστημα'],
        'activity' => ['/crm/activities/%d/edit', 'Δραστηριότητα'],
        'quote'    => ['/crm/quotes/%d', 'Προσφορά'],
        'invoice'  => ['/crm/invoices/%d', 'Τιμολόγιο'],
        'ticket'   => ['/tickets/%d', 'Ticket'],
    ];

    /** Ενέργεια που κάνει ένας αυτοματισμός/σύστημα: εκεί δεν εξαιρείται ο χρήστης που προκάλεσε το συμβάν */
    private static bool $system = false;
    private static array $prefCache = [];

    // ================================================================== αποστολή

    /**
     * Δημιουργεί ειδοποίηση για κάθε παραλήπτη, με βάση τις προτιμήσεις του.
     * $n: title, body, url, icon, entity_type, entity_id, priority (0/1), group_key, once (bool),
     *     announcement_id, self (bool: ειδοποίηση και στον χρήστη που προκάλεσε την ενέργεια)
     * @return int πόσες ειδοποιήσεις γράφτηκαν
     */
    public static function send(int|array $users, string $category, string $type, array $n, ?int $tenantId = null, ?int $actorId = null): int
    {
        if (!isset(self::CATEGORIES[$category])) {
            return 0;
        }
        $tid = in_array($category, self::ACCOUNT, true) ? null : ($tenantId ?? (Tenant::id() ?: null));
        $actor = $actorId ?? Auth::id();
        $users = array_values(array_unique(array_filter(array_map('intval', (array) $users))));
        if (!$users) {
            return 0;
        }
        // Μόνο ενεργοί χρήστες· για ειδοποιήσεις οργανισμού, μόνο μέλη του
        $in = implode(',', array_fill(0, count($users), '?'));
        $valid = $tid
            ? db()->all("SELECT u.id FROM users u JOIN tenant_users tu ON tu.user_id = u.id AND tu.tenant_id = ? WHERE u.id IN ($in) AND u.status = 'active' AND u.deleted_at IS NULL", [$tid, ...$users])
            : db()->all("SELECT u.id FROM users u WHERE u.id IN ($in) AND u.status = 'active' AND u.deleted_at IS NULL", $users);
        $valid = array_map('intval', array_column($valid, 'id'));

        $title = mb_substr(trim((string) ($n['title'] ?? '')), 0, 200);
        if ($title === '') {
            return 0;
        }
        $row = [
            'tenant_id'   => $tid,
            'category'    => $category,
            'type'        => mb_substr($type, 0, 60),
            'title'       => $title,
            'body'        => isset($n['body']) && trim((string) $n['body']) !== '' ? mb_substr(trim((string) $n['body']), 0, 600) : null,
            'url'         => self::safeUrl($n['url'] ?? null),
            'icon'        => isset($n['icon']) ? mb_substr((string) $n['icon'], 0, 30) : null,
            'entity_type' => isset($n['entity_type']) ? mb_substr((string) $n['entity_type'], 0, 30) : null,
            'entity_id'   => isset($n['entity_id']) ? (int) $n['entity_id'] : null,
            'actor_id'    => $actor ?: null,
            'priority'    => !empty($n['priority']) ? 1 : 0,
            'group_key'   => isset($n['group_key']) ? mb_substr((string) $n['group_key'], 0, 120) : null,
            'announcement_id' => isset($n['announcement_id']) ? (int) $n['announcement_id'] : null,
        ];
        $sent = 0;
        foreach ($valid as $uid) {
            if ($uid === (int) $actor && empty($n['self']) && !self::$system) {
                continue;
            }
            $p = self::prefs($uid, (int) $tid)[$category];
            if (!$p['in_app']) {
                continue;
            }
            $browser = $p['browser'] && !self::quiet($uid) ? 1 : 0;
            try {
                if ($row['group_key'] !== null) {
                    $existing = db()->first(
                        'SELECT id, read_at, archived_at FROM notifications WHERE user_id = ? AND group_key = ? ORDER BY id DESC LIMIT 1',
                        [$uid, $row['group_key']]
                    );
                    if ($existing && !empty($n['once'])) {
                        continue;
                    }
                    // Ίδια ομάδα και ακόμη αδιάβαστη: η παλιά αντικαθίσταται από τη νέα (μία γραμμή, με νέο id για το poll)
                    if ($existing && $existing['read_at'] === null && $existing['archived_at'] === null) {
                        db()->query('DELETE FROM notifications WHERE id = ?', [$existing['id']]);
                    }
                }
                db()->insert('notifications', $row + ['user_id' => $uid, 'browser' => $browser, 'created_at' => now()]);
                $sent++;
            } catch (Throwable $e) {
                self::log($e);
            }
        }
        return $sent;
    }

    /** Εκτελεί $fn ως ενέργεια συστήματος: ειδοποιείται και ο χρήστης που προκάλεσε το συμβάν */
    public static function asSystem(callable $fn): mixed
    {
        $prev = self::$system;
        self::$system = true;
        try {
            return $fn();
        } finally {
            self::$system = $prev;
        }
    }

    // ================================================================== προτιμήσεις

    /**
     * Τελικές προτιμήσεις ενός χρήστη: κατηγορία => [in_app, browser, locked, source]
     * Σειρά: προεπιλογή κατηγορίας → προεπιλογή οργανισμού → επιλογή χρήστη (εκτός αν είναι υποχρεωτική).
     */
    public static function prefs(int $userId, int $tenantId = 0): array
    {
        $key = $userId . ':' . $tenantId;
        if (isset(self::$prefCache[$key])) {
            return self::$prefCache[$key];
        }
        $org = $tenantId ? self::orgDefaults($tenantId) : [];
        $mine = [];
        foreach (db()->all('SELECT category, in_app, browser FROM notification_prefs WHERE user_id = ? AND tenant_id = 0', [$userId]) as $r) {
            $mine[$r['category']] = $r;
        }
        $out = [];
        foreach (self::CATEGORIES as $cat => [$_l, $_d, $_i, $inApp, $browser, $alwaysLocked]) {
            $o = $org[$cat] ?? null;
            $locked = $alwaysLocked || !empty($o['locked']);
            $p = ['in_app' => (bool) ($o['in_app'] ?? $inApp), 'browser' => (bool) ($o['browser'] ?? $browser), 'locked' => $locked, 'source' => $o ? 'org' : 'default'];
            if (isset($mine[$cat])) {
                $p['browser'] = (bool) $mine[$cat]['browser'];
                $p['in_app'] = $locked ? true : (bool) $mine[$cat]['in_app'];
                $p['source'] = 'user';
            }
            if ($locked) {
                $p['in_app'] = true;
            }
            $out[$cat] = $p;
        }
        return self::$prefCache[$key] = $out;
    }

    /** Προεπιλογές οργανισμού: κατηγορία => [in_app, browser, locked] */
    public static function orgDefaults(int $tenantId): array
    {
        $d = json_decode((string) Tenant::setting('notification_defaults', '', $tenantId), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $cat => $v) {
            if (isset(self::CATEGORIES[$cat]) && is_array($v)) {
                $out[$cat] = ['in_app' => !empty($v['in_app']), 'browser' => !empty($v['browser']), 'locked' => !empty($v['locked'])];
            }
        }
        return $out;
    }

    public static function saveUserPrefs(int $userId, array $in): void
    {
        foreach (self::CATEGORIES as $cat => $_) {
            $v = is_array($in[$cat] ?? null) ? $in[$cat] : [];
            db()->query(
                'INSERT INTO notification_prefs (user_id, tenant_id, category, in_app, browser, updated_at) VALUES (?, 0, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE in_app = VALUES(in_app), browser = VALUES(browser), updated_at = VALUES(updated_at)',
                [$userId, $cat, empty($v['in_app']) ? 0 : 1, empty($v['browser']) ? 0 : 1, now()]
            );
        }
        self::$prefCache = [];
    }

    /** Ήχοι ειδοποίησης (παράγονται στον browser)· 0 = χωρίς ήχο */
    public const SOUNDS = [
        1 => ['Καμπανάκι', 'Δύο σύντομες νότες'],
        2 => ['Ding', 'Καθαρό καμπανάκι'],
        3 => ['Pop', 'Σύντομο και διακριτικό'],
        4 => ['Απαλό', 'Χαμηλό, ήρεμο'],
        5 => ['Ψηφιακό', 'Τρία γρήγορα μπιπ'],
        6 => ['Κρύσταλλο', 'Ανιούσα μελωδία'],
        7 => ['Μαρίμπα', 'Ξύλινες νότες'],
    ];

    /** Ώρες ησυχίας και ήχος */
    public static function userSettings(int $userId): array
    {
        $r = db()->first('SELECT quiet_from, quiet_to, sound FROM notification_user_settings WHERE user_id = ?', [$userId]);
        return [
            'quiet_from' => $r && $r['quiet_from'] ? substr((string) $r['quiet_from'], 0, 5) : '',
            'quiet_to'   => $r && $r['quiet_to'] ? substr((string) $r['quiet_to'], 0, 5) : '',
            'sound'      => $r ? (isset(self::SOUNDS[(int) $r['sound']]) ? (int) $r['sound'] : 0) : 1,
        ];
    }

    public static function saveUserSettings(int $userId, string $from, string $to, int $sound): void
    {
        $t = static fn (string $v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v . ':00' : null;
        $f = $t($from);
        $tt = $t($to);
        if (!$f || !$tt || $f === $tt) {
            $f = $tt = null;
        }
        db()->query(
            'INSERT INTO notification_user_settings (user_id, quiet_from, quiet_to, sound, updated_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quiet_from = VALUES(quiet_from), quiet_to = VALUES(quiet_to), sound = VALUES(sound), updated_at = VALUES(updated_at)',
            [$userId, $f, $tt, isset(self::SOUNDS[$sound]) ? $sound : 0, now()]
        );
    }

    /** Είναι τώρα ώρες ησυχίας του χρήστη; (τότε δεν εμφανίζεται ειδοποίηση browser, μόνο στο κουδούνι) */
    public static function quiet(int $userId): bool
    {
        $s = self::userSettings($userId);
        if ($s['quiet_from'] === '' || $s['quiet_to'] === '') {
            return false;
        }
        $now = date('H:i');
        return $s['quiet_from'] < $s['quiet_to']
            ? ($now >= $s['quiet_from'] && $now < $s['quiet_to'])
            : ($now >= $s['quiet_from'] || $now < $s['quiet_to']);
    }

    // ================================================================== ανάγνωση

    /** Συνθήκη: ειδοποιήσεις του χρήστη στον τρέχοντα οργανισμό + του λογαριασμού του */
    private static function scope(int $userId): array
    {
        $tid = (int) Tenant::id();
        return $tid
            ? ['n.user_id = ? AND (n.tenant_id IS NULL OR n.tenant_id = ?)', [$userId, $tid]]
            : ['n.user_id = ? AND n.tenant_id IS NULL', [$userId]];
    }

    public static function unreadCount(int $userId): int
    {
        [$w, $p] = self::scope($userId);
        return (int) db()->value("SELECT COUNT(*) FROM notifications n WHERE $w AND n.read_at IS NULL AND n.archived_at IS NULL", $p);
    }

    /**
     * Λίστα. $f: view (inbox|unread|archived), category, q, before (id), limit
     * @return array{items:array, more:bool}
     */
    public static function list(int $userId, array $f = []): array
    {
        [$w, $p] = self::scope($userId);
        $view = $f['view'] ?? 'inbox';
        $w .= $view === 'archived' ? ' AND n.archived_at IS NOT NULL' : ' AND n.archived_at IS NULL';
        if ($view === 'unread') {
            $w .= ' AND n.read_at IS NULL';
        }
        if (!empty($f['category']) && isset(self::CATEGORIES[$f['category']])) {
            $w .= ' AND n.category = ?';
            $p[] = $f['category'];
        }
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $w .= ' AND (n.title LIKE ? OR n.body LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($p, $like, $like);
        }
        if (!empty($f['before'])) {
            $w .= ' AND n.id < ?';
            $p[] = (int) $f['before'];
        }
        $limit = max(1, min(100, (int) ($f['limit'] ?? 30)));
        $rows = db()->all(
            "SELECT n.*, u.name AS actor_name, u.email AS actor_email
             FROM notifications n LEFT JOIN users u ON u.id = n.actor_id
             WHERE $w ORDER BY n.id DESC LIMIT " . ($limit + 1),
            $p
        );
        $more = count($rows) > $limit;
        return ['items' => array_map([self::class, 'present'], array_slice($rows, 0, $limit)), 'more' => $more];
    }

    /** Νέες από το $after (για κουδούνι και ειδοποιήσεις browser) */
    public static function poll(int $userId, int $after): array
    {
        [$w, $p] = self::scope($userId);
        $fresh = $after >= 0 ? db()->all(
            "SELECT n.*, u.name AS actor_name, u.email AS actor_email FROM notifications n LEFT JOIN users u ON u.id = n.actor_id
             WHERE $w AND n.id > ? AND n.archived_at IS NULL AND n.read_at IS NULL ORDER BY n.id DESC LIMIT 10",
            [...$p, $after]
        ) : [];
        return [
            'unread' => self::unreadCount($userId),
            'max_id' => (int) db()->value("SELECT COALESCE(MAX(n.id), 0) FROM notifications n WHERE $w", $p),
            'fresh'  => array_map([self::class, 'present'], $fresh),
        ];
    }

    public static function present(array $n): array
    {
        $cat = self::CATEGORIES[$n['category']] ?? ['Ειδοποίηση', '', 'bell'];
        return [
            'id'       => (int) $n['id'],
            'category' => (string) $n['category'],
            'category_label' => $cat[0],
            'type'     => (string) $n['type'],
            'title'    => (string) $n['title'],
            'body'     => (string) ($n['body'] ?? ''),
            'url'      => $n['url'] ? url((string) $n['url']) : null,
            'icon'     => (string) ($n['icon'] ?: $cat[2]),
            'priority' => (int) $n['priority'],
            'browser'  => (bool) $n['browser'],
            'read'     => $n['read_at'] !== null,
            'archived' => $n['archived_at'] !== null,
            'actor'    => $n['actor_id'] && isset($n['actor_name']) ? ['id' => (int) $n['actor_id'], 'name' => (string) $n['actor_name'], 'initials' => initials((string) $n['actor_name']), 'color' => avatar_color((string) ($n['actor_email'] ?? $n['actor_name']))] : null,
            'created'  => date(DATE_ATOM, strtotime((string) $n['created_at'])),
        ];
    }

    /** read | unread | archive | restore | delete για συγκεκριμένα ids ή για όλες (ids = 'all', με προαιρετική κατηγορία) */
    public static function mark(int $userId, string $op, array|string $ids, ?string $category = null): int
    {
        [$w, $p] = self::scope($userId);
        if ($ids !== 'all') {
            $ids = array_values(array_filter(array_map('intval', (array) $ids)));
            if (!$ids) {
                return 0;
            }
            $w .= ' AND n.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($p, ...$ids);
        } elseif ($category && isset(self::CATEGORIES[$category])) {
            $w .= ' AND n.category = ?';
            $p[] = $category;
        }
        $now = now();
        $sql = match ($op) {
            'read'    => "UPDATE notifications n SET n.read_at = '$now' WHERE $w AND n.read_at IS NULL",
            'unread'  => "UPDATE notifications n SET n.read_at = NULL WHERE $w",
            'archive' => "UPDATE notifications n SET n.archived_at = '$now', n.read_at = COALESCE(n.read_at, '$now') WHERE $w AND n.archived_at IS NULL",
            'restore' => "UPDATE notifications n SET n.archived_at = NULL WHERE $w",
            'delete'  => "DELETE n FROM notifications n WHERE $w AND n.archived_at IS NOT NULL",
            default   => null,
        };
        if ($sql === null) {
            return 0;
        }
        return db()->query($sql, $p)->rowCount();
    }

    // ================================================================== πηγές

    /** Γεγονότα του CRM → ειδοποιήσεις (καλείται από Events) */
    public static function onEvent(string $event, string $entityType, int $entityId, array $data, array $changes): void
    {
        try {
            Sources::event($event, $entityType, $entityId, $data, $changes);
        } catch (Throwable $e) {
            self::log($e);
        }
    }

    /** Σχετικό url εγγραφής (χωρίς base) */
    public static function entityUrl(string $type, int $id): ?string
    {
        return isset(self::ENTITY_URLS[$type]) && $id ? sprintf(self::ENTITY_URLS[$type][0], $id) : null;
    }

    // ================================================================== υπενθυμίσεις

    /**
     * Υπενθυμίσεις δραστηριοτήτων: «σε λίγο» (15') και «έληξε» (τις τελευταίες 24 ώρες).
     * Κάθε υπενθύμιση στέλνεται μία φορά (group_key + once). $tenantId null = όλοι οι οργανισμοί (cron).
     */
    public static function sweep(?int $tenantId = null): int
    {
        $sql = "SELECT a.id, a.tenant_id, a.type, a.subject, a.due_at, COALESCE(a.assigned_to, a.created_by) AS uid
                FROM crm_activities a JOIN tenants t ON t.id = a.tenant_id AND t.deleted_at IS NULL
                WHERE a.done_at IS NULL AND a.type IN ('task', 'call', 'meeting', 'deadline')
                  AND a.due_at BETWEEN NOW() - INTERVAL 1 DAY AND NOW() + INTERVAL 15 MINUTE";
        $p = [];
        if ($tenantId) {
            $sql .= ' AND a.tenant_id = ?';
            $p[] = $tenantId;
        }
        $types = function_exists('activity_types') ? activity_types() : [];
        $sent = 0;
        foreach (db()->all($sql . ' ORDER BY a.due_at LIMIT 500', $p) as $a) {
            if (!$a['uid']) {
                continue;
            }
            $due = strtotime((string) $a['due_at']);
            $soon = $due > time();
            $kind = $types[$a['type']][0] ?? 'Εργασία';
            $sent += self::asSystem(static fn () => self::send((int) $a['uid'], 'tasks', $soon ? 'task.due_soon' : 'task.overdue', [
                'title'       => ($soon ? 'Σε λίγο: ' : 'Έληξε: ') . $a['subject'],
                'body'        => $kind . ' · ' . ($soon ? 'στις ' . date('H:i', $due) : 'προθεσμία ' . date('d/m H:i', $due)),
                'url'         => self::entityUrl('activity', (int) $a['id']),
                'icon'        => $soon ? 'clock' : 'alert',
                'entity_type' => 'activity',
                'entity_id'   => (int) $a['id'],
                'priority'    => $soon ? 0 : 1,
                'group_key'   => ($soon ? 'due:' : 'overdue:') . $a['id'] . ':' . date('YmdHi', $due),
                'once'        => true,
            ], (int) $a['tenant_id'], 0));
        }
        return $sent;
    }

    /**
     * Υπενθυμίσεις χωρίς cron: τρέχει το πολύ μία φορά το λεπτό ανά οργανισμό, όταν κάποιος έχει ανοιχτή την εφαρμογή.
     * Με cron (scripts/cron.php) τρέχει έτσι κι αλλιώς για όλους.
     */
    public static function maybeSweep(): void
    {
        $tid = (int) Tenant::id();
        if (!$tid) {
            return;
        }
        try {
            $last = (int) db()->value("SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'notifications_swept_at'", [$tid]);
            if ($last > time() - 60) {
                return;
            }
            db()->query(
                "INSERT INTO tenant_settings (tenant_id, `key`, value) VALUES (?, 'notifications_swept_at', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)",
                [$tid, (string) time()]
            );
            self::sweep($tid);
        } catch (Throwable $e) {
            self::log($e);
        }
    }

    /** Καθαρισμός: αρχειοθετημένες > 90 ημέρες και διαβασμένες > 180 ημέρες */
    public static function prune(): int
    {
        $n = db()->query('DELETE FROM notifications WHERE archived_at IS NOT NULL AND archived_at < NOW() - INTERVAL 90 DAY')->rowCount();
        return $n + db()->query('DELETE FROM notifications WHERE read_at IS NOT NULL AND read_at < NOW() - INTERVAL 180 DAY')->rowCount();
    }

    // ================================================================== βοηθητικά

    /** Μόνο εσωτερικά url της εφαρμογής (σχετικά), ποτέ εξωτερικά ή javascript: */
    public static function safeUrl(mixed $u): ?string
    {
        $u = trim((string) $u);
        if ($u === '') {
            return null;
        }
        $base = rtrim(url('/'), '/');
        if ($base !== '' && str_starts_with($u, $base . '/')) {
            $u = substr($u, strlen($base));
        }
        if (!preg_match('#^/(?!/)[^\s\\\\]*$#', $u)) {
            return null;
        }
        return mb_substr($u, 0, 500);
    }

    public static function flushCache(): void
    {
        self::$prefCache = [];
    }

    public static function log(Throwable $e): void
    {
        @file_put_contents(
            BASE_PATH . '/storage/logs/app.log',
            sprintf("[%s] notifications: %s in %s:%d\n", date('c'), $e->getMessage(), $e->getFile(), $e->getLine()),
            FILE_APPEND
        );
    }
}

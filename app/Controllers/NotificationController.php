<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Tenant;
use App\Notifications\Announcements;
use App\Notifications\Notifier;
use RuntimeException;

/** Κέντρο ειδοποιήσεων: κουδούνι, σελίδα, προτιμήσεις χρήστη, ρυθμίσεις οργανισμού και ανακοινώσεις */
final class NotificationController extends Controller
{
    private function uid(): int
    {
        return (int) Auth::id();
    }

    // ------------------------------------------------------------------ χρήστης

    /** GET /notifications */
    public function index(): void
    {
        view('notifications/index', [
            'title'  => 'Ειδοποιήσεις',
            'counts' => $this->counts(),
            'canManage' => Tenant::id() && can('org.notifications.manage'),
        ]);
    }

    /** GET /notifications/data?view=&category=&q=&before= */
    public function data(): void
    {
        $res = Notifier::list($this->uid(), [
            'view'     => in_array(input('view'), ['inbox', 'unread', 'archived'], true) ? input('view') : 'inbox',
            'category' => (string) input('category', ''),
            'q'        => mb_substr((string) input('q', ''), 0, 100),
            'before'   => (int) input('before', 0),
            'limit'    => (int) input('limit', 30),
        ]);
        json($res + ['unread' => Notifier::unreadCount($this->uid()), 'counts' => $this->counts()]);
    }

    /** GET /notifications/poll?after= */
    public function poll(): void
    {
        Notifier::maybeSweep();
        json(Notifier::poll($this->uid(), (int) input('after', -1)) + ['sound' => Notifier::userSettings($this->uid())['sound'], 'quiet' => Notifier::quiet($this->uid())]);
    }

    /** POST /notifications/mark  {op, ids[] | all, category} */
    public function mark(): void
    {
        $op = (string) input('op', '');
        if (!in_array($op, ['read', 'unread', 'archive', 'restore', 'delete'], true)) {
            json(['error' => 'Μη έγκυρη ενέργεια.'], 422);
        }
        $ids = input('all') ? 'all' : (array) ($_POST['ids'] ?? []);
        $n = Notifier::mark($this->uid(), $op, $ids, (string) input('category', '') ?: null);
        json(['ok' => true, 'changed' => $n, 'unread' => Notifier::unreadCount($this->uid())]);
    }

    /** GET /notifications/settings */
    public function settings(): void
    {
        view('notifications/settings', [
            'title'    => 'Ρυθμίσεις ειδοποιήσεων',
            'prefs'    => Notifier::prefs($this->uid(), (int) Tenant::id()),
            'settings' => Notifier::userSettings($this->uid()),
        ]);
    }

    /** POST /notifications/settings */
    public function saveSettings(): void
    {
        Notifier::saveUserPrefs($this->uid(), (array) ($_POST['p'] ?? []));
        Notifier::saveUserSettings($this->uid(), (string) input('quiet_from', ''), (string) input('quiet_to', ''), (int) input('sound', 0));
        if (\App\Mail\Mailer::enabled()) {
            \App\Mail\Digest::set($this->uid(), !empty($_POST['email_digest']));
        }
        Session::toast('success', 'Οι ρυθμίσεις ειδοποιήσεων αποθηκεύτηκαν.');
        redirect('/notifications/settings');
    }

    // ------------------------------------------------------------------ οργανισμός

    /** GET /settings/notifications */
    public function org(): void
    {
        $tid = (int) Tenant::id();
        $roles = array_column(db()->all(
            'SELECT DISTINCT r.id, r.label FROM tenant_users tu JOIN roles r ON r.id = tu.role_id WHERE tu.tenant_id = ? ORDER BY r.level DESC',
            [$tid]
        ), 'label', 'id');
        $teams = array_column(db()->all('SELECT id, name FROM crm_teams WHERE tenant_id = ? ORDER BY name', [$tid]), 'name', 'id');
        $users = array_column(tenant_members(), 'name', 'id');
        view('notifications/org', [
            'title'     => 'Ειδοποιήσεις οργανισμού',
            'defaults'  => Notifier::orgDefaults($tid),
            'roles'     => $roles,
            'teams'     => $teams,
            'users'     => $users,
            'recent'    => Announcements::recent(),
            'stats'     => db()->first(
                'SELECT COUNT(*) total, SUM(read_at IS NULL AND archived_at IS NULL) unread, COUNT(DISTINCT user_id) people
                 FROM notifications WHERE tenant_id = ? AND created_at >= NOW() - INTERVAL 30 DAY',
                [$tid]
            ),
            'cron'      => (int) db()->value("SELECT value FROM settings WHERE `key` = 'notifications_cron_at'"),
        ]);
    }

    /** POST /settings/notifications */
    public function saveOrg(): void
    {
        $tid = (int) Tenant::id();
        $in = (array) ($_POST['d'] ?? []);
        $out = [];
        foreach (Notifier::CATEGORIES as $cat => [$_l, $_d, $_i, $inApp, $browser, $alwaysLocked]) {
            $v = is_array($in[$cat] ?? null) ? $in[$cat] : [];
            $out[$cat] = [
                'in_app'  => $alwaysLocked || !empty($v['in_app']),
                'browser' => !empty($v['browser']),
                'locked'  => $alwaysLocked || !empty($v['locked']),
            ];
        }
        Tenant::setSetting('notification_defaults', (string) json_encode($out));
        Notifier::flushCache();
        Audit::log('notifications.defaults', 'Αλλαγή προεπιλογών ειδοποιήσεων οργανισμού', null, null, ['defaults' => $out]);
        Session::toast('success', 'Οι προεπιλογές του οργανισμού αποθηκεύτηκαν.');
        redirect('/settings/notifications#defaults');
    }

    /** POST /settings/notifications/announce */
    public function announce(): void
    {
        try {
            $aud = input('audience') === 'all' ? ['all' => true] : [
                'roles' => (array) ($_POST['roles'] ?? []),
                'teams' => (array) ($_POST['teams'] ?? []),
                'users' => (array) ($_POST['users'] ?? []),
            ];
            $r = Announcements::send((string) input('title', ''), (string) input('body', ''), (string) input('url', ''), !empty($_POST['high']), $aud);
            Session::toast('success', 'Η ανακοίνωση στάλθηκε σε ' . $r['recipients'] . ($r['recipients'] === 1 ? ' μέλος.' : ' μέλη.'));
        } catch (RuntimeException $e) {
            Session::flash('_old', $_POST);
            Session::toast('error', $e->getMessage());
        }
        redirect('/settings/notifications#announce');
    }

    /** POST /settings/notifications/announce/{id}/revoke */
    public function revoke(string $id): void
    {
        try {
            $n = Announcements::revoke((int) $id);
            Session::toast('success', 'Η ανακοίνωση ανακλήθηκε (αφαιρέθηκε από ' . $n . ($n === 1 ? ' μέλος).' : ' μέλη).'));
        } catch (RuntimeException $e) {
            Session::toast('error', $e->getMessage());
        }
        redirect('/settings/notifications#announce');
    }

    // ------------------------------------------------------------------

    /** Αδιάβαστες ανά κατηγορία */
    private function counts(): array
    {
        $tid = (int) Tenant::id();
        $rows = db()->all(
            'SELECT category, COUNT(*) n FROM notifications
             WHERE user_id = ? AND read_at IS NULL AND archived_at IS NULL AND (tenant_id IS NULL' . ($tid ? ' OR tenant_id = ?' : '') . ')
             GROUP BY category',
            $tid ? [$this->uid(), $tid] : [$this->uid()]
        );
        return array_map('intval', array_column($rows, 'n', 'category'));
    }
}

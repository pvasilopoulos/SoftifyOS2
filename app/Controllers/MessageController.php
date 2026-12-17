<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Files\Files;
use App\Integrations\Claude;
use App\Messages\Messenger;
use RuntimeException;

/** Μηνύματα μεταξύ χρηστών και ομάδων: σελίδα /messages και JSON API για το UI */
final class MessageController extends Controller
{
    /** Εκτελεί μια ενέργεια και επιστρέφει JSON· τα σφάλματα χρήστη ως 422 */
    private function run(callable $fn): never
    {
        try {
            $out = $fn();
        } catch (RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        json(['ok' => true] + (is_array($out) ? $out : []));
    }

    private static function ids(mixed $v): array
    {
        if (is_string($v)) {
            $v = $v === '' ? [] : explode(',', $v);
        }
        return array_values(array_filter(array_map('intval', (array) $v), static fn ($i) => $i > 0));
    }

    public function index(): void
    {
        try {
            Messenger::tid();
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }
        view('messages/index', [
            'title'  => 'Μηνύματα',
            'boot'   => [
                'me'       => Messenger::person(db()->first('SELECT id, name, email, job_title FROM users WHERE id = ?', [Messenger::uid()]) + ['status' => null, 'last_seen' => now()]),
                'status'   => Messenger::myStatus(),
                'statuses' => Messenger::STATUSES,
                'admin'    => Messenger::isAdmin(),
                'emojis'   => Messenger::EMOJIS,
                'maxFiles' => Messenger::MAX_FILES,
                'maxBody'  => Messenger::MAX_BODY,
                'maxBytes' => Files::maxBytes(),
                'channel'  => (int) input('c', 0),
                'target'   => ((int) input('m', 0)) ? Messenger::locate((int) input('m', 0)) : null,
                'ai'       => Claude::available(),
                'task'     => can('crm.activities.create'),
            ],
        ]);
    }

    public function poll(): void
    {
        $this->run(static fn () => Messenger::poll(
            ((int) input('c', 0)) ?: null,
            (int) input('after', 0),
            preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(\.\d{1,3})?$/', (string) input('since', '')) ? (string) input('since') : null,
            input('read', '') === '1',
            ((int) input('t', 0)) ?: null,
            (int) input('tafter', 0)
        ));
    }

    public function unread(): void
    {
        $this->run(static fn () => Messenger::unread((int) input('after', 0)));
    }

    public function people(): void
    {
        $this->run(static fn () => ['people' => Messenger::people(), 'browse' => Messenger::browse(), 'outside' => Messenger::outsiders()]);
    }

    public function history(string $id): void
    {
        $this->run(static fn () => Messenger::messages((int) $id, ((int) input('before', 0)) ?: null, ((int) input('around', 0)) ?: null));
    }

    public function info(string $id): void
    {
        $this->run(static function () use ($id) {
            $ch = Messenger::member((int) $id);
            return [
                'channel' => [
                    'id' => (int) $ch['id'], 'type' => $ch['type'], 'name' => (string) $ch['name'], 'topic' => (string) $ch['topic'],
                    'private' => (bool) $ch['is_private'], 'archived' => (bool) $ch['archived_at'], 'muted' => (bool) $ch['muted'],
                    'manage' => Messenger::canManage($ch), 'created_at' => date('c', strtotime((string) $ch['created_at'])),
                ],
                'members' => Messenger::members((int) $id),
                'pinned'  => Messenger::pinned((int) $id),
                'files'   => Messenger::files((int) $id),
            ];
        });
    }

    public function dm(): void
    {
        $this->run(static fn () => ['id' => Messenger::openDm((int) input('user_id', 0))]);
    }

    public function create(): void
    {
        $this->run(static fn () => ['id' => Messenger::create(
            (string) input('type', 'group'),
            (string) input('name', ''),
            (string) input('topic', ''),
            input('private', '0') === '1',
            self::ids(input('members', []))
        )]);
    }

    public function send(string $id): void
    {
        $this->run(static fn () => ['message' => Messenger::send((int) $id, (string) input('body', ''), $_FILES['files'] ?? [], ((int) input('parent', 0)) ?: null)]);
    }

    public function update(string $id): void
    {
        $in = [];
        foreach (['name', 'topic', 'private'] as $k) {
            if (isset($_POST[$k])) {
                $in[$k] = $k === 'private' ? $_POST[$k] === '1' : (string) $_POST[$k];
            }
        }
        $this->run(static fn () => Messenger::update((int) $id, $in));
    }

    public function addMembers(string $id): void
    {
        $this->run(static fn () => ['added' => Messenger::addMembers((int) $id, self::ids(input('user_ids', [])))]);
    }

    public function removeMember(string $id, string $user): void
    {
        $this->run(static fn () => Messenger::removeMember((int) $id, (int) $user));
    }

    public function leave(string $id): void
    {
        $this->run(static fn () => Messenger::removeMember((int) $id, Messenger::uid()));
    }

    public function join(string $id): void
    {
        $this->run(static fn () => Messenger::join((int) $id));
    }

    public function archive(string $id): void
    {
        $this->run(static fn () => Messenger::archive((int) $id, input('archive', '1') === '1'));
    }

    public function mute(string $id): void
    {
        $this->run(static fn () => Messenger::mute((int) $id, input('muted', '1') === '1'));
    }

    public function typing(string $id): void
    {
        $this->run(static fn () => Messenger::typing((int) $id));
    }

    public function edit(string $id): void
    {
        $this->run(static fn () => Messenger::edit((int) $id, (string) input('body', '')));
    }

    public function delete(string $id): void
    {
        $this->run(static fn () => Messenger::delete((int) $id));
    }

    public function react(string $id): void
    {
        $this->run(static fn () => Messenger::react((int) $id, (string) input('emoji', '')));
    }

    public function pin(string $id): void
    {
        $this->run(static fn () => ['pinned' => Messenger::pin((int) $id)]);
    }

    public function status(): void
    {
        $this->run(static fn () => ['status' => Messenger::setStatus((string) input('status', 'auto'))]);
    }

    public function file(string $id): void
    {
        try {
            $a = Messenger::attachmentFor((int) $id);
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
        Files::send((string) $a['path'], (string) $a['name'], (string) $a['mime'], input('inline', '') === '1');
    }

    // ------------------------------------------------------------------ Φάση 2

    public function thread(string $id): void
    {
        $this->run(static fn () => Messenger::thread((int) $id));
    }

    public function follow(string $id): void
    {
        $this->run(static fn () => ['following' => Messenger::follow((int) $id, input('on', '1') === '1')]);
    }

    public function activity(): void
    {
        $this->run(static fn () => Messenger::activity());
    }

    public function search(): void
    {
        $this->run(static fn () => ['results' => Messenger::search((string) input('q', ''), ((int) input('c', 0)) ?: null, ((int) input('from', 0)) ?: null)]);
    }

    public function summary(string $id): void
    {
        if (!Claude::available()) {
            json(['ok' => false, 'error' => 'Το SoftiAI δεν είναι διαθέσιμο για τον λογαριασμό σας.'], 403);
        }
        $this->run(static fn () => Messenger::summarize((int) $id, in_array(input('scope', 'auto'), ['auto', 'unread', 'recent'], true) ? (string) input('scope', 'auto') : 'auto'));
    }

    public function task(string $id): void
    {
        if (!can('crm.activities.create')) {
            json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα δημιουργίας εργασιών.'], 403);
        }
        $this->run(static fn () => Messenger::toTask((int) $id, [
            'subject'     => (string) input('subject', ''),
            'due'         => (string) input('due', ''),
            'priority'    => (string) input('priority', 'normal'),
            'assigned_to' => (int) input('assigned_to', 0),
        ]));
    }
}

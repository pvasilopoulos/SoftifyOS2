<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\Events;
use App\Crm\Webhooks;

/**
 * Εξερχόμενα webhooks του οργανισμού (υπογεγραμμένα HMAC-SHA256) + τεκμηρίωση REST API.
 */
final class WebhookController extends CrmController
{
    public function index(): void
    {
        $hooks = db()->all(
            'SELECT w.*, (SELECT COUNT(*) FROM crm_webhook_deliveries d WHERE d.webhook_id = w.id) AS deliveries
             FROM crm_webhooks w WHERE w.tenant_id = ? ORDER BY w.active DESC, w.name',
            [$this->tid()]
        );
        foreach ($hooks as &$h) {
            $h['events'] = json_decode((string) $h['events'], true) ?: [];
        }
        unset($h);

        view('crm/webhooks/index', [
            'title'  => 'Webhooks & API',
            'hooks'  => $hooks,
            'docs'   => $this->docsData(),
        ]);
    }

    public function create(): void
    {
        view('crm/webhooks/form', [
            'title' => 'Νέο webhook',
            'hook'  => ['name' => '', 'url' => '', 'events' => ['*'], 'active' => 1],
            'docs'  => $this->docsData(),
        ]);
    }

    public function store(): void
    {
        $data = $this->validated();
        $data['tenant_id'] = $this->tid();
        $data['secret'] = self::newSecret();
        $data['created_by'] = $this->userId();
        $data['created_at'] = now();
        $id = db()->insert('crm_webhooks', $data);
        Audit::log('crm.webhook_created', "Νέο webhook «{$data['name']}»", 'webhook', $id, ['url' => $data['url']]);
        Session::toast('success', 'Το webhook δημιουργήθηκε. Αντιγράψτε το secret για την επαλήθευση υπογραφών.');
        redirect("/crm/webhooks/{$id}/edit");
    }

    public function edit(string $id): void
    {
        $hook = $this->find((int) $id);
        $hook['events'] = json_decode((string) $hook['events'], true) ?: [];
        view('crm/webhooks/form', [
            'title'  => 'Webhook: ' . $hook['name'],
            'hook'   => $hook,
            'recent' => db()->all('SELECT id, event, status_code, error, duration_ms, created_at FROM crm_webhook_deliveries WHERE webhook_id = ? ORDER BY id DESC LIMIT 5', [$hook['id']]),
            'docs'   => $this->docsData(),
        ]);
    }

    public function update(string $id): void
    {
        $hook = $this->find((int) $id);
        $data = $this->validated();
        if ($data['active'] && !(int) $hook['active']) {
            $data['failure_count'] = 0; // επανενεργοποίηση: μηδενισμός αποτυχιών
        }
        $changes = Audit::diff($hook, $data, ['name', 'url', 'events', 'active']);
        db()->update('crm_webhooks', $data, 'id = ? AND tenant_id = ?', [$hook['id'], $this->tid()]);
        if ($changes) {
            Audit::log('crm.webhook_updated', "Ενημέρωση webhook «{$data['name']}»", 'webhook', $hook['id'], ['changes' => $changes]);
        }
        Session::toast('success', 'Οι αλλαγές αποθηκεύτηκαν.');
        redirect("/crm/webhooks/{$hook['id']}/edit");
    }

    public function toggle(string $id): void
    {
        $hook = $this->find((int) $id);
        $active = (int) $hook['active'] === 1 ? 0 : 1;
        db()->update('crm_webhooks', ['active' => $active] + ($active ? ['failure_count' => 0] : []), 'id = ? AND tenant_id = ?', [$hook['id'], $this->tid()]);
        Audit::log('crm.webhook_toggled', ($active ? 'Ενεργοποίηση' : 'Απενεργοποίηση') . " webhook «{$hook['name']}»", 'webhook', $hook['id']);
        $msg = $active ? 'Το webhook ενεργοποιήθηκε.' : 'Το webhook απενεργοποιήθηκε.';
        if (is_ajax()) {
            json(['ok' => true, 'active' => (bool) $active, 'message' => $msg]);
        }
        Session::toast('success', $msg);
        back();
    }

    public function regenerateSecret(string $id): void
    {
        $hook = $this->find((int) $id);
        db()->update('crm_webhooks', ['secret' => self::newSecret()], 'id = ? AND tenant_id = ?', [$hook['id'], $this->tid()]);
        Audit::log('crm.webhook_secret_rotated', "Νέο secret για το webhook «{$hook['name']}»", 'webhook', $hook['id']);
        Session::toast('success', 'Δημιουργήθηκε νέο secret. Ενημερώστε τον παραλήπτη.');
        redirect("/crm/webhooks/{$hook['id']}/edit");
    }

    public function test(string $id): void
    {
        $hook = $this->find((int) $id);
        $tenant = tenant();
        $res = Webhooks::deliver($hook, 'ping', [
            'event'       => 'ping',
            'tenant'      => ['id' => (int) $tenant['id'], 'slug' => $tenant['slug']],
            'webhook'     => ['id' => (int) $hook['id'], 'name' => $hook['name']],
            'message'     => 'Δοκιμαστική αποστολή από το SoftifyOS CRM',
            'occurred_at' => date(DATE_ATOM),
        ]);
        Audit::log('crm.webhook_tested', "Δοκιμή webhook «{$hook['name']}» → HTTP " . ($res['status'] ?: '—'), 'webhook', $hook['id']);
        $this->report($res, 'Δοκιμή');
        redirect(input('_back') === 'deliveries' ? "/crm/webhooks/{$hook['id']}/deliveries" : "/crm/webhooks/{$hook['id']}/edit");
    }

    public function deliveries(string $id): void
    {
        $hook = $this->find((int) $id);
        $rows = db()->all('SELECT * FROM crm_webhook_deliveries WHERE webhook_id = ? ORDER BY id DESC LIMIT 200', [$hook['id']]);
        $ok = count(array_filter($rows, static fn ($r) => $r['status_code'] >= 200 && $r['status_code'] < 300));
        $durations = array_filter(array_map(static fn ($r) => $r['duration_ms'], $rows), static fn ($d) => $d !== null);
        view('crm/webhooks/deliveries', [
            'title'      => 'Αποστολές: ' . $hook['name'],
            'hook'       => $hook,
            'deliveries' => $rows,
            'stats'      => [
                'total' => count($rows),
                'ok'    => $ok,
                'fail'  => count($rows) - $ok,
                'avg'   => $durations ? (int) round(array_sum($durations) / count($durations)) : null,
            ],
        ]);
    }

    public function redeliver(string $id, string $delivery): void
    {
        $hook = $this->find((int) $id);
        $d = db()->first('SELECT * FROM crm_webhook_deliveries WHERE id = ? AND webhook_id = ?', [(int) $delivery, $hook['id']]) ?? abort(404);
        $payload = json_decode((string) $d['payload'], true);
        if (!is_array($payload)) {
            Session::toast('error', 'Το αποθηκευμένο payload δεν είναι έγκυρο JSON.');
            redirect("/crm/webhooks/{$hook['id']}/deliveries");
        }
        $res = Webhooks::deliver($hook, (string) $d['event'], $payload);
        Audit::log('crm.webhook_redelivered', "Επανάληψη αποστολής #{$d['id']} ({$d['event']}) → HTTP " . ($res['status'] ?: '—'), 'webhook', $hook['id']);
        $this->report($res, 'Επανάληψη');
        redirect("/crm/webhooks/{$hook['id']}/deliveries");
    }

    public function destroy(string $id): void
    {
        $hook = $this->find((int) $id);
        db()->transaction(function () use ($hook) {
            db()->delete('crm_webhook_deliveries', 'webhook_id = ?', [$hook['id']]);
            db()->delete('crm_webhooks', 'id = ? AND tenant_id = ?', [$hook['id'], $this->tid()]);
        });
        Audit::log('crm.webhook_deleted', "Διαγραφή webhook «{$hook['name']}»", 'webhook', $hook['id'], ['url' => $hook['url']]);
        Session::toast('success', 'Το webhook διαγράφηκε.');
        redirect('/crm/webhooks');
    }

    // ------------------------------------------------------------------
    private function validated(): array
    {
        $data = $this->validate([
            'name' => 'required|max:100',
            'url'  => 'required|url|max:500',
        ]);
        if ($err = Webhooks::urlError($data['url'])) {
            $this->invalid(['url' => $err]);
        }
        $events = array_values(array_unique(array_filter(array_map('strval', (array) ($_POST['events'] ?? [])))));
        if (in_array('*', $events, true)) {
            $events = ['*'];
        } else {
            $events = array_values(array_intersect($events, array_keys(Events::EVENTS)));
        }
        if (!$events) {
            $this->invalid(['events' => 'Επιλέξτε τουλάχιστον ένα συμβάν.']);
        }
        return [
            'name'   => $data['name'],
            'url'    => $data['url'],
            'events' => json_encode($events),
            'active' => empty($_POST['active']) ? 0 : 1,
        ];
    }

    private function invalid(array $errors): never
    {
        if (is_ajax()) {
            json(['errors' => $errors], 422);
        }
        Session::flash('_errors', $errors);
        Session::flash('_old', array_diff_key($_POST, ['_token' => 1]));
        Session::toast('error', (string) reset($errors));
        back();
    }

    private function report(array $res, string $what): void
    {
        if ($res['ok']) {
            Session::toast('success', "{$what}: HTTP {$res['status']} σε {$res['ms']} ms.");
        } else {
            Session::toast('error', "{$what}: " . ($res['status'] ? "HTTP {$res['status']}" : 'αποτυχία') . ($res['error'] ? ' · ' . $res['error'] : '') . '.');
        }
    }

    private function find(int $id): array
    {
        return db()->first('SELECT * FROM crm_webhooks WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]) ?? abort(404);
    }

    private static function newSecret(): string
    {
        return 'whsec_' . bin2hex(random_bytes(16));
    }

    /** Δεδομένα για το panel τεκμηρίωσης */
    private function docsData(): array
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $tenant = tenant();
        return [
            'base'    => (is_https() ? 'https' : 'http') . '://' . $host . url('/api/v1/crm'),
            'slug'    => $tenant['slug'] ?? '',
            'tenant'  => $tenant['name'] ?? '',
            'canApi'  => can('api.access'),
        ];
    }
}

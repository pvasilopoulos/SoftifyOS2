<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Crypto;
use App\Core\Session;
use App\Core\Tenant;
use App\Integrations\Registry;
use RuntimeException;

/**
 * ΑΑΔΕ & ΓΕΜΗ: ρυθμίσεις σύνδεσης (ανά οργανισμό), άντληση στη φόρμα πελάτη,
 * σύγκριση/ενημέρωση ενός πελάτη και μαζικές εργασίες ενημέρωσης.
 */
final class RegistryController extends CrmController
{
    /** Πελάτες ανά βήμα μαζικής εργασίας (κάθε βήμα είναι ένα αίτημα από τη σελίδα της εργασίας) */
    private const STEP_SIZE = 4;

    private const SCOPES = [
        'stale' => 'Όσοι δεν ενημερώθηκαν τις τελευταίες 30 ημέρες',
        'never' => 'Μόνο όσοι δεν έχουν ενημερωθεί ποτέ',
        'all'   => 'Όλοι οι πελάτες με ΑΦΜ',
    ];

    // ------------------------------------------------------------------ ρυθμίσεις

    /** GET /crm/registry/settings */
    public function settings(): void
    {
        view('crm/registry/settings', [
            'title'       => 'ΑΑΔΕ & ΓΕΜΗ',
            'aadeUser'    => Registry::setting('registry_aade_user'),
            'hasAadePass' => Registry::secret('registry_aade_pass') !== '',
            'callerAfm'   => Registry::setting('registry_aade_caller_afm'),
            'hasGemiKey'  => Registry::secret('registry_gemi_key') !== '',
            'testMode'    => Registry::testMode(),
        ]);
    }

    /** POST /crm/registry/settings — οι κωδικοί δεν επιστρέφουν ποτέ στη φόρμα· κενό πεδίο = διατήρηση */
    public function saveSettings(): void
    {
        $data = $this->validate([
            'registry_aade_user'       => 'max:100',
            'registry_aade_pass'       => 'max:200',
            'registry_aade_caller_afm' => 'max:20',
            'registry_gemi_key'        => 'max:300',
        ]);
        $caller = Registry::cleanAfm((string) $data['registry_aade_caller_afm']);
        if ($caller !== '' && !Registry::validAfm($caller)) {
            Session::flash('_errors', ['registry_aade_caller_afm' => 'Μη έγκυρος ΑΦΜ.']);
            Session::flash('_old', array_diff_key($_POST, ['registry_aade_pass' => 1, 'registry_gemi_key' => 1]));
            redirect('/crm/registry/settings');
        }
        $tid = $this->tid();
        Tenant::setSetting('registry_aade_user', trim((string) $data['registry_aade_user']), $tid);
        Tenant::setSetting('registry_aade_caller_afm', $caller, $tid);
        Tenant::setSetting('registry_test_mode', !empty($_POST['registry_test_mode']) ? '1' : '0', $tid);
        $changed = [];
        foreach (['registry_aade_pass', 'registry_gemi_key'] as $k) {
            if (!empty($_POST['clear_' . $k])) {
                Tenant::setSetting($k, null, $tid);
                $changed[] = $k . ':cleared';
            } elseif (trim((string) $data[$k]) !== '') {
                Tenant::setSetting($k, Crypto::encrypt(trim((string) $data[$k])), $tid);
                $changed[] = $k . ':set';
            }
        }
        Audit::log('crm.registry_settings', 'Ρυθμίσεις ΑΑΔΕ & ΓΕΜΗ', 'tenant', $tid, [
            'aade_user' => trim((string) $data['registry_aade_user']), 'test_mode' => !empty($_POST['registry_test_mode']), 'secrets' => $changed,
        ]);
        Session::toast('success', 'Οι ρυθμίσεις αποθηκεύτηκαν.');
        redirect('/crm/registry/settings');
    }

    /** POST /crm/registry/test — δοκιμή σύνδεσης με έναν ΑΦΜ (JSON) */
    public function test(): void
    {
        $afm = Registry::cleanAfm((string) input('afm', ''));
        $src = (string) input('source', 'aade');
        if (!isset(Registry::SOURCES[$src])) {
            json(['ok' => false, 'error' => 'Άγνωστη πηγή.'], 422);
        }
        if (!Registry::validAfm($afm)) {
            json(['ok' => false, 'error' => 'Δώστε έγκυρο ΑΦΜ για τη δοκιμή.'], 422);
        }
        $r = Registry::lookup($afm, [$src]);
        if (isset($r['errors'][$src])) {
            json(['ok' => false, 'error' => $r['errors'][$src]]);
        }
        json(['ok' => true, 'test' => $r['test'], 'name' => $r['values']['name'] ?? '', 'fields' => count($r['values'])]);
    }

    // ------------------------------------------------------------------ άντληση στη φόρμα

    /** GET /crm/registry/lookup?afm=&gemi=&sources[]= — στοιχεία για τη φόρμα πελάτη (JSON) */
    public function lookup(): void
    {
        $afm = Registry::cleanAfm((string) input('afm', ''));
        $gemi = preg_replace('/\D/', '', (string) input('gemi', ''));
        $sources = array_values(array_intersect((array) ($_GET['sources'] ?? []), array_keys(Registry::available())));
        if (!$sources) {
            json(['error' => 'Δεν έχει ρυθμιστεί η σύνδεση με ΑΑΔΕ / ΓΕΜΗ. Ρυθμίσεις → Ενσωματώσεις → ΑΑΔΕ & ΓΕΜΗ.'], 422);
        }
        if (!Registry::validAfm($afm) && !($gemi !== '' && $sources === ['gemi'])) {
            json(['error' => 'Συμπληρώστε έγκυρο ΑΦΜ (9 ψηφία).'], 422);
        }
        $r = Registry::lookup($afm, $sources, $gemi ?: null);
        if (!$r['values']) {
            json(['error' => implode(' · ', $r['errors']) ?: 'Δεν βρέθηκαν στοιχεία.'], 404);
        }
        Audit::log('crm.registry_lookup', 'Άντληση στοιχείων ΑΦΜ ' . $afm . ' από ' . implode(', ', array_map(static fn ($s) => Registry::SOURCES[$s], $sources)), 'company', null, [
            'afm' => $afm, 'sources' => $sources, 'errors' => $r['errors'],
        ]);
        $fields = [];
        foreach ($r['values'] as $k => $v) {
            if (isset(Registry::FIELDS[$k])) {
                $fields[$k] = ['label' => Registry::FIELDS[$k], 'value' => $v, 'display' => Registry::show($k, $v)];
            }
        }
        json(['fields' => $fields, 'errors' => $r['errors'], 'info' => $r['info'], 'test' => $r['test']]);
    }

    // ------------------------------------------------------------------ ένας πελάτης

    /** GET /crm/companies/{id}/registry — σύγκριση με ΑΑΔΕ/ΓΕΜΗ */
    public function compare(string $id): void
    {
        $co = $this->findScoped('crm_companies', (int) $id);
        $available = array_keys(Registry::available());
        $sources = array_values(array_intersect((array) ($_GET['sources'] ?? $available), $available));
        $afm = Registry::cleanAfm($co['vat_number']);
        $result = null;
        $error = null;
        if (!$available) {
            $error = 'Δεν έχει ρυθμιστεί η σύνδεση με ΑΑΔΕ / ΓΕΜΗ.';
        } elseif (!Registry::validAfm($afm) && (string) $co['gemi_number'] === '') {
            $error = $afm === '' ? 'Ο πελάτης δεν έχει ΑΦΜ.' : 'Ο ΑΦΜ «' . $co['vat_number'] . '» δεν είναι έγκυρος.';
        } elseif ($sources) {
            $result = Registry::lookup($afm, $sources, $co['gemi_number'] ?: null);
            Audit::log('crm.registry_lookup', 'Σύγκριση πελάτη «' . $co['name'] . '» με ' . implode(', ', array_map(static fn ($s) => Registry::SOURCES[$s], $sources)), 'company', (int) $co['id'], [
                'sources' => $sources, 'errors' => $result['errors'],
            ]);
        }
        view('crm/registry/compare', [
            'title'     => 'Ενημέρωση από ΑΑΔΕ & ΓΕΜΗ',
            'co'        => $co,
            'available' => $available,
            'sources'   => $sources,
            'result'    => $result,
            'diff'      => $result ? Registry::diff($co, $result['values'], array_keys(Registry::FIELDS)) : [],
            'error'     => $error,
        ]);
    }

    /** POST /crm/companies/{id}/registry — εφαρμογή των επιλεγμένων τιμών */
    public function applyOne(string $id): void
    {
        $co = $this->findScoped('crm_companies', (int) $id);
        $picked = (array) ($_POST['apply'] ?? []);
        $values = (array) ($_POST['value'] ?? []);
        $changes = [];
        foreach ($picked as $f) {
            if (isset(Registry::FIELDS[$f]) && array_key_exists($f, $values)) {
                $changes[$f] = $this->cleanValue($f, (string) $values[$f]);
            }
        }
        Registry::apply((int) $co['id'], $changes);
        $log = [];
        foreach ($changes as $f => $v) {
            $log[$f] = ['from' => $co[$f], 'to' => $v];
        }
        Audit::log('crm.company_registry_updated', 'Ενημέρωση πελάτη «' . $co['name'] . '» από ΑΑΔΕ/ΓΕΜΗ', 'company', (int) $co['id'], ['changes' => $log]);
        Session::toast('success', $changes ? 'Ενημερώθηκαν ' . count($changes) . ' πεδία.' : 'Δεν άλλαξε κάποιο πεδίο· σημειώθηκε η ώρα ελέγχου.');
        redirect('/crm/companies/' . (int) $co['id']);
    }

    /** Οι τιμές της φόρμας σύγκρισης ξαναελέγχονται πριν αποθηκευτούν */
    private function cleanValue(string $f, string $v): mixed
    {
        $v = trim($v);
        return match ($f) {
            'registry_active' => $v === '' ? null : (int) ($v === '1'),
            'region_id'       => $v === '' ? null : (\App\Crm\Lists::valid('region', (int) $v) ? (int) $v : null),
            'start_date', 'stop_date' => $v !== '' && strtotime($v) ? date('Y-m-d', strtotime($v)) : null,
            'postal_code', 'gemi_number' => preg_replace('/\D/', '', $v) ?: null,
            default           => mb_substr($v, 0, $f === 'kad_descr' ? 255 : 150) ?: null,
        };
    }

    // ------------------------------------------------------------------ μαζική ενημέρωση

    /** Παράμετροι φίλτρων της λίστας πελατών που μεταφέρονται στη μαζική ενημέρωση */
    private const FILTER_KEYS = ['q', 'owner', 'industry', 'city', 'tag', 'ff'];

    private function filterParams(array $src): array
    {
        $out = array_intersect_key($src, array_flip(self::FILTER_KEYS));
        if (isset($out['ff'])) {
            $out['ff'] = is_array($out['ff']) ? array_filter($out['ff'], [\App\Crm\FieldCatalog::class, 'active']) : [];
        }
        return array_filter($out, static fn ($v) => $v !== '' && $v !== null && $v !== []);
    }

    /**
     * Πελάτες με ΑΦΜ που ταιριάζουν στα φίλτρα της λίστας πελατών + στην κατάσταση ελέγχου.
     * Τα φίλτρα διαβάζονται από το $_GET (ίδια λογική με τη λίστα πελατών και τα δικαιώματα ορατότητας).
     * @return array{0: string, 1: array, 2: array} FROM/WHERE, παράμετροι, δεδομένα φόρμας φίλτρων
     */
    private function candidates(string $scope, array $ids = []): array
    {
        [$from, $params, $form] = (new CompanyController())->filterQuery();
        $from .= " AND co.vat_number IS NOT NULL AND co.vat_number <> ''";
        $from .= match ($scope) {
            'never' => ' AND co.registry_synced_at IS NULL',
            'stale' => ' AND (co.registry_synced_at IS NULL OR co.registry_synced_at < NOW() - INTERVAL 30 DAY)',
            'ids'   => $ids ? ' AND co.id IN (' . implode(',', $ids) . ')' : ' AND 0',
            default => '',
        };
        return [$from, $params, $form];
    }

    /** GET /crm/registry/bulk */
    public function bulk(): void
    {
        $tid = $this->tid();
        $ids = $this->idsParam((string) ($_GET['ids'] ?? ''));
        $scopes = ($ids ? ['ids' => 'Μόνο οι επιλεγμένοι πελάτες'] : []) + self::SCOPES;
        $counts = [];
        $form = [];
        foreach (array_keys($scopes) as $sk) {
            [$from, $params, $form] = $this->candidates($sk, $ids);
            $counts[$sk] = (int) db()->value("SELECT COUNT(*) {$from}", $params);
        }
        $scope = isset($scopes[(string) ($_GET['scope'] ?? '')]) ? (string) $_GET['scope'] : ($ids ? 'ids' : 'stale');
        [$from, $params] = $this->candidates($scope, $ids);
        view('crm/registry/bulk', [
            'title'     => 'Μαζική ενημέρωση από ΑΑΔΕ & ΓΕΜΗ',
            'available' => array_keys(Registry::available()),
            'scopes'    => $scopes,
            'scope'     => $scope,
            'ids'       => $ids,
            'counts'    => $counts,
            'filters'   => $this->filterParams($_GET),
            'preview'   => db()->all("SELECT co.id, co.name, co.vat_number, co.city, co.registry_synced_at, co.registry_active {$from} ORDER BY co.name LIMIT 12", $params),
            'form'      => $form,
            'jobs'      => db()->all(
                'SELECT j.*, u.name AS user_name FROM crm_registry_jobs j LEFT JOIN users u ON u.id = j.created_by WHERE j.tenant_id = ? ORDER BY j.id DESC LIMIT 15',
                [$tid]
            ),
            'testMode'  => Registry::testMode(),
        ]);
    }

    /** POST /crm/registry/bulk — δημιουργία εργασίας */
    public function startBulk(): void
    {
        $available = array_keys(Registry::available());
        $sources = array_values(array_intersect((array) ($_POST['sources'] ?? []), $available));
        $fields = array_values(array_intersect((array) ($_POST['fields'] ?? []), array_keys(Registry::FIELDS)));
        $scope = (string) ($_POST['scope'] ?? 'stale');
        $mode = ($_POST['mode'] ?? 'fill') === 'overwrite' ? 'overwrite' : 'fill';
        $pickedIds = $this->idsParam((string) ($_POST['ids'] ?? ''));
        parse_str((string) ($_POST['filters'] ?? ''), $filterGet);
        $filters = $this->filterParams($filterGet);
        $back = '/crm/registry/bulk?' . http_build_query($filters + ($pickedIds ? ['ids' => implode(',', $pickedIds)] : []));
        if (!$sources || !$fields || !(isset(self::SCOPES[$scope]) || ($scope === 'ids' && $pickedIds))) {
            Session::toast('error', !$sources ? 'Επιλέξτε τουλάχιστον μία ρυθμισμένη πηγή.' : 'Επιλέξτε τουλάχιστον ένα πεδίο.');
            redirect($back);
        }
        $running = db()->value("SELECT id FROM crm_registry_jobs WHERE tenant_id = ? AND status IN ('queued', 'running') LIMIT 1", [$this->tid()]);
        if ($running) {
            Session::toast('error', 'Υπάρχει ήδη εργασία σε εξέλιξη· ολοκληρώστε ή ακυρώστε την πρώτα.');
            redirect('/crm/registry/jobs/' . (int) $running);
        }
        // Τα φίλτρα εφαρμόζονται με την ίδια λογική της λίστας πελατών (διαβάζονται από το $_GET)
        $_GET = $filters;
        [$from, $params] = $this->candidates($scope, $pickedIds);
        $ids = array_map('intval', array_column(db()->all("SELECT co.id {$from} ORDER BY co.name", $params), 'id'));
        if (!$ids) {
            Session::toast('info', 'Δεν βρέθηκαν πελάτες για ενημέρωση με αυτά τα κριτήρια.');
            redirect($back);
        }
        $jobId = db()->transaction(function () use ($sources, $mode, $fields, $ids) {
            $jobId = (int) db()->insert('crm_registry_jobs', [
                'tenant_id' => $this->tid(), 'created_by' => $this->userId(), 'sources' => implode(',', $sources), 'mode' => $mode,
                'fields' => json_encode($fields), 'status' => 'queued', 'total' => count($ids), 'created_at' => date('Y-m-d H:i:s'),
            ]);
            foreach (array_chunk($ids, 500) as $chunk) {
                db()->query(
                    'INSERT INTO crm_registry_job_items (job_id, company_id) VALUES ' . implode(',', array_fill(0, count($chunk), '(?, ?)')),
                    array_merge(...array_map(static fn ($id) => [$jobId, $id], $chunk))
                );
            }
            return $jobId;
        });
        Audit::log('crm.registry_bulk_started', 'Μαζική ενημέρωση από ' . implode(', ', array_map(static fn ($s) => Registry::SOURCES[$s], $sources)) . ' · ' . count($ids) . ' πελάτες', 'registry_job', $jobId, [
            'sources' => $sources, 'mode' => $mode, 'fields' => $fields, 'scope' => $scope, 'filters' => $filters,
        ]);
        redirect('/crm/registry/jobs/' . $jobId);
    }

    /** GET /crm/registry/jobs/{id} */
    public function job(string $id): void
    {
        $job = $this->findJob((int) $id);
        $items = db()->all(
            "SELECT i.*, co.name AS company_name, co.vat_number FROM crm_registry_job_items i
             JOIN crm_companies co ON co.id = i.company_id
             WHERE i.job_id = ? AND i.status <> 'pending' ORDER BY i.processed_at DESC, i.id DESC LIMIT 500",
            [(int) $job['id']]
        );
        view('crm/registry/job', ['title' => 'Εργασία ενημέρωσης #' . (int) $job['id'], 'job' => $job, 'items' => $items]);
    }

    /** POST /crm/registry/jobs/{id}/step — επεξεργασία των επόμενων πελατών (JSON) */
    public function step(string $id): void
    {
        $job = $this->findJob((int) $id);
        if (!in_array($job['status'], ['queued', 'running'], true)) {
            json($this->jobState($job));
        }
        // ένα βήμα τη φορά ανά εργασία (αν η σελίδα είναι ανοιχτή σε δύο καρτέλες)
        $lock = 'registry_job_' . (int) $job['id'];
        if (!(int) db()->value('SELECT GET_LOCK(?, 0)', [$lock])) {
            json($this->jobState($job) + ['busy' => true]);
        }
        try {
            if ($job['status'] === 'queued') {
                db()->update('crm_registry_jobs', ['status' => 'running'], 'id = ?', [(int) $job['id']]);
            }
            $sources = explode(',', (string) $job['sources']);
            $fields = (array) json_decode((string) $job['fields'], true);
            $items = db()->all("SELECT * FROM crm_registry_job_items WHERE job_id = ? AND status = 'pending' ORDER BY id LIMIT " . self::STEP_SIZE, [(int) $job['id']]);
            $started = microtime(true);
            foreach ($items as $it) {
                $this->processItem($job, $it, $sources, $fields);
                if (microtime(true) - $started > 20) {
                    break;
                }
                if (!Registry::testMode()) {
                    usleep(250000); // ήπια χρήση των υπηρεσιών του δημοσίου
                }
            }
            $left = (int) db()->value("SELECT COUNT(*) FROM crm_registry_job_items WHERE job_id = ? AND status = 'pending'", [(int) $job['id']]);
            if ($left === 0) {
                db()->update('crm_registry_jobs', ['status' => 'done', 'finished_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $job['id']]);
                $done = $this->findJob((int) $job['id']);
                Audit::log('crm.registry_bulk_done', 'Ολοκληρώθηκε η μαζική ενημέρωση #' . (int) $job['id'] . ': ' . (int) $done['updated'] . ' ενημερώθηκαν, ' . (int) $done['failed'] . ' σφάλματα', 'registry_job', (int) $job['id']);
            }
        } finally {
            db()->value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        json($this->jobState($this->findJob((int) $job['id'])));
    }

    private function processItem(array $job, array $it, array $sources, array $fields): void
    {
        $co = db()->first('SELECT * FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [(int) $it['company_id'], $this->tid()]);
        $status = 'failed';
        $message = null;
        $changes = [];
        if (!$co) {
            $message = 'Ο πελάτης διαγράφηκε.';
        } elseif (!Registry::validAfm(Registry::cleanAfm($co['vat_number']))) {
            $message = 'Μη έγκυρος ΑΦΜ «' . $co['vat_number'] . '».';
        } else {
            $r = Registry::lookup($co['vat_number'], $sources, $co['gemi_number'] ?: null);
            if (!$r['values']) {
                $message = implode(' · ', $r['errors']) ?: 'Δεν βρέθηκαν στοιχεία.';
            } else {
                foreach (Registry::diff($co, $r['values'], $fields, (string) $job['mode']) as $f => $d) {
                    if ($d['apply']) {
                        $changes[$f] = ['from' => $d['old'], 'to' => $d['new']];
                    }
                }
                Registry::apply((int) $co['id'], array_map(static fn ($c) => $c['to'], $changes));
                $status = $changes ? 'updated' : 'unchanged';
                $message = $r['errors'] ? implode(' · ', array_map(static fn ($s, $e) => Registry::SOURCES[$s] . ': ' . $e, array_keys($r['errors']), $r['errors'])) : null;
                if ($changes) {
                    Audit::log('crm.company_registry_updated', 'Ενημέρωση πελάτη «' . $co['name'] . '» από ΑΑΔΕ/ΓΕΜΗ (εργασία #' . (int) $job['id'] . ')', 'company', (int) $co['id'], ['changes' => $changes, 'job' => (int) $job['id']]);
                }
            }
        }
        db()->update('crm_registry_job_items', [
            'status' => $status, 'message' => $message !== null ? mb_substr($message, 0, 500) : null,
            'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null, 'processed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $it['id']]);
        db()->query(
            'UPDATE crm_registry_jobs SET processed = processed + 1, updated = updated + ?, failed = failed + ? WHERE id = ?',
            [(int) ($status === 'updated'), (int) ($status === 'failed'), (int) $job['id']]
        );
    }

    /** POST /crm/registry/jobs/{id}/cancel */
    public function cancel(string $id): void
    {
        $job = $this->findJob((int) $id);
        if (in_array($job['status'], ['queued', 'running'], true)) {
            db()->update('crm_registry_jobs', ['status' => 'cancelled', 'finished_at' => date('Y-m-d H:i:s')], 'id = ?', [(int) $job['id']]);
            Audit::log('crm.registry_bulk_cancelled', 'Ακύρωση μαζικής ενημέρωσης #' . (int) $job['id'], 'registry_job', (int) $job['id']);
            Session::toast('success', 'Η εργασία ακυρώθηκε· όσοι πελάτες ενημερώθηκαν ήδη, μένουν ενημερωμένοι.');
        }
        redirect('/crm/registry/jobs/' . (int) $job['id']);
    }

    /** «1,2,3» → [1,2,3] (μόνο θετικοί ακέραιοι, έως 5000) */
    private function idsParam(string $raw): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), static fn ($i) => $i > 0)));
        return array_slice($ids, 0, 5000);
    }

    private function findJob(int $id): array
    {
        $job = db()->first('SELECT * FROM crm_registry_jobs WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]);
        if (!$job) {
            abort(404);
        }
        return $job;
    }

    private function jobState(array $job): array
    {
        $recent = db()->all(
            "SELECT i.company_id, i.status, i.message, i.changes, co.name AS company_name FROM crm_registry_job_items i
             JOIN crm_companies co ON co.id = i.company_id WHERE i.job_id = ? AND i.status <> 'pending' ORDER BY i.processed_at DESC, i.id DESC LIMIT 8",
            [(int) $job['id']]
        );
        return [
            'status' => $job['status'], 'total' => (int) $job['total'], 'processed' => (int) $job['processed'],
            'updated' => (int) $job['updated'], 'failed' => (int) $job['failed'],
            'recent' => array_map(static fn ($r) => [
                'id' => (int) $r['company_id'], 'name' => $r['company_name'], 'status' => $r['status'], 'message' => $r['message'],
                'changes' => array_map(static fn ($f) => Registry::FIELDS[$f] ?? $f, array_keys((array) json_decode((string) $r['changes'], true))),
            ], $recent),
        ];
    }
}

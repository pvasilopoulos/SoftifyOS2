<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Auth;
use App\Crm\Scope;

/**
 * Εφαρμογή επισκέψεων για κινητό (PWA): οι επισκέψεις της ημέρας, check-in / check-out με GPS,
 * σημειώσεις, φωτογραφίες και υπογραφή πελάτη. Λειτουργεί και χωρίς σύνδεση: ο browser κρατά
 * τις ενέργειες σε ουρά και τις στέλνει στο /field/sync μία-μία, με client_uuid ώστε η
 * επανάληψη μιας αποστολής να μη δημιουργεί διπλές εγγραφές.
 */
final class FieldController extends CrmController
{
    private const MAX_IMAGE = 6 * 1024 * 1024;
    private const ACCURATE_M = 75; // ακρίβεια GPS για αποθήκευση συντεταγμένων υποκαταστήματος

    // ------------------------------------------------------------------ σελίδες

    public function app(): void
    {
        $me = Auth::user();
        // Η εφαρμογή χρειάζεται θέση (check-in) και κάμερα (φωτογραφίες)· στην υπόλοιπη εφαρμογή μένουν κλειστά
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(self)');
        echo \App\Core\View::capture('field/app', [
            'title' => 'Επισκέψεις',
            'me'    => $me,
            'canMeta' => can('crm.activities.view'),
        ]);
    }

    /** Λίστα επισκέψεων για προϊσταμένους / διαχείριση */
    public function index(): void
    {
        $from = self::date((string) input('from', '')) ?? date('Y-m-d', strtotime('-6 days'));
        $to = self::date((string) input('to', '')) ?? date('Y-m-d');
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $user = (int) input('user', 0);
        [$s, $p] = Scope::sql('v.user_id');
        $where = ['v.tenant_id = ?', 'v.check_in_at >= ?', 'v.check_in_at < ?', $s];
        $params = [$this->tid(), $from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00', ...$p];
        if ($user) {
            $where[] = 'v.user_id = ?';
            $params[] = $user;
        }
        $rows = db()->all(
            'SELECT v.*, u.name AS user_name, co.name AS company_name, b.name AS branch_name, b.address AS branch_address, b.city AS branch_city,
                    a.subject AS activity_subject, a.type AS activity_type,
                    (SELECT COUNT(*) FROM crm_visit_photos ph WHERE ph.visit_id = v.id) AS photos
             FROM crm_visits v
             JOIN users u ON u.id = v.user_id
             LEFT JOIN crm_companies co ON co.id = v.company_id AND co.tenant_id = v.tenant_id
             LEFT JOIN crm_branches b ON b.id = v.branch_id AND b.tenant_id = v.tenant_id
             LEFT JOIN crm_activities a ON a.id = v.activity_id AND a.tenant_id = v.tenant_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY v.check_in_at DESC LIMIT 500',
            $params
        );
        $photos = [];
        if ($rows) {
            $ids = array_column($rows, 'id');
            foreach (db()->all('SELECT id, visit_id, caption FROM crm_visit_photos WHERE tenant_id = ? AND visit_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id', [$this->tid(), ...$ids]) as $ph) {
                $photos[(int) $ph['visit_id']][] = $ph;
            }
        }
        view('crm/visits/index', [
            'title'  => 'Επισκέψεις',
            'rows'   => $rows,
            'photos' => $photos,
            'from'   => $from,
            'to'     => $to,
            'user'   => $user,
        ]);
    }

    // ------------------------------------------------------------------ δεδομένα (JSON)

    /** GET /field/data?date=Y-m-d — οι δραστηριότητες της ημέρας μου + οι επισκέψεις μου */
    public function data(): void
    {
        $date = self::date((string) input('date', '')) ?? date('Y-m-d');
        $tid = $this->tid();
        $uid = (int) Auth::id();
        $types = activity_types();
        $acts = db()->all(
            "SELECT a.id, a.type, a.subject, a.body, a.due_at, a.duration_min, a.priority, a.done_at, a.outcome,
                    a.company_id, a.branch_id, a.contact_id,
                    co.name AS company_name, co.phone AS company_phone, co.address AS company_address, co.city AS company_city,
                    b.name AS branch_name, b.address AS branch_address, b.city AS branch_city, b.postal_code AS branch_pc,
                    b.phone AS branch_phone, b.lat, b.lng, b.opening_hours,
                    NULLIF(TRIM(CONCAT(c.first_name, ' ', COALESCE(c.last_name, ''))), '') AS contact_name,
                    c.phone AS contact_phone, c.mobile AS contact_mobile, c.email AS contact_email
             FROM crm_activities a
             LEFT JOIN crm_companies co ON co.id = a.company_id AND co.tenant_id = a.tenant_id
             LEFT JOIN crm_branches b ON b.id = a.branch_id AND b.tenant_id = a.tenant_id
             LEFT JOIN crm_contacts c ON c.id = a.contact_id AND c.tenant_id = a.tenant_id
             WHERE a.tenant_id = ? AND a.assigned_to = ? AND a.type <> 'note' AND a.due_at >= ? AND a.due_at < ?
             ORDER BY a.due_at, a.id LIMIT 100",
            [$tid, $uid, $date . ' 00:00:00', date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00']
        );
        $visits = db()->all(
            'SELECT v.*, co.name AS company_name, b.name AS branch_name, b.address AS branch_address, b.city AS branch_city, b.lat, b.lng
             FROM crm_visits v
             LEFT JOIN crm_companies co ON co.id = v.company_id AND co.tenant_id = v.tenant_id
             LEFT JOIN crm_branches b ON b.id = v.branch_id AND b.tenant_id = v.tenant_id
             WHERE v.tenant_id = ? AND v.user_id = ? AND (DATE(v.check_in_at) = ? OR v.activity_id IN (' . ($acts ? implode(',', array_map('intval', array_column($acts, 'id'))) : '0') . '))
             ORDER BY v.check_in_at',
            [$tid, $uid, $date]
        );
        $photoRows = $visits ? db()->all('SELECT id, visit_id, client_uuid FROM crm_visit_photos WHERE tenant_id = ? AND visit_id IN (' . implode(',', array_map('intval', array_column($visits, 'id'))) . ')', [$tid]) : [];
        $photos = [];
        foreach ($photoRows as $ph) {
            $photos[(int) $ph['visit_id']][] = ['uuid' => $ph['client_uuid'], 'url' => url('/field/photo/' . (int) $ph['id'])];
        }
        $visitOut = static fn (array $v) => [
            'uuid' => $v['client_uuid'], 'status' => $v['status'], 'activity_id' => $v['activity_id'] ? (int) $v['activity_id'] : null,
            'check_in_at' => $v['check_in_at'], 'check_out_at' => $v['check_out_at'], 'dist' => $v['check_in_dist'] !== null ? (int) $v['check_in_dist'] : null,
            'notes' => (string) $v['notes'], 'signer_name' => $v['signer_name'], 'signed' => $v['signature_path'] !== null,
            'photos' => $photos[(int) $v['id']] ?? [],
        ];
        $byAct = [];
        $adhoc = [];
        foreach ($visits as $v) {
            if ($v['activity_id']) {
                $byAct[(int) $v['activity_id']] = $visitOut($v);
            } else {
                $adhoc[] = $visitOut($v) + [
                    'company' => $v['company_name'], 'company_id' => $v['company_id'] ? (int) $v['company_id'] : null,
                    'branch' => $v['branch_name'], 'branch_id' => $v['branch_id'] ? (int) $v['branch_id'] : null,
                    'address' => trim(($v['branch_address'] ?? '') . ', ' . ($v['branch_city'] ?? ''), ', '),
                ];
            }
        }
        $items = [];
        foreach ($acts as $a) {
            $address = trim((string) ($a['branch_address'] ?: $a['company_address'] ?: ''));
            $city = (string) ($a['branch_address'] ? $a['branch_city'] : $a['company_city']);
            $items[] = [
                'id'         => (int) $a['id'],
                'type'       => $a['type'],
                'type_label' => $types[$a['type']][0] ?? $a['type'],
                'color'      => $types[$a['type']][2] ?? '#64748b',
                'subject'    => $a['subject'],
                'body'       => $a['body'] ? mb_strimwidth((string) $a['body'], 0, 400, '…') : null,
                'time'       => substr((string) $a['due_at'], 11, 5),
                'duration'   => $a['duration_min'] !== null ? (int) $a['duration_min'] : null,
                'priority'   => $a['priority'],
                'done'       => $a['done_at'] !== null,
                'company'    => $a['company_name'],
                'company_url' => $a['company_id'] && can('crm.companies.view') ? url('/crm/companies/' . (int) $a['company_id']) : null,
                'branch'     => $a['branch_name'],
                'branch_id'  => $a['branch_id'] ? (int) $a['branch_id'] : null,
                'company_id' => $a['company_id'] ? (int) $a['company_id'] : null,
                'address'    => trim($address . ($city !== '' ? ', ' . $city : ''), ', '),
                'lat'        => $a['lat'] !== null ? (float) $a['lat'] : null,
                'lng'        => $a['lng'] !== null ? (float) $a['lng'] : null,
                'hours'      => $a['opening_hours'],
                'phone'      => $a['contact_mobile'] ?: $a['contact_phone'] ?: $a['branch_phone'] ?: $a['company_phone'],
                'contact'    => $a['contact_name'],
                'email'      => $a['contact_email'],
                'visit'      => $byAct[(int) $a['id']] ?? null,
            ];
        }
        json([
            'date'  => $date,
            'items' => $items,
            'adhoc' => $adhoc,
            'csrf'  => csrf_token(),
            'at'    => date('c'),
        ]);
    }

    /** GET /field/places?q= — πελάτες / υποκαταστήματα για επίσκεψη εκτός προγράμματος */
    public function places(): void
    {
        $q = trim(mb_substr((string) input('q', ''), 0, 60));
        if (mb_strlen($q) < 2) {
            json(['data' => []]);
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        [$s, $p] = Scope::sql('co.owner_id', 'co.created_by');
        $rows = db()->all(
            "SELECT b.id AS branch_id, b.name AS branch_name, b.address, b.city, b.lat, b.lng, co.id AS company_id, co.name AS company_name
             FROM crm_companies co
             LEFT JOIN crm_branches b ON b.company_id = co.id AND b.tenant_id = co.tenant_id AND b.deleted_at IS NULL AND b.active = 1
             WHERE co.tenant_id = ? AND co.deleted_at IS NULL AND {$s}
               AND (co.name LIKE ? OR co.trade_name LIKE ? OR b.name LIKE ? OR b.address LIKE ? OR b.city LIKE ?)
             ORDER BY co.name, b.is_headquarters DESC, b.name LIMIT 30",
            [$this->tid(), ...$p, $like, $like, $like, $like, $like]
        );
        json(['data' => array_map(static fn ($r) => [
            'company_id' => (int) $r['company_id'], 'company' => $r['company_name'],
            'branch_id' => $r['branch_id'] ? (int) $r['branch_id'] : null, 'branch' => $r['branch_name'],
            'address' => trim(($r['address'] ?? '') . ', ' . ($r['city'] ?? ''), ', '),
            'lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
        ], $rows)]);
    }

    // ------------------------------------------------------------------ συγχρονισμός

    /**
     * POST /field/sync — μία ενέργεια της ουράς (JSON):
     *  checkin  {uuid, activity_id | company_id[, branch_id], at, lat, lng, acc}
     *  checkout {visit, at, lat, lng, notes, complete}
     *  notes    {visit, notes}
     *  photo    {uuid, visit, image(data URL), caption}
     *  signature {visit, signer_name, image(data URL)}
     */
    public function sync(): void
    {
        $in = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($in) || !isset($in['op'])) {
            json(['ok' => false, 'error' => 'Μη έγκυρο αίτημα.'], 400);
        }
        $tid = $this->tid();
        $uid = (int) Auth::id();
        $op = (string) $in['op'];
        $at = self::at($in['at'] ?? null);

        if ($op === 'checkin') {
            $uuid = self::uuid($in['uuid'] ?? '');
            $existing = db()->first('SELECT id FROM crm_visits WHERE tenant_id = ? AND client_uuid = ?', [$tid, $uuid]);
            if ($existing) {
                json(['ok' => true, 'dup' => true]);
            }
            $activityId = (int) ($in['activity_id'] ?? 0) ?: null;
            $companyId = (int) ($in['company_id'] ?? 0) ?: null;
            $branchId = (int) ($in['branch_id'] ?? 0) ?: null;
            if ($activityId) {
                $a = db()->first('SELECT id, company_id, branch_id FROM crm_activities WHERE id = ? AND tenant_id = ? AND assigned_to = ?', [$activityId, $tid, $uid]);
                if (!$a) {
                    json(['ok' => false, 'error' => 'Η δραστηριότητα δεν βρέθηκε.', 'drop' => true], 404);
                }
                [$companyId, $branchId] = [$a['company_id'] ? (int) $a['company_id'] : null, $a['branch_id'] ? (int) $a['branch_id'] : null];
            } else {
                $companyId = $companyId && db()->value('SELECT id FROM crm_companies WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL', [$companyId, $tid]) ? $companyId : null;
                $branchId = $branchId ? $this->branchOf($companyId, $branchId) : null;
                if (!$companyId) {
                    json(['ok' => false, 'error' => 'Επιλέξτε πελάτη.', 'drop' => true], 422);
                }
            }
            [$lat, $lng, $acc] = self::geo($in);
            $dist = null;
            if ($branchId && $lat !== null) {
                $b = db()->first('SELECT lat, lng FROM crm_branches WHERE id = ? AND tenant_id = ?', [$branchId, $tid]);
                if ($b && $b['lat'] !== null) {
                    $dist = (int) round(self::meters($lat, $lng, (float) $b['lat'], (float) $b['lng']));
                } elseif ($b && $acc !== null && $acc <= self::ACCURATE_M) {
                    // Πρώτο ακριβές check-in: γίνεται η θέση του υποκαταστήματος
                    db()->update('crm_branches', ['lat' => $lat, 'lng' => $lng], 'id = ? AND tenant_id = ?', [$branchId, $tid]);
                    $dist = 0;
                }
            }
            $id = db()->insert('crm_visits', [
                'tenant_id' => $tid, 'user_id' => $uid, 'activity_id' => $activityId, 'company_id' => $companyId, 'branch_id' => $branchId,
                'client_uuid' => $uuid, 'status' => 'in', 'check_in_at' => $at,
                'check_in_lat' => $lat, 'check_in_lng' => $lng, 'check_in_acc' => $acc, 'check_in_dist' => $dist,
            ]);
            Audit::log('crm.visit_checkin', 'Check-in επίσκεψης' . ($dist !== null ? " ({$dist} μ. από το υποκατάστημα)" : ''), 'crm_visit', (int) $id,
                ['activity_id' => $activityId, 'company_id' => $companyId, 'branch_id' => $branchId, 'lat' => $lat, 'lng' => $lng, 'accuracy_m' => $acc, 'at' => $at]);
            json(['ok' => true, 'dist' => $dist]);
        }

        $visit = db()->first('SELECT * FROM crm_visits WHERE tenant_id = ? AND client_uuid = ? AND user_id = ?', [$tid, self::uuid($in['visit'] ?? ''), $uid]);
        if (!$visit) {
            // Το check-in δεν έχει φτάσει ακόμη: ο browser το ξαναδοκιμάζει αργότερα
            json(['ok' => false, 'error' => 'Η επίσκεψη δεν βρέθηκε.', 'retry' => true], 409);
        }
        $vid = (int) $visit['id'];

        switch ($op) {
            case 'notes':
                db()->update('crm_visits', ['notes' => self::text($in['notes'] ?? '', 5000)], 'id = ?', [$vid]);
                json(['ok' => true]);

            case 'checkout':
                if ($visit['status'] === 'done') {
                    json(['ok' => true, 'dup' => true]);
                }
                [$lat, $lng] = self::geo($in);
                $notes = self::text($in['notes'] ?? $visit['notes'] ?? '', 5000);
                db()->update('crm_visits', [
                    'status' => 'done', 'check_out_at' => max($at, (string) $visit['check_in_at']),
                    'check_out_lat' => $lat, 'check_out_lng' => $lng, 'notes' => $notes,
                ], 'id = ?', [$vid]);
                if ($visit['activity_id'] && !empty($in['complete'])) {
                    db()->query(
                        'UPDATE crm_activities SET done_at = COALESCE(done_at, ?), outcome = CASE WHEN ? <> \'\' THEN ? ELSE outcome END, updated_at = NOW() WHERE id = ? AND tenant_id = ?',
                        [$at, $notes, $notes, (int) $visit['activity_id'], $tid]
                    );
                }
                $mins = (int) round((strtotime($at) - strtotime((string) $visit['check_in_at'])) / 60);
                Audit::log('crm.visit_checkout', "Check-out επίσκεψης μετά από {$mins} λεπτά", 'crm_visit', $vid,
                    ['activity_id' => $visit['activity_id'], 'completed_activity' => !empty($in['complete']), 'duration_min' => $mins, 'lat' => $lat, 'lng' => $lng]);
                json(['ok' => true]);

            case 'photo':
                $uuid = self::uuid($in['uuid'] ?? '');
                if (db()->value('SELECT id FROM crm_visit_photos WHERE tenant_id = ? AND client_uuid = ?', [$tid, $uuid])) {
                    json(['ok' => true, 'dup' => true]);
                }
                [$bytes, $mime, $ext] = self::image((string) ($in['image'] ?? ''));
                $path = $this->store($bytes, $ext, $uuid);
                $pid = db()->insert('crm_visit_photos', [
                    'tenant_id' => $tid, 'visit_id' => $vid, 'client_uuid' => $uuid, 'path' => $path, 'mime' => $mime,
                    'size' => strlen($bytes), 'caption' => self::text($in['caption'] ?? '', 255) ?: null,
                ]);
                Audit::log('crm.visit_photo', 'Φωτογραφία επίσκεψης', 'crm_visit', $vid, ['photo_id' => (int) $pid, 'bytes' => strlen($bytes)]);
                json(['ok' => true, 'url' => url('/field/photo/' . (int) $pid)]);

            case 'signature':
                [$bytes, , $ext] = self::image((string) ($in['image'] ?? ''), ['image/png']);
                $path = $this->store($bytes, $ext, 'sig-' . $visit['client_uuid']);
                db()->update('crm_visits', ['signature_path' => $path, 'signer_name' => self::text($in['signer_name'] ?? '', 150) ?: null], 'id = ?', [$vid]);
                Audit::log('crm.visit_signed', 'Υπογραφή πελάτη στην επίσκεψη' . (!empty($in['signer_name']) ? ': ' . self::text($in['signer_name'], 150) : ''), 'crm_visit', $vid);
                json(['ok' => true]);
        }
        json(['ok' => false, 'error' => 'Άγνωστη ενέργεια.', 'drop' => true], 400);
    }

    /** GET /field/photo/{id} και /field/signature/{visit} — μόνο για ορατές επισκέψεις */
    public function photo(string $id): void
    {
        $ph = db()->first('SELECT ph.path, ph.mime, v.user_id FROM crm_visit_photos ph JOIN crm_visits v ON v.id = ph.visit_id WHERE ph.id = ? AND ph.tenant_id = ?', [(int) $id, $this->tid()]);
        $this->serve($ph);
    }

    public function signature(string $id): void
    {
        $v = db()->first('SELECT signature_path AS path, \'image/png\' AS mime, user_id FROM crm_visits WHERE id = ? AND tenant_id = ?', [(int) $id, $this->tid()]);
        $this->serve($v && $v['path'] ? $v : null);
    }

    private function serve(?array $row): never
    {
        if (!$row || !Scope::canSee((int) $row['user_id'])) {
            abort(404);
        }
        $file = BASE_PATH . '/storage/' . $row['path'];
        if (!is_file($file)) {
            abort(404);
        }
        header('Content-Type: ' . $row['mime']);
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'');
        header('Cache-Control: private, max-age=86400');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    // ------------------------------------------------------------------ PWA

    public function manifest(): never
    {
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json_encode([
            'name'             => setting('app_name', 'SoftifyOS') . ' · Επισκέψεις',
            'short_name'       => 'Επισκέψεις',
            'start_url'        => url('/field'),
            'scope'            => url('/field'),
            'display'          => 'standalone',
            'orientation'      => 'portrait',
            'background_color' => '#f6f7fb',
            'theme_color'      => '#6366f1',
            'lang'             => 'el',
            'icons'            => [
                ['src' => asset('field/icon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function serviceWorker(): never
    {
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        header('Service-Worker-Allowed: ' . url('/field'));
        $js = (string) file_get_contents(BASE_PATH . '/public/assets/field/sw.js');
        echo str_replace(['__BASE__', '__VERSION__'], [rtrim(url('/'), '/'), (string) max(filemtime(BASE_PATH . '/public/assets/field/field.js'), filemtime(BASE_PATH . '/public/assets/field/field.css'), filemtime(BASE_PATH . '/public/assets/field/sw.js'), filemtime(BASE_PATH . '/app/Views/field/app.php'))], $js);
        exit;
    }

    // ------------------------------------------------------------------ βοηθητικά

    private function store(string $bytes, string $ext, string $name): string
    {
        $rel = 'visits/' . $this->tid() . '/' . date('Y/m');
        $dir = BASE_PATH . '/storage/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            json(['ok' => false, 'error' => 'Δεν ήταν δυνατή η αποθήκευση.'], 500);
        }
        $file = preg_replace('/[^a-z0-9-]/', '', strtolower($name)) . '.' . $ext;
        file_put_contents($dir . '/' . $file, $bytes);
        return $rel . '/' . $file;
    }

    /** @return array{0:string,1:string,2:string} */
    private static function image(string $dataUrl, array $allowed = ['image/jpeg', 'image/png', 'image/webp']): array
    {
        if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,(.+)$#s', $dataUrl, $m)) {
            json(['ok' => false, 'error' => 'Μη έγκυρη εικόνα.', 'drop' => true], 422);
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || strlen($bytes) > self::MAX_IMAGE) {
            json(['ok' => false, 'error' => 'Η εικόνα είναι πολύ μεγάλη.', 'drop' => true], 422);
        }
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        if (!in_array($mime, $allowed, true)) {
            json(['ok' => false, 'error' => 'Μη έγκυρη εικόνα.', 'drop' => true], 422);
        }
        return [$bytes, $mime, ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime]];
    }

    /** @return array{0:?float,1:?float,2:?int} */
    private static function geo(array $in): array
    {
        $lat = isset($in['lat']) && is_numeric($in['lat']) ? (float) $in['lat'] : null;
        $lng = isset($in['lng']) && is_numeric($in['lng']) ? (float) $in['lng'] : null;
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
            return [null, null, null];
        }
        $acc = isset($in['acc']) && is_numeric($in['acc']) ? (int) min(65535, max(0, (int) round((float) $in['acc']))) : null;
        return [round($lat, 7), round($lng, 7), $acc];
    }

    public static function meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /** Ώρα της ενέργειας από τη συσκευή (offline), μέσα σε λογικά όρια· αλλιώς τώρα */
    private static function at(mixed $v): string
    {
        $t = is_string($v) ? strtotime($v) : false;
        return $t && $t > strtotime('-7 days') && $t <= time() + 300 ? date('Y-m-d H:i:s', min($t, time())) : date('Y-m-d H:i:s');
    }

    private static function uuid(mixed $v): string
    {
        $v = strtolower((string) $v);
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $v)) {
            json(['ok' => false, 'error' => 'Μη έγκυρο αναγνωριστικό.', 'drop' => true], 422);
        }
        return $v;
    }

    private static function text(mixed $v, int $max): string
    {
        return trim(mb_substr(str_replace("\0", '', (string) $v), 0, $max));
    }

    private static function date(string $v): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }
}

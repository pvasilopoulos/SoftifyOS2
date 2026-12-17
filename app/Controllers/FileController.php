<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Tenant;
use App\Files\Files;
use RuntimeException;
use ZipArchive;

/** Διαχείριση αρχείων: tab «Αρχεία» σε κάθε εγγραφή και κεντρική σελίδα /files */
final class FileController extends Controller
{
    private const MAX_LIST = 1000;

    private function tid(): int
    {
        return (int) Tenant::id();
    }

    /** Η γονική εγγραφή από type/id του αιτήματος (404 αν δεν τη βλέπει ο χρήστης) */
    private function target(): array
    {
        $type = (string) input('type', '');
        $id = $type === 'org' ? $this->tid() : (int) input('id', 0);
        $e = Files::entity($type, $id);
        if (!$e) {
            json(['ok' => false, 'error' => 'Η εγγραφή δεν βρέθηκε ή δεν έχετε πρόσβαση.'], 404);
        }
        return $e;
    }

    private function file(string $id, bool $withDeleted = false): array
    {
        $f = Files::find((int) $id, $withDeleted);
        if (!$f) {
            is_ajax() ? json(['ok' => false, 'error' => 'Το αρχείο δεν βρέθηκε ή δεν έχετε πρόσβαση.'], 404) : abort(404, 'Το αρχείο δεν βρέθηκε ή δεν έχετε πρόσβαση.');
        }
        return $f;
    }

    private function need(string $perm): void
    {
        if (!can($perm)) {
            json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.'], 403);
        }
    }

    private function audit(string $action, string $desc, array $f, array $meta = []): void
    {
        $type = (string) $f['entity_type'];
        $entity = isset(Audit::ENTITIES[$type]) ? $type : (in_array($type, ['quote', 'invoice'], true) ? 'document' : null);
        Audit::log($action, $desc, $entity, $entity ? (int) $f['entity_id'] : null, ['file_id' => (int) $f['id'], 'file' => $f['name']] + $meta);
    }

    // ------------------------------------------------------------------ σελίδα

    /** GET /files: όλα τα αρχεία που βλέπει ο χρήστης + γενικά αρχεία οργανισμού */
    public function index(): void
    {
        $users = db()->all(
            'SELECT DISTINCT u.id, u.name FROM files f JOIN users u ON u.id = f.uploaded_by WHERE f.tenant_id = ? ORDER BY u.name',
            [$this->tid()]
        );
        view('files/index', [
            'title'   => 'Αρχεία',
            'users'   => $users,
            'scope'   => input('scope') === 'org' ? 'org' : 'all',
            'maxSize' => Files::maxBytes('files'),
        ]);
    }

    // ------------------------------------------------------------------ δεδομένα

    /** GET /files/data?type=&id=  (ή χωρίς για όλα) &trash=1 */
    public function data(): void
    {
        $trash = input('trash') === '1';
        if ($trash && !can('files.delete')) {
            json(['ok' => false, 'error' => 'Δεν έχετε δικαίωμα για τον κάδο.'], 403);
        }
        $tid = $this->tid();
        $where = ['f.tenant_id = ?', $trash ? 'f.deleted_at IS NOT NULL' : 'f.deleted_at IS NULL'];
        $params = [$tid];
        $entity = null;
        if ((string) input('type', '') !== '') {
            $entity = $this->target();
            $where[] = 'f.entity_type = ? AND f.entity_id = ?';
            array_push($params, $entity['type'], $entity['id']);
        }
        $rows = db()->all(
            'SELECT f.*, u.name AS uploader_name FROM files f LEFT JOIN users u ON u.id = f.uploaded_by
             WHERE ' . implode(' AND ', $where) . ' ORDER BY f.created_at DESC LIMIT ' . (self::MAX_LIST * 2),
            $params
        );
        $out = [];
        foreach ($rows as $r) {
            $e = $entity ?? Files::entity((string) $r['entity_type'], (int) $r['entity_id']);
            if (!$e) {
                continue;
            }
            $out[] = Files::present($r, $entity ? null : $e);
            if (count($out) >= self::MAX_LIST) {
                break;
            }
        }
        $folders = [];
        if ($entity) {
            $folders = array_column(db()->all(
                'SELECT path FROM file_folders WHERE tenant_id = ? AND entity_type = ? AND entity_id = ?',
                [$tid, $entity['type'], $entity['id']]
            ), 'path');
            foreach ($out as $f) {
                if ($f['folder'] !== '') {
                    $folders[] = $f['folder'];
                }
            }
            // και οι γονικοί φάκελοι
            foreach ($folders as $p) {
                while (($pos = mb_strrpos($p, '/')) !== false) {
                    $p = mb_substr($p, 0, $pos);
                    $folders[] = $p;
                }
            }
            $folders = array_values(array_unique($folders));
            sort($folders, SORT_NATURAL | SORT_FLAG_CASE);
        }
        json([
            'ok'      => true,
            'files'   => $out,
            'folders' => $folders,
            'total'   => array_sum(array_column($out, 'size')),
            'limited' => count($out) >= self::MAX_LIST,
            'can'     => [
                'upload' => can('files.upload'),
                'edit'   => can('files.edit'),
                'delete' => can('files.delete'),
            ],
        ]);
    }

    // ------------------------------------------------------------------ ανέβασμα

    /** POST /files/upload  type, id, folder, files[] | replace=file_id (νέα έκδοση) */
    public function upload(): void
    {
        $this->need('files.upload');
        $replace = (int) input('replace', 0);
        $uploads = self::normalize($_FILES['files'] ?? $_FILES['file'] ?? null);
        if (!$uploads) {
            json(['ok' => false, 'error' => 'Δεν επιλέχθηκε αρχείο (ή το συνολικό μέγεθος ξεπερνά το όριο του διακομιστή).'], 422);
        }
        $maxFiles = \App\Files\UploadPolicy::effective('files')['max_files'];
        if (count($uploads) > $maxFiles) {
            json(['ok' => false, 'error' => 'Έως ' . $maxFiles . ' αρχεία τη φορά.'], 422);
        }
        $now = date('Y-m-d H:i:s');
        $uid = Auth::id();

        if ($replace) {
            $f = $this->file((string) $replace);
            try {
                $s = Files::storeUpload($uploads[0]);
            } catch (RuntimeException $ex) {
                json(['ok' => false, 'error' => $ex->getMessage()], 422);
            }
            db()->transaction(function () use ($f, $s, $now, $uid): void {
                db()->insert('file_versions', [
                    'file_id' => $f['id'], 'version' => $f['version'], 'name' => $f['name'], 'ext' => $f['ext'], 'mime' => $f['mime'],
                    'size' => $f['size'], 'sha256' => $f['sha256'], 'path' => $f['path'], 'uploaded_by' => $f['updated_by'] ?: $f['uploaded_by'],
                    'created_at' => $f['updated_at'] ?: $f['created_at'],
                ]);
                db()->update('files', [
                    'name' => $s['name'], 'ext' => $s['ext'], 'mime' => $s['mime'], 'size' => $s['size'], 'sha256' => $s['sha256'],
                    'path' => $s['path'], 'version' => (int) $f['version'] + 1, 'updated_by' => $uid, 'updated_at' => $now,
                ], 'id = ?', [$f['id']]);
            });
            $this->audit('file.version', 'Νέα έκδοση v' . ((int) $f['version'] + 1) . ' «' . $s['name'] . '»', $f, ['size' => $s['size']]);
            json(['ok' => true, 'message' => 'Ανέβηκε νέα έκδοση (v' . ((int) $f['version'] + 1) . ').']);
        }

        $e = $this->target();
        $folder = Files::cleanFolder((string) input('folder', ''));
        $saved = [];
        $errors = [];
        $dupes = [];
        foreach ($uploads as $up) {
            try {
                $s = Files::storeUpload($up);
            } catch (RuntimeException $ex) {
                $errors[] = Files::cleanName((string) ($up['name'] ?? '')) . ': ' . $ex->getMessage();
                continue;
            }
            if (db()->value('SELECT 1 FROM files WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND sha256 = ? AND deleted_at IS NULL LIMIT 1', [$this->tid(), $e['type'], $e['id'], $s['sha256']])) {
                $dupes[] = $s['name'];
            }
            $id = db()->insert('files', [
                'tenant_id' => $this->tid(), 'entity_type' => $e['type'], 'entity_id' => $e['id'], 'folder' => $folder,
                'name' => $s['name'], 'ext' => $s['ext'], 'mime' => $s['mime'], 'size' => $s['size'], 'sha256' => $s['sha256'],
                'path' => $s['path'], 'uploaded_by' => $uid, 'created_at' => $now,
            ]);
            $saved[] = $s['name'];
            $this->audit('file.upload', 'Ανέβασμα «' . $s['name'] . '» (' . format_bytes($s['size']) . ')', ['id' => $id, 'name' => $s['name'], 'entity_type' => $e['type'], 'entity_id' => $e['id']]);
        }
        $msg = $saved ? (count($saved) === 1 ? 'Ανέβηκε το «' . $saved[0] . '».' : 'Ανέβηκαν ' . count($saved) . ' αρχεία.') : '';
        if ($dupes) {
            $msg .= ' Προσοχή: ' . count($dupes) . ' υπήρχαν ήδη (ίδιο περιεχόμενο).';
        }
        json(['ok' => (bool) $saved, 'message' => trim($msg), 'errors' => $errors, 'error' => $saved ? null : ($errors[0] ?? 'Αποτυχία ανεβάσματος.')], $saved ? 200 : 422);
    }

    /** $_FILES['x'] με πολλά αρχεία → λίστα από [name, tmp_name, error, size] */
    private static function normalize(?array $f): array
    {
        if (!$f || !isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [$f];
        }
        $out = [];
        foreach (array_keys($f['name']) as $i) {
            $out[] = ['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        return $out;
    }

    // ------------------------------------------------------------------ λήψη / προεπισκόπηση

    /** GET /files/{id}/download */
    public function download(string $id): never
    {
        $f = $this->file($id);
        db()->query('UPDATE files SET downloads = downloads + 1 WHERE id = ?', [$f['id']]);
        $this->audit('file.download', 'Λήψη «' . $f['name'] . '»', $f);
        Files::send((string) $f['path'], (string) $f['name'], (string) $f['mime'], false);
    }

    /** GET /files/{id}/preview */
    public function preview(string $id): never
    {
        $f = $this->file($id);
        Files::send((string) $f['path'], (string) $f['name'], (string) $f['mime'], true);
    }

    /** GET /files/zip?ids[]= */
    public function zip(): never
    {
        $ids = array_slice(array_unique(array_map('intval', (array) ($_GET['ids'] ?? []))), 0, 200);
        $files = array_values(array_filter(array_map(static fn ($id) => Files::find($id), $ids)));
        if (!$files) {
            abort(404, 'Δεν βρέθηκαν αρχεία.');
        }
        $total = array_sum(array_column($files, 'size'));
        if ($total > 500 << 20) {
            abort(422, 'Τα επιλεγμένα αρχεία ξεπερνούν τα 500 MB. Επιλέξτε λιγότερα.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'sfz');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Δεν ήταν δυνατή η δημιουργία του zip.');
        }
        $used = [];
        foreach ($files as $f) {
            $name = ($f['folder'] !== '' ? $f['folder'] . '/' : '') . $f['name'];
            $base = $name;
            for ($n = 2; isset($used[mb_strtolower($name)]); $n++) {
                $ext = pathinfo($base, PATHINFO_EXTENSION);
                $name = $ext !== '' ? mb_substr($base, 0, -mb_strlen($ext) - 1) . " ({$n})." . $ext : $base . " ({$n})";
            }
            $used[mb_strtolower($name)] = true;
            try {
                $zip->addFile(Files::absPath((string) $f['path']), $name);
            } catch (RuntimeException) {
                continue;
            }
        }
        $zip->close();
        Audit::log('file.zip', 'Λήψη ' . count($files) . ' αρχείων σε zip', null, null, ['file_ids' => array_column($files, 'id')]);
        while (ob_get_level()) {
            ob_end_clean();
        }
        $fname = 'arxeia-' . date('Ymd-His') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($tmp));
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    // ------------------------------------------------------------------ εκδόσεις

    /** GET /files/{id}/versions */
    public function versions(string $id): void
    {
        $f = $this->file($id);
        $rows = db()->all(
            'SELECT v.*, u.name AS uploader_name FROM file_versions v LEFT JOIN users u ON u.id = v.uploaded_by WHERE v.file_id = ? ORDER BY v.version DESC',
            [$f['id']]
        );
        $current = db()->value('SELECT name FROM users WHERE id = ?', [$f['updated_by'] ?: $f['uploaded_by']]);
        json([
            'ok'       => true,
            'current'  => ['version' => (int) $f['version'], 'name' => $f['name'], 'size_label' => format_bytes((int) $f['size']), 'by' => (string) $current, 'at' => $f['updated_at'] ?: $f['created_at']],
            'versions' => array_map(static fn ($v) => [
                'version' => (int) $v['version'], 'name' => $v['name'], 'size_label' => format_bytes((int) $v['size']),
                'by' => (string) ($v['uploader_name'] ?? ''), 'at' => $v['created_at'],
            ], $rows),
        ]);
    }

    /** GET /files/{id}/versions/{v} */
    public function versionDownload(string $id, string $v): never
    {
        $f = $this->file($id);
        $ver = db()->first('SELECT * FROM file_versions WHERE file_id = ? AND version = ?', [$f['id'], (int) $v]);
        if (!$ver) {
            abort(404, 'Η έκδοση δεν βρέθηκε.');
        }
        $this->audit('file.download', 'Λήψη v' . (int) $v . ' «' . $ver['name'] . '»', $f);
        Files::send((string) $ver['path'], (string) $ver['name'], (string) $ver['mime'], false);
    }

    /** POST /files/{id}/versions/{v}/restore: η παλιά έκδοση γίνεται νέα τρέχουσα (η τρέχουσα κρατιέται στο ιστορικό) */
    public function versionRestore(string $id, string $v): void
    {
        $this->need('files.edit');
        $f = $this->file($id);
        $ver = db()->first('SELECT * FROM file_versions WHERE file_id = ? AND version = ?', [$f['id'], (int) $v]);
        if (!$ver) {
            json(['ok' => false, 'error' => 'Η έκδοση δεν βρέθηκε.'], 404);
        }
        $now = date('Y-m-d H:i:s');
        db()->transaction(function () use ($f, $ver, $now): void {
            db()->insert('file_versions', [
                'file_id' => $f['id'], 'version' => $f['version'], 'name' => $f['name'], 'ext' => $f['ext'], 'mime' => $f['mime'],
                'size' => $f['size'], 'sha256' => $f['sha256'], 'path' => $f['path'], 'uploaded_by' => $f['updated_by'] ?: $f['uploaded_by'],
                'created_at' => $f['updated_at'] ?: $f['created_at'],
            ]);
            db()->update('files', [
                'name' => $ver['name'], 'ext' => $ver['ext'], 'mime' => $ver['mime'], 'size' => $ver['size'], 'sha256' => $ver['sha256'],
                'path' => $ver['path'], 'version' => (int) $f['version'] + 1, 'updated_by' => Auth::id(), 'updated_at' => $now,
            ], 'id = ?', [$f['id']]);
        });
        $this->audit('file.version_restore', 'Επαναφορά έκδοσης v' . (int) $v . ' «' . $ver['name'] . '»', $f);
        json(['ok' => true, 'message' => 'Επαναφέρθηκε η v' . (int) $v . ' ως νέα έκδοση v' . ((int) $f['version'] + 1) . '.']);
    }

    // ------------------------------------------------------------------ επεξεργασία

    /** POST /files/{id}/update  name, folder, description, tags, starred */
    public function update(string $id): void
    {
        $f = $this->file($id);
        $onlyStar = array_keys(array_diff_key($_POST, ['_token' => 1, 'starred' => 1])) === [];
        $this->need($onlyStar ? 'files.view' : 'files.edit');
        $data = [];
        if (isset($_POST['name'])) {
            $name = Files::cleanName((string) $_POST['name']);
            if (Files::ext($name) !== $f['ext'] && $f['ext'] !== '') {
                $name .= '.' . $f['ext']; // κρατάμε την επέκταση
            }
            $data['name'] = $name;
        }
        if (isset($_POST['folder'])) {
            $data['folder'] = Files::cleanFolder((string) $_POST['folder']);
        }
        if (isset($_POST['description'])) {
            $data['description'] = mb_substr(trim((string) $_POST['description']), 0, 1000) ?: null;
        }
        if (isset($_POST['tags'])) {
            $tags = array_slice(array_unique(array_filter(array_map(static fn ($t) => mb_substr(trim($t), 0, 30), explode(',', (string) $_POST['tags'])))), 0, 10);
            $data['tags'] = $tags ? mb_substr(implode(', ', $tags), 0, 255) : null;
        }
        if (isset($_POST['starred'])) {
            $data['starred'] = $_POST['starred'] === '1' ? 1 : 0;
        }
        if (!$data) {
            json(['ok' => true]);
        }
        $changes = [];
        foreach ($data as $k => $v) {
            if ((string) ($f[$k] ?? '') !== (string) ($v ?? '')) {
                $changes[$k] = ['from' => $f[$k], 'to' => $v];
            }
        }
        if (array_diff(array_keys($changes), ['starred'])) {
            $data['updated_at'] = date('Y-m-d H:i:s');
            $data['updated_by'] = Auth::id();
        }
        db()->update('files', $data, 'id = ?', [$f['id']]);
        if (array_diff(array_keys($changes), ['starred'])) {
            $this->audit('file.update', 'Αλλαγή αρχείου «' . ($data['name'] ?? $f['name']) . '»', $f, ['changes' => $changes]);
        }
        json(['ok' => true, 'message' => isset($changes['starred']) && count($changes) === 1 ? '' : 'Αποθηκεύτηκε.']);
    }

    /** POST /files/{id}/delete (κάδος) */
    public function destroy(string $id): void
    {
        $this->need('files.delete');
        $f = $this->file($id);
        db()->update('files', ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()], 'id = ?', [$f['id']]);
        $this->audit('file.delete', 'Μεταφορά στον κάδο «' . $f['name'] . '»', $f);
        json(['ok' => true, 'message' => 'Μεταφέρθηκε στον κάδο.']);
    }

    /** POST /files/bulk  ids[], do=delete|restore|purge|move|star|unstar|tag  (+ folder, tags) */
    public function bulk(): void
    {
        $do = (string) input('do', '');
        $perm = match ($do) {
            'delete', 'restore', 'purge' => 'files.delete',
            'move', 'tag'                => 'files.edit',
            'star', 'unstar'             => 'files.view',
            default                      => null,
        };
        if (!$perm) {
            json(['ok' => false, 'error' => 'Άγνωστη ενέργεια.'], 422);
        }
        $this->need($perm);
        $ids = array_slice(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))), 0, 500);
        $files = array_values(array_filter(array_map(static fn ($id) => Files::find($id, in_array($do, ['restore', 'purge'], true)), $ids)));
        if ($do === 'purge') {
            // Οριστική διαγραφή μόνο από τον κάδο
            $files = array_values(array_filter($files, static fn ($f) => $f['deleted_at'] !== null));
        }
        if (!$files) {
            json(['ok' => false, 'error' => $do === 'purge' ? 'Οριστικά διαγράφονται μόνο αρχεία που είναι στον κάδο.' : 'Δεν επιλέχθηκαν αρχεία.'], 422);
        }
        $now = date('Y-m-d H:i:s');
        $uid = Auth::id();
        $folder = Files::cleanFolder((string) input('folder', ''));
        $addTags = array_filter(array_map(static fn ($t) => mb_substr(trim($t), 0, 30), explode(',', (string) input('tags', ''))));
        $purgePaths = [];
        db()->transaction(function () use ($files, $do, $now, $uid, $folder, $addTags, &$purgePaths): void {
            foreach ($files as $f) {
                switch ($do) {
                    case 'delete':
                        db()->update('files', ['deleted_at' => $now, 'deleted_by' => $uid], 'id = ?', [$f['id']]);
                        $this->audit('file.delete', 'Μεταφορά στον κάδο «' . $f['name'] . '»', $f);
                        break;
                    case 'restore':
                        db()->update('files', ['deleted_at' => null, 'deleted_by' => null], 'id = ?', [$f['id']]);
                        $this->audit('file.restore', 'Επαναφορά από τον κάδο «' . $f['name'] . '»', $f);
                        break;
                    case 'purge':
                        if ($f['deleted_at'] === null) {
                            break; // οριστική διαγραφή μόνο από τον κάδο
                        }
                        $purgePaths[] = $f['path'];
                        foreach (db()->all('SELECT path FROM file_versions WHERE file_id = ?', [$f['id']]) as $v) {
                            $purgePaths[] = $v['path'];
                        }
                        db()->delete('file_versions', 'file_id = ?', [$f['id']]);
                        db()->delete('files', 'id = ?', [$f['id']]);
                        $this->audit('file.purge', 'Οριστική διαγραφή «' . $f['name'] . '»', $f);
                        break;
                    case 'move':
                        db()->update('files', ['folder' => $folder, 'updated_at' => $now, 'updated_by' => $uid], 'id = ?', [$f['id']]);
                        $this->audit('file.update', 'Μετακίνηση «' . $f['name'] . '» στο «' . ($folder ?: 'Αρχικός φάκελος') . '»', $f, ['changes' => ['folder' => ['from' => $f['folder'], 'to' => $folder]]]);
                        break;
                    case 'tag':
                        $tags = array_slice(array_unique(array_merge(array_filter(array_map('trim', explode(',', (string) $f['tags']))), $addTags)), 0, 10);
                        db()->update('files', ['tags' => $tags ? mb_substr(implode(', ', $tags), 0, 255) : null], 'id = ?', [$f['id']]);
                        break;
                    default:
                        db()->update('files', ['starred' => $do === 'star' ? 1 : 0], 'id = ?', [$f['id']]);
                }
            }
        });
        // Τα φυσικά αρχεία σβήνονται μόνο μετά το commit και μόνο αν δεν τα χρησιμοποιεί άλλη εγγραφή
        foreach (array_unique($purgePaths) as $p) {
            $used = db()->value('SELECT 1 FROM files WHERE path = ? UNION SELECT 1 FROM file_versions WHERE path = ? LIMIT 1', [$p, $p]);
            if (!$used) {
                try {
                    @unlink(Files::absPath((string) $p));
                } catch (RuntimeException) {
                }
            }
        }
        $n = count($files);
        $msg = match ($do) {
            'delete'  => "Μεταφέρθηκαν στον κάδο: {$n}",
            'restore' => "Επαναφέρθηκαν: {$n}",
            'purge'   => "Διαγράφηκαν οριστικά: {$n}",
            'move'    => "Μετακινήθηκαν: {$n}",
            'tag'     => "Προστέθηκαν ετικέτες σε {$n}",
            'star'    => "Σημειώθηκαν με αστέρι: {$n}",
            default   => "Αφαιρέθηκε το αστέρι: {$n}",
        };
        json(['ok' => true, 'count' => $n, 'message' => $msg]);
    }

    // ------------------------------------------------------------------ φάκελοι

    /** POST /files/folder  type, id, path | rename_from, path | delete=path */
    public function folder(): void
    {
        $e = $this->target();
        $tid = $this->tid();
        $path = Files::cleanFolder((string) input('path', ''));
        $from = Files::cleanFolder((string) input('rename_from', ''));
        $delete = Files::cleanFolder((string) input('delete', ''));
        $base = [$tid, $e['type'], $e['id']];

        if ($delete !== '') {
            $this->need('files.edit');
            // Τα περιεχόμενα πάνε στον γονικό φάκελο
            $parent = mb_strrpos($delete, '/') !== false ? mb_substr($delete, 0, (int) mb_strrpos($delete, '/')) : '';
            db()->transaction(function () use ($base, $delete, $parent): void {
                db()->query('UPDATE files SET folder = ? WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND folder = ?', [$parent, ...$base, $delete]);
                db()->query(
                    'UPDATE files SET folder = CONCAT(?, SUBSTRING(folder, ?)) WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND folder LIKE ?',
                    [$parent, mb_strlen($delete) + ($parent === '' ? 2 : 1), ...$base, self::like($delete) . '/%']
                );
                db()->query('DELETE FROM file_folders WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND (path = ? OR path LIKE ?)', [...$base, $delete, self::like($delete) . '/%']);
            });
            Audit::log('file.folder', 'Διαγραφή φακέλου «' . $delete . '»', isset(Audit::ENTITIES[$e['type']]) ? $e['type'] : null, isset(Audit::ENTITIES[$e['type']]) ? $e['id'] : null);
            json(['ok' => true, 'message' => 'Ο φάκελος διαγράφηκε· τα αρχεία του μεταφέρθηκαν ένα επίπεδο πάνω.']);
        }
        if ($path === '') {
            json(['ok' => false, 'error' => 'Δώστε όνομα φακέλου.'], 422);
        }
        if ($from !== '') {
            $this->need('files.edit');
            if ($path === $from || str_starts_with($path . '/', $from . '/')) {
                json(['ok' => false, 'error' => 'Ο φάκελος δεν μπορεί να μπει μέσα στον εαυτό του.'], 422);
            }
            db()->transaction(function () use ($base, $from, $path): void {
                db()->query('UPDATE files SET folder = ? WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND folder = ?', [$path, ...$base, $from]);
                db()->query(
                    'UPDATE files SET folder = CONCAT(?, SUBSTRING(folder, ?)) WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND folder LIKE ?',
                    [$path, mb_strlen($from) + 1, ...$base, self::like($from) . '/%']
                );
                db()->query(
                    'UPDATE IGNORE file_folders SET path = CONCAT(?, SUBSTRING(path, ?)) WHERE tenant_id = ? AND entity_type = ? AND entity_id = ? AND (path = ? OR path LIKE ?)',
                    [$path, mb_strlen($from) + 1, ...$base, $from, self::like($from) . '/%']
                );
                db()->query('INSERT IGNORE INTO file_folders (tenant_id, entity_type, entity_id, path, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())', [...$base, $path, Auth::id()]);
            });
            json(['ok' => true, 'message' => 'Ο φάκελος μετονομάστηκε.']);
        }
        $this->need('files.upload');
        db()->query('INSERT IGNORE INTO file_folders (tenant_id, entity_type, entity_id, path, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())', [...$base, $path, Auth::id()]);
        json(['ok' => true, 'message' => 'Δημιουργήθηκε ο φάκελος «' . $path . '».', 'path' => $path]);
    }

    private static function like(string $s): string
    {
        return addcslashes($s, '%_\\');
    }
}

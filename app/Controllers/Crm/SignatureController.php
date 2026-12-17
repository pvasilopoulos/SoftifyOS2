<?php
declare(strict_types=1);

namespace App\Controllers\Crm;

use App\Core\Audit;
use App\Core\Session;
use App\Crm\Scope;
use App\Crm\Signatures;

/**
 * Λήψη / προβολή / ακύρωση υπογραφών σε παραστατικά (και σε όποια εγγραφή μπει στο Signatures::ENTITIES).
 *   POST /crm/signatures/{entity}/{id}   — νέα υπογραφή (JSON)
 *   GET  /crm/signatures/{id}/image      — η εικόνα (μόνο για όσους βλέπουν την εγγραφή)
 *   POST /crm/signatures/{id}/void       — ακύρωση (η εικόνα και το ιστορικό μένουν)
 */
final class SignatureController extends CrmController
{
    public function store(string $entity, string $id): void
    {
        $row = $this->record($entity, (int) $id);
        $tid = $this->tid();
        $type = (string) ($row['type'] ?? '');
        if ($entity === 'document' && $row['status'] === 'cancelled') {
            json(['ok' => false, 'error' => 'Δεν υπογράφεται ακυρωμένο παραστατικό.'], 422);
        }

        $name = $this->text(input('signer_name', ''), 150);
        $role = (string) input('role', 'customer');
        if ($name === '') {
            json(['ok' => false, 'error' => 'Συμπληρώστε το ονοματεπώνυμο του υπογράφοντος.', 'field' => 'signer_name'], 422);
        }
        if (!isset(Signatures::ROLES[$role])) {
            json(['ok' => false, 'error' => 'Μη έγκυρη ιδιότητα υπογράφοντος.'], 422);
        }
        $email = trim((string) input('signer_email', ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json(['ok' => false, 'error' => 'Μη έγκυρο email.', 'field' => 'signer_email'], 422);
        }
        if (input('consent') !== '1') {
            json(['ok' => false, 'error' => 'Χρειάζεται η επιβεβαίωση του υπογράφοντος.', 'field' => 'consent'], 422);
        }
        try {
            $bytes = Signatures::decodePng((string) input('image', ''));
        } catch (\InvalidArgumentException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        $lat = is_numeric(input('lat')) && abs((float) input('lat')) <= 90 ? round((float) input('lat'), 7) : null;
        $lng = is_numeric(input('lng')) && abs((float) input('lng')) <= 180 ? round((float) input('lng'), 7) : null;

        try {
            $path = Signatures::store($bytes, $tid);
        } catch (\RuntimeException $e) {
            json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
        $sid = (int) db()->insert('crm_signatures', [
            'tenant_id' => $tid, 'entity_type' => $entity, 'entity_id' => (int) $row['id'], 'role' => $role,
            'signer_name' => $name, 'signer_title' => $this->text(input('signer_title', ''), 150) ?: null,
            'signer_email' => $email !== '' ? mb_substr($email, 0, 190) : null,
            'path' => $path, 'image_sha256' => hash('sha256', $bytes),
            'doc_hash' => $entity === 'document' ? Signatures::documentHash($row) : null,
            'doc_number' => $row['number'] ?? null, 'doc_total' => $row['total'] ?? null,
            'lat' => $lat !== null && $lng !== null ? $lat : null, 'lng' => $lat !== null && $lng !== null ? $lng : null,
            'ip' => request_ip(), 'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
            'signed_by' => $this->userId(), 'signed_at' => now(),
        ]);

        $what = Signatures::docLabel($type) . ' ' . ($row['number'] ?? '#' . $row['id']);
        Audit::log("crm.{$type}_signed", 'Υπογραφή (' . Signatures::ROLES[$role][0] . '): ' . $name . ' — ' . $what, $type ?: $entity, (int) $row['id'],
            ['signature_id' => $sid, 'role' => $role, 'signer' => $name]);
        json(['ok' => true, 'id' => $sid, 'message' => 'Η υπογραφή αποθηκεύτηκε.']);
    }

    public function image(string $id): void
    {
        $sig = $this->signature((int) $id, false);
        $file = BASE_PATH . '/storage/' . $sig['path'];
        if (!is_file($file)) {
            abort(404);
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    public function void(string $id): void
    {
        $sig = $this->signature((int) $id, true);
        $back = $this->backUrl($sig);
        if ($sig['voided_at'] !== null) {
            is_ajax() ? json(['ok' => false, 'error' => 'Η υπογραφή έχει ήδη ακυρωθεί.'], 422) : redirect($back);
        }
        $reason = $this->text(input('reason', ''), 255);
        db()->update('crm_signatures', ['voided_at' => now(), 'voided_by' => $this->userId(), 'void_reason' => $reason ?: null], 'id = ? AND tenant_id = ?', [$sig['id'], $this->tid()]);
        $row = $sig['_row'];
        $type = (string) ($row['type'] ?? $sig['entity_type']);
        Audit::log("crm.{$type}_signature_voided", 'Ακύρωση υπογραφής: ' . $sig['signer_name'] . ' — ' . Signatures::docLabel($type) . ' ' . ($row['number'] ?? ''),
            $type, (int) $row['id'], ['signature_id' => (int) $sig['id'], 'reason' => $reason]);
        if (is_ajax()) {
            json(['ok' => true, 'message' => 'Η υπογραφή ακυρώθηκε.']);
        }
        Session::toast('success', 'Η υπογραφή ακυρώθηκε.');
        redirect($back);
    }

    /** Σελίδα της εγγραφής (για επιστροφή μετά από απλή φόρμα) */
    private function backUrl(array $sig): string
    {
        $row = $sig['_row'];
        return $sig['entity_type'] === 'document' ? '/crm/' . preg_replace('/[^a-z_]/', '', (string) $row['type']) . 's/' . (int) $row['id'] . '#signatures' : '/';
    }

    // ================================================================== βοηθητικά

    /** Η εγγραφή στην οποία ανήκει η υπογραφή, με έλεγχο οργανισμού, ορατότητας και δικαιώματος προβολής του τύπου της */
    private function record(string $entity, int $id): array
    {
        $def = Signatures::ENTITIES[$entity] ?? abort(404);
        [$table, $typeCol, $ownerCol] = $def;
        $row = $this->findScoped($table, $id, $ownerCol);
        if ($typeCol !== null && !can(Signatures::permPrefix((string) $row[$typeCol]) . '.view')) {
            abort(403, 'Δεν έχετε πρόσβαση σε αυτό το παραστατικό.');
        }
        return $row;
    }

    private function signature(int $id, bool $forWrite): array
    {
        $sig = db()->first('SELECT * FROM crm_signatures WHERE id = ? AND tenant_id = ?', [$id, $this->tid()]);
        if (!$sig || !isset(Signatures::ENTITIES[$sig['entity_type']])) {
            abort(404);
        }
        [$table, , $ownerCol] = Signatures::ENTITIES[$sig['entity_type']];
        // Η εικόνα μένει διαθέσιμη και για διαγραμμένα (soft) παραστατικά μόνο σε όσους τα έβλεπαν
        $row = db()->first("SELECT * FROM `{$table}` WHERE id = ? AND tenant_id = ?", [(int) $sig['entity_id'], $this->tid()]);
        if (!$row || ($ownerCol && !Scope::canSee($row[$ownerCol] ?? null))) {
            abort(404);
        }
        if (isset($row['type']) && !can(Signatures::permPrefix((string) $row['type']) . '.view')) {
            abort(404);
        }
        if ($forWrite && !empty($row['deleted_at'])) {
            abort(404);
        }
        $sig['_row'] = $row;
        return $sig;
    }

    private function text(mixed $v, int $max): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v)) ?? '');
        return mb_substr($s, 0, $max);
    }
}

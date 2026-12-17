<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Tenant;
use App\Files\Files;
use App\Files\UploadPolicy;

/**
 * Ρυθμίσεις → Αρχεία & ανεβάσματα.
 * Γενικοί κανόνες (settings.edit), κανόνες οργανισμού (org.settings) και φάκελος αποθήκευσης (μόνο super admin).
 */
final class UploadSettingsController extends Controller
{
    public function index(): void
    {
        $tid = (int) Tenant::id();
        view('settings/uploads', [
            'title'      => 'Αρχεία & ανεβάσματα',
            'global'     => UploadPolicy::global(),
            'tenant'     => $tid ? UploadPolicy::tenant() : null,
            'effective'  => $tid ? ['files' => UploadPolicy::effective('files'), 'messages' => UploadPolicy::effective('messages')] : null,
            'used'       => $tid ? UploadPolicy::usedBytes() : 0,
            'tenantName' => $tid ? (string) (Tenant::current()['name'] ?? '') : '',
            'serverMax'  => UploadPolicy::serverMax(),
            'root'       => UploadPolicy::storageRoot(),
            'rootOk'     => UploadPolicy::storageRoot() === '' || UploadPolicy::validateRoot(UploadPolicy::storageRoot()) === null,
            'canGlobal'  => UploadPolicy::canManageGlobal(),
            'canRoot'    => UploadPolicy::canManageRoot(),
            'canTenant'  => $tid && can('org.settings'),
            'seeGlobal'  => can('settings.view'),
            'blocked'    => Files::blockedExtensions(),
        ]);
    }

    /** POST /settings/uploads: γενικοί κανόνες πλατφόρμας */
    public function saveGlobal(): void
    {
        if (!UploadPolicy::canManageGlobal()) {
            abort(403);
        }
        $before = UploadPolicy::global();
        $in = (array) ($_POST['p'] ?? []);
        $in['quota_mb'] = $this->quotaMb($_POST['quota_value'] ?? '', $_POST['quota_unit'] ?? 'GB');
        $after = UploadPolicy::normalize($in);
        Settings::set('uploads_policy', UploadPolicy::encode($after));

        $changes = $this->diff($before, $after);
        if (UploadPolicy::canManageRoot() && array_key_exists('storage_root', $_POST)) {
            $root = rtrim(str_replace('\\', '/', trim((string) $_POST['storage_root'])), '/');
            if ($root !== UploadPolicy::storageRoot()) {
                if (($err = UploadPolicy::validateRoot($root)) !== null) {
                    Session::flash('_errors', ['storage_root' => $err]);
                    Session::flash('_old', ['storage_root' => $root]);
                    Session::toast('error', 'Ο φάκελος αποθήκευσης δεν άλλαξε. Οι υπόλοιπες ρυθμίσεις αποθηκεύτηκαν.');
                    $this->log($changes, 'Γενικοί κανόνες ανεβάσματος');
                    redirect('/settings/uploads#global');
                }
                $changes['storage_root'] = ['from' => UploadPolicy::storageRoot() ?: '(προεπιλογή)', 'to' => $root ?: '(προεπιλογή)'];
                Settings::set('uploads_storage_root', $root);
            }
        }
        UploadPolicy::flush();
        $this->log($changes, 'Γενικοί κανόνες ανεβάσματος');
        Session::toast('success', $changes ? 'Οι γενικοί κανόνες αποθηκεύτηκαν.' : 'Δεν υπήρχαν αλλαγές.');
        redirect('/settings/uploads#global');
    }

    /** POST /settings/uploads/organization: κανόνες του τρέχοντος οργανισμού (μόνο πιο αυστηροί) */
    public function saveTenant(): void
    {
        if (!Tenant::id() || !can('org.settings')) {
            abort(403);
        }
        $before = UploadPolicy::tenant();
        $in = (array) ($_POST['p'] ?? []);
        $in['quota_mb'] = $this->quotaMb($_POST['quota_value'] ?? '', $_POST['quota_unit'] ?? 'GB');
        $after = UploadPolicy::normalize($in, null, true);
        Tenant::setSetting('uploads_policy', UploadPolicy::encode($after));
        UploadPolicy::flush();
        $changes = $this->diff($before, $after);
        $this->log($changes, 'Κανόνες ανεβάσματος οργανισμού');
        Session::toast('success', $changes ? 'Οι κανόνες του οργανισμού αποθηκεύτηκαν.' : 'Δεν υπήρχαν αλλαγές.');
        redirect('/settings/uploads#org');
    }

    // ------------------------------------------------------------------

    private function quotaMb(mixed $value, mixed $unit): int
    {
        $v = (float) str_replace(',', '.', (string) $value);
        if ($v <= 0) {
            return 0;
        }
        return (int) round($unit === 'MB' ? $v : $v * 1024);
    }

    private function diff(array $before, array $after): array
    {
        $out = [];
        $flat = static function (array $p): array {
            $f = ['quota_mb' => (string) $p['quota_mb']];
            foreach (UploadPolicy::CONTEXTS as $ctx => $_) {
                foreach ($p[$ctx] as $k => $v) {
                    $f[$ctx . '.' . $k] = is_array($v) ? implode(', ', $v) : (string) $v;
                }
            }
            return $f;
        };
        $a = $flat($before);
        $b = $flat($after);
        foreach ($b as $k => $v) {
            if (($a[$k] ?? '') !== $v) {
                $out[$k] = ['from' => $a[$k] ?? '', 'to' => $v];
            }
        }
        return $out;
    }

    private function log(array $changes, string $label): void
    {
        if ($changes) {
            Audit::log('settings.uploads', $label, 'settings', null, $changes);
        }
    }
}

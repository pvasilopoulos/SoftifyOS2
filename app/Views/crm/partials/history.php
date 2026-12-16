<?php
/**
 * Ιστορικό εγγραφής (audit_logs) με φίλτρα: αναζήτηση, είδος, χρήστης, περίοδος, ομαδοποίηση ανά ημέρα.
 * @var array $history  audit_logs rows με user_name
 * @var ?string $auditUrl σύνδεσμος στην πλήρη καταγραφή (προαιρετικό)
 */
$auditUrl ??= null;
$labels = [
    'first_name' => 'Όνομα', 'last_name' => 'Επώνυμο', 'email' => 'Email', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό',
    'job_title' => 'Θέση', 'company_id' => 'Πελάτης', 'lifecycle' => 'Κύκλος ζωής', 'lead_score' => 'Lead score',
    'source_id' => 'Πηγή', 'owner_id' => 'Υπεύθυνος', 'city' => 'Πόλη', 'address' => 'Διεύθυνση', 'notes' => 'Σημειώσεις',
    'name' => 'Επωνυμία', 'vat_number' => 'ΑΦΜ', 'industry_id' => 'Κλάδος', 'website' => 'Website', 'title' => 'Τίτλος',
    'amount' => 'Ποσό', 'stage_id' => 'Στάδιο', 'pipeline_id' => 'Pipeline', 'expected_close' => 'Αναμ. κλείσιμο',
    'status' => 'Κατάσταση', 'probability' => 'Πιθανότητα', 'priority' => 'Προτεραιότητα', 'contact_id' => 'Επαφή',
    'tax_office' => 'ΔΟΥ', 'postal_code' => 'ΤΚ', 'country' => 'Χώρα', 'employees' => 'Εργαζόμενοι', 'annual_revenue' => 'Ετήσιος τζίρος',
    'description' => 'Περιγραφή', 'currency' => 'Νόμισμα', 'lost_reason' => 'Λόγος απώλειας', 'lost_reason_id' => 'Λόγος απώλειας', 'lost_note' => 'Σημείωση απώλειας', 'tags' => 'Ετικέτες',
    'trade_name' => 'Διακριτικός τίτλος', 'area_m2' => 'Εμβαδόν (m²)', 'capacity' => 'Χωρητικότητα', 'region_id' => 'Νομός', 'folder' => 'Φάκελος',
    'gemi_number' => 'Αρ. ΓΕΜΗ', 'legal_form' => 'Νομική μορφή', 'kad_code' => 'ΚΑΔ', 'kad_descr' => 'Περιγραφή ΚΑΔ', 'registry_status' => 'Κατάσταση μητρώου',
];
// Είδος ενέργειας από τον κωδικό της καταγραφής
$kinds = [
    'create' => ['Δημιουργία', 'plus', 'success'],
    'update' => ['Αλλαγή', 'edit', 'primary'],
    'delete' => ['Διαγραφή', 'trash', 'danger'],
    'file'   => ['Αρχεία', 'paperclip', 'info'],
    'ai'     => ['SoftiAI', 'sparkles', 'ai'],
    'reg'    => ['Μητρώο', 'database', 'info'],
    'mail'   => ['Email', 'mail', 'info'],
    'view'   => ['Προβολή', 'eye', 'muted'],
    'other'  => ['Άλλο', 'activity', 'muted'],
];
$kindOf = static function (string $a): string {
    return match (true) {
        str_starts_with($a, 'view.')                                      => 'view',
        str_starts_with($a, 'ai.')                                        => 'ai',
        str_contains($a, 'purge') || str_contains($a, 'deleted') || str_ends_with($a, '.delete') => 'delete',
        str_starts_with($a, 'file.')                                      => 'file',
        str_contains($a, 'registry')                                      => 'reg',
        str_contains($a, 'mail')                                          => 'mail',
        str_contains($a, 'created')                                       => 'create',
        str_contains($a, 'updated') || str_contains($a, 'changed') || str_contains($a, 'stage') || str_contains($a, 'status') => 'update',
        default                                                           => 'other',
    };
};
$val = static fn ($v) => is_scalar($v) && (string) $v !== '' ? (string) $v : '—';
$counts = array_fill_keys(array_keys($kinds), 0);
$users = [];
foreach ($history as $h) {
    $counts[$kindOf((string) $h['action'])]++;
    $users[$h['user_name'] ?? 'Σύστημα'] = true;
}
ksort($users);
$months = ['Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
$dayLabel = static function (string $d) use ($months): string {
    $t = strtotime($d);
    if ($d === date('Y-m-d')) {
        return 'Σήμερα';
    }
    if ($d === date('Y-m-d', strtotime('-1 day'))) {
        return 'Χθες';
    }
    return (int) date('j', $t) . ' ' . $months[(int) date('n', $t) - 1] . (date('Y', $t) !== date('Y') ? ' ' . date('Y', $t) : '');
};
?>
<div class="card hx" data-hx>
    <div class="card-header hx-header">
        <div>
            <h3>Ιστορικό αλλαγών</h3>
            <p class="muted small" data-hx-summary><?= count($history) ?> καταγραφές</p>
        </div>
        <div class="hx-head-actions">
            <?php if ($history): ?><button type="button" class="btn btn-ghost btn-sm" data-hx-export title="Εξαγωγή των εμφανιζόμενων σε CSV"><?= icon('download', 14) ?> <span>CSV</span></button><?php endif; ?>
            <?php if ($auditUrl && can('audit.view')): ?><a class="btn btn-ghost btn-sm" href="<?= e($auditUrl) ?>"><?= icon('activity', 14) ?> <span>Πλήρης καταγραφή</span></a><?php endif; ?>
        </div>
    </div>
    <?php if ($history): ?>
        <div class="hx-filters">
            <div class="hx-search">
                <?= icon('search', 15) ?>
                <input type="search" class="input input-sm" placeholder="Αναζήτηση σε περιγραφή, πεδία, τιμές…" data-hx-q aria-label="Αναζήτηση στο ιστορικό">
            </div>
            <div class="hx-kinds" role="group" aria-label="Είδος">
                <button type="button" class="active" data-hx-kind="">Όλα <b><?= count($history) - $counts['view'] ?></b></button>
                <?php foreach ($kinds as $k => [$label, $ic]): if (!$counts[$k] || $k === 'other') { continue; } ?>
                    <button type="button" data-hx-kind="<?= e($k) ?>"><?= icon($ic, 13) ?> <?= e($label) ?> <b><?= $counts[$k] ?></b></button>
                <?php endforeach; ?>
            </div>
            <div class="hx-selects">
                <select class="input input-sm" data-hx-user aria-label="Χρήστης">
                    <option value="">Όλοι οι χρήστες</option>
                    <?php foreach (array_keys($users) as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
                </select>
                <select class="input input-sm" data-hx-period aria-label="Περίοδος">
                    <option value="">Οποτεδήποτε</option>
                    <option value="1">Σήμερα</option>
                    <option value="7">Τελευταίες 7 ημέρες</option>
                    <option value="30">Τελευταίες 30 ημέρες</option>
                    <option value="90">Τελευταίοι 3 μήνες</option>
                </select>
                <label class="hx-toggle"><input type="checkbox" data-hx-fields> Μόνο με αλλαγές πεδίων</label>
                <?php if ($counts['view']): ?><label class="hx-toggle"><input type="checkbox" data-hx-views> Προβολές (<?= $counts['view'] ?>)</label><?php endif; ?>
                <button type="button" class="link-btn" data-hx-expand>Ανάπτυξη όλων</button>
            </div>
        </div>
        <ul class="hx-list" data-hx-list>
            <?php $lastDay = null; foreach ($history as $h):
                $meta = $h['meta'] ? (json_decode((string) $h['meta'], true) ?: []) : [];
                $kind = $kindOf((string) $h['action']);
                [$kLabel, $kIcon, $tone] = $kinds[$kind];
                $day = substr((string) $h['created_at'], 0, 10);
                $changes = is_array($meta['changes'] ?? null) ? $meta['changes'] : [];
                $user = $h['user_name'] ?? 'Σύστημα';
                $search = mb_strtolower($user . ' ' . $h['description'] . ' ' . implode(' ', array_map(static fn ($f, $c) => ($labels[$f] ?? $f) . ' ' . $val($c['from'] ?? null) . ' ' . $val($c['to'] ?? null), array_keys($changes), $changes)));
                if ($day !== $lastDay): $lastDay = $day; ?>
                    <li class="hx-day" data-hx-day="<?= e($day) ?>"><?= e($dayLabel($day)) ?></li>
                <?php endif; ?>
                <li class="hx-item" data-kind="<?= e($kind) ?>" data-user="<?= e($user) ?>" data-ts="<?= strtotime((string) $h['created_at']) ?>" data-day="<?= e($day) ?>"
                    data-fields="<?= count($changes) ?>" data-search="<?= e($search) ?>" data-desc="<?= e($h['description']) ?>" data-when="<?= e(format_date($h['created_at'])) ?>"<?= $kind === 'view' ? ' hidden' : '' ?>>
                    <span class="hx-icon tone-<?= e($tone) ?>" title="<?= e($kLabel) ?>"><?= icon($kIcon, 14) ?></span>
                    <div class="hx-body">
                        <div class="hx-line">
                            <span class="hx-desc"><?= e($h['description']) ?></span>
                            <time class="muted" datetime="<?= e($h['created_at']) ?>" title="<?= e(format_date($h['created_at'])) ?>"><?= e(date('H:i', strtotime((string) $h['created_at']))) ?></time>
                        </div>
                        <div class="hx-meta muted">
                            <span class="hx-user"><?= e($user) ?></span>
                            <span class="hx-kind"><?= e($kLabel) ?></span>
                            <?php if ($changes): ?>
                                <button type="button" class="hx-more" data-hx-toggle aria-expanded="<?= count($changes) <= 3 ? 'true' : 'false' ?>"><?= count($changes) ?> <?= count($changes) === 1 ? 'πεδίο' : 'πεδία' ?> <?= icon('chevron', 12) ?></button>
                            <?php endif; ?>
                        </div>
                        <?php if ($changes): ?>
                            <dl class="hx-changes"<?= count($changes) <= 3 ? '' : ' hidden' ?>>
                                <?php foreach ($changes as $field => $ch): ?>
                                    <div>
                                        <dt><?= e($labels[$field] ?? (str_starts_with((string) $field, 'cf.') ? substr((string) $field, 3) : $field)) ?></dt>
                                        <dd><del><?= e($val($ch['from'] ?? null)) ?></del><span class="hx-arrow">→</span><ins><?= e($val($ch['to'] ?? null)) ?></ins></dd>
                                    </div>
                                <?php endforeach; ?>
                            </dl>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="empty small" data-hx-empty hidden><p class="muted">Καμία καταγραφή με αυτά τα φίλτρα.</p><button type="button" class="link-btn" data-hx-reset>Καθαρισμός φίλτρων</button></div>
    <?php else: ?>
        <div class="empty small"><?= icon('clock', 24) ?><p class="muted">Δεν υπάρχει ιστορικό ακόμη.</p></div>
    <?php endif; ?>
</div>

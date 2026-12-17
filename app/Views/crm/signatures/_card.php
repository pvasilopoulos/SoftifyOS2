<?php
/**
 * Κάρτα «Υπογραφές» + παράθυρο λήψης υπογραφής, για κάθε εγγραφή του Signatures::ENTITIES.
 * @var string $entity       π.χ. 'document'
 * @var array  $row          η εγγραφή (για παραστατικό: crm_documents)
 * @var array  $signatures   όλες οι υπογραφές (και ακυρωμένες)
 * @var string $currentHash  αποτύπωμα της τρέχουσας μορφής (κενό αν δεν εφαρμόζεται)
 * @var ?string $acceptUrl   URL αποδοχής προσφοράς (αν επιτρέπεται τώρα), αλλιώς null
 * @var array  $defaults     προτεινόμενα στοιχεία υπογράφοντος ανά ρόλο: role => [name, title, email]
 */
use App\Crm\Signatures;

$canSign = can('crm.documents.sign') && ($row['status'] ?? '') !== 'cancelled' && empty($row['deleted_at']);
$active = array_values(array_filter($signatures, static fn ($s) => $s['voided_at'] === null));
$voided = array_values(array_filter($signatures, static fn ($s) => $s['voided_at'] !== null));
$kind = Signatures::docLabel((string) ($row['type'] ?? ''));
[$kindNom, $kindGen] = Signatures::docArticle((string) ($row['type'] ?? ''));
$modalId = 'sig-modal-' . (int) $row['id'];
?>
<div class="card sig-card no-print" id="signatures">
    <div class="card-header">
        <h3><?= icon('edit', 16) ?> Υπογραφές</h3>
        <?php if ($active): ?><span class="count"><?= count($active) ?></span><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$active): ?>
            <p class="muted small sig-empty">Δεν έχει υπογραφεί ακόμη.<?= $canSign ? ' Ο πελάτης μπορεί να υπογράψει εδώ, στην οθόνη (ποντίκι, δάχτυλο ή γραφίδα).' : '' ?></p>
        <?php endif; ?>
        <ul class="sig-list">
            <?php foreach ($active as $s): $stale = $currentHash !== '' && !Signatures::matches($s, $currentHash); ?>
                <li class="sig-item<?= $stale ? ' is-stale' : '' ?>">
                    <a class="sig-thumb" href="<?= url('/crm/signatures/' . (int) $s['id'] . '/image') ?>" target="_blank" rel="noopener" data-no-tab title="Άνοιγμα εικόνας">
                        <img src="<?= url('/crm/signatures/' . (int) $s['id'] . '/image') ?>" alt="Υπογραφή: <?= e($s['signer_name']) ?>" loading="lazy">
                    </a>
                    <div class="sig-meta">
                        <strong><?= e($s['signer_name']) ?></strong>
                        <span class="small muted"><?= e(Signatures::ROLES[$s['role']][0] ?? $s['role']) ?><?= $s['signer_title'] ? ' · ' . e($s['signer_title']) : '' ?></span>
                        <span class="small muted" title="Καταχωρίστηκε από <?= e($s['signed_by_name'] ?? '—') ?><?= $s['ip'] ? ' · IP ' . e($s['ip']) : '' ?>"><?= icon('clock', 12) ?> <?= e(format_date($s['signed_at'], 'd/m/Y H:i')) ?></span>
                        <?php if ($stale): ?>
                            <span class="sig-warn small"><?= icon('alert', 12) ?> <?= e($kindNom) ?> άλλαξε μετά την υπογραφή<?= $s['doc_total'] !== null ? ' (τότε σύνολο ' . e(money($s['doc_total'], $row['currency'] ?? 'EUR')) . ')' : '' ?>.</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($canSign): ?>
                        <form method="post" action="<?= url('/crm/signatures/' . (int) $s['id'] . '/void') ?>" class="sig-void">
                            <?= csrf_field() ?>
                            <button class="btn-icon" title="Ακύρωση υπογραφής" aria-label="Ακύρωση υπογραφής <?= e($s['signer_name']) ?>"
                                    data-confirm="Ακύρωση της υπογραφής του/της <?= e($s['signer_name']) ?>; Η εικόνα και το ιστορικό διατηρούνται."><?= icon('x', 14) ?></button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($voided): ?>
            <details class="sig-voided small">
                <summary class="muted">Ακυρωμένες υπογραφές (<?= count($voided) ?>)</summary>
                <ul>
                    <?php foreach ($voided as $s): ?>
                        <li><s><?= e($s['signer_name']) ?></s> · <?= e(format_date($s['signed_at'], 'd/m/Y H:i')) ?>
                            <span class="muted">— ακυρώθηκε <?= e(format_date($s['voided_at'], 'd/m/Y H:i')) ?><?= $s['voided_by_name'] ? ' από ' . e($s['voided_by_name']) : '' ?><?= $s['void_reason'] ? ': ' . e($s['void_reason']) : '' ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
        <?php if ($canSign): ?>
            <button type="button" class="btn btn-primary btn-block" data-modal-open="#<?= e($modalId) ?>" data-sig-open><?= icon('edit', 16) ?> Λήψη υπογραφής</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($canSign): ?>
<div class="modal sig-modal" id="<?= e($modalId) ?>" hidden>
    <form class="modal-box modal-form sig-form" data-sig-form data-action="<?= url('/crm/signatures/' . rawurlencode($entity) . '/' . (int) $row['id']) ?>"
          data-defaults="<?= e((string) json_encode($defaults, JSON_UNESCAPED_UNICODE)) ?>" novalidate>
        <div class="sig-head">
            <h3><?= icon('edit', 18) ?> Υπογραφή · <?= e($kind) ?> <span class="mono"><?= e($row['number'] ?? '') ?></span></h3>
            <button type="button" class="btn-icon" data-modal-close title="Κλείσιμο" aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
        </div>
        <?php if (isset($row['total'])): ?>
            <div class="sig-summary small"><span><?= e($kind) ?> <strong class="mono"><?= e($row['number']) ?></strong></span><span>Σύνολο <strong class="money"><?= e(money($row['total'], $row['currency'] ?? 'EUR')) ?></strong></span></div>
        <?php endif; ?>

        <div class="sig-roles" role="radiogroup" aria-label="Ιδιότητα υπογράφοντος">
            <?php foreach (Signatures::ROLES as $k => [$label]): ?>
                <label><input type="radio" name="role" value="<?= e($k) ?>" <?= $k === 'customer' ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
            <?php endforeach; ?>
        </div>
        <div class="form-grid">
            <div class="field">
                <label for="<?= e($modalId) ?>-name">Ονοματεπώνυμο <span class="req">*</span></label>
                <input class="input" id="<?= e($modalId) ?>-name" name="signer_name" maxlength="150" required autocomplete="name">
            </div>
            <div class="field">
                <label for="<?= e($modalId) ?>-title">Ιδιότητα / θέση</label>
                <input class="input" id="<?= e($modalId) ?>-title" name="signer_title" maxlength="150" placeholder="π.χ. Διαχειριστής">
            </div>
            <div class="field span-2">
                <label for="<?= e($modalId) ?>-email">Email <span class="muted small">(προαιρετικό)</span></label>
                <input class="input" type="email" id="<?= e($modalId) ?>-email" name="signer_email" maxlength="190" autocomplete="email">
            </div>
        </div>

        <div class="sig-pad-wrap">
            <canvas class="sig-pad" data-sig-pad aria-label="Περιοχή υπογραφής: υπογράψτε με το ποντίκι, το δάχτυλο ή γραφίδα" role="img"></canvas>
            <span class="sig-pad-hint" data-sig-hint aria-hidden="true">Υπογράψτε εδώ</span>
            <span class="sig-pad-line" aria-hidden="true"></span>
        </div>
        <div class="sig-pad-tools">
            <button type="button" class="btn btn-ghost btn-sm" data-sig-undo disabled><?= icon('back', 14) ?> Αναίρεση</button>
            <button type="button" class="btn btn-ghost btn-sm" data-sig-clear disabled><?= icon('trash', 14) ?> Καθαρισμός</button>
            <button type="button" class="btn btn-ghost btn-sm" data-sig-full title="Μεγαλύτερη περιοχή υπογραφής"><?= icon('layout', 14) ?> Μεγάλη οθόνη</button>
        </div>

        <label class="check sig-consent">
            <input type="checkbox" name="consent" value="1">
            <span>Ο υπογράφων επιβεβαιώνει ότι έλαβε γνώση <?= e($kindGen) ?> <strong class="mono"><?= e($row['number'] ?? '') ?></strong> και αποδέχεται το περιεχόμενό του.</span>
        </label>
        <?php if ($acceptUrl): ?>
            <label class="check sig-accept" data-sig-accept-wrap>
                <input type="checkbox" data-sig-accept checked>
                <span>Σήμανση της προσφοράς ως <strong>αποδεκτής</strong> μετά την υπογραφή του πελάτη</span>
            </label>
        <?php endif; ?>
        <p class="small sig-error" data-sig-error role="alert" hidden></p>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button type="submit" class="btn btn-primary" data-sig-save><?= icon('check', 16) ?> Αποθήκευση υπογραφής</button>
        </div>
    </form>
    <?php if ($acceptUrl): ?>
        <form method="post" action="<?= e($acceptUrl) ?>" data-sig-accept-form hidden><?= csrf_field() ?><input type="hidden" name="action" value="accept"></form>
    <?php endif; ?>
</div>
<?php endif; ?>

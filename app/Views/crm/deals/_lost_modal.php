<?php
/**
 * Modal «Χαμένη ευκαιρία» με υποχρεωτικό λόγο απώλειας.
 * @var array       $lostReasons  Lists::get('lost_reason')
 * @var string|null $action       URL φόρμας (καρτέλα). Στο board το υποβάλλει το JS μέσω /move.
 * @var string|null $dealTitle
 */
$action = $action ?? '';
?>
<div class="modal" id="lost-modal" hidden>
    <form class="modal-box modal-form" method="post" action="<?= e($action) ?>" data-lost-form>
        <?= csrf_field() ?>
        <div class="lost-modal-head">
            <span class="modal-icon"><?= icon('x', 22) ?></span>
            <div>
                <h3>Χαμένη ευκαιρία</h3>
                <p class="muted small" data-lost-title><?= e($dealTitle ?? '') ?></p>
            </div>
        </div>
        <div class="field">
            <label for="lost_reason_id">Λόγος απώλειας<?= $lostReasons ? ' <span class="req">*</span>' : '' ?></label>
            <?php if ($lostReasons): ?>
                <select class="input<?= invalid('lost_reason_id') ?>" id="lost_reason_id" name="lost_reason_id" required>
                    <option value="">— Επιλέξτε —</option>
                    <?php foreach ($lostReasons as $r): ?>
                        <option value="<?= (int) $r['id'] ?>"><?= e($r['label']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= field_error('lost_reason_id') ?>
            <?php else: ?>
                <p class="help">Δεν έχουν οριστεί λόγοι απώλειας στις ρυθμίσεις CRM.</p>
            <?php endif; ?>
        </div>
        <div class="field">
            <label for="lost_note">Σημείωση</label>
            <textarea class="input" id="lost_note" name="lost_note" rows="3" maxlength="255" placeholder="Τι μάθαμε; (προαιρετικά)"></textarea>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-danger" data-lost-submit><?= icon('x', 16) ?> Σήμανση ως χαμένη</button>
        </div>
    </form>
</div>

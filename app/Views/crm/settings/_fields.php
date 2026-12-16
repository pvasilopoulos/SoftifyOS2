<?php
/** @var array $fields  entity => [rows] */
$entities = App\Crm\CustomFields::ENTITIES;
$types = App\Crm\CustomFields::TYPES;
?>
<div data-panel="fields" hidden>
    <div data-subtabs-scope data-subtabs-prefix="fields">
        <div class="adm-intro">
            <div class="adm-subtabs" data-subtabs>
                <?php foreach ($entities as $ent => $label): ?>
                    <button type="button" data-subtab="<?= e($ent) ?>"><?= e($label) ?> <span class="count"><?= count($fields[$ent] ?? []) ?></span></button>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-primary" data-field-new><?= icon('plus', 16) ?> Νέο πεδίο</button>
        </div>

        <?php foreach ($entities as $ent => $label): $rows = $fields[$ent] ?? []; ?>
            <div class="card" data-subpanel="<?= e($ent) ?>" hidden>
                <div class="card-header">
                    <h3>Πεδία: <?= e($label) ?></h3>
                    <span class="muted small">Εμφανίζονται στις φόρμες με αυτή τη σειρά · σύρετε για αλλαγή</span>
                </div>
                <div class="table-wrap">
                    <table class="table adm-table">
                        <thead>
                        <tr>
                            <th class="col-check"></th>
                            <th>Πεδίο</th>
                            <th>Τύπος</th>
                            <th class="hide-mobile">Ιδιότητες</th>
                            <th class="hide-mobile text-right">Τιμές</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody data-sortable data-sort-url="<?= url('/crm/settings/fields/order') ?>" data-sort-extra="<?= e(json_encode(['entity' => $ent])) ?>">
                        <?php foreach ($rows as $f): $fid = (int) $f['id']; ?>
                            <tr data-sort-id="<?= $fid ?>" class="<?= (int) $f['active'] === 1 ? '' : 'adm-inactive' ?>">
                                <td class="col-check"><span class="adm-handle" data-drag-handle title="Σύρετε"><?= icon('drag', 16) ?></span></td>
                                <td>
                                    <strong><?= e($f['label']) ?></strong>
                                    <div class="small muted"><code class="mono"><?= e($f['field_key']) ?></code><?= $f['help'] ? ' · ' . e($f['help']) : '' ?></div>
                                </td>
                                <td>
                                    <span class="badge badge-muted"><?= e($types[$f['type']] ?? $f['type']) ?></span>
                                    <?php if ($f['options']): ?>
                                        <div class="small muted adm-ellipsis" title="<?= e(implode(', ', $f['options'])) ?>"><?= e(implode(', ', array_slice($f['options'], 0, 4))) ?><?= count($f['options']) > 4 ? ' +' . (count($f['options']) - 4) : '' ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="hide-mobile">
                                    <div class="chips">
                                        <?php if ((int) $f['required'] === 1): ?><span class="badge badge-warning">Υποχρεωτικό</span><?php endif; ?>
                                        <?php if ((int) $f['show_in_list'] === 1): ?><span class="badge badge-info">Στη λίστα</span><?php endif; ?>
                                        <?php if ((int) $f['active'] !== 1): ?><span class="badge badge-muted">Ανενεργό</span><?php endif; ?>
                                    </div>
                                </td>
                                <td class="hide-mobile text-right"><?= number_el($f['uses']) ?></td>
                                <td class="text-right nowrap">
                                    <div class="row-actions">
                                        <button type="button" class="btn-icon" title="Επεξεργασία" data-field-edit="<?= e(json_encode([
                                            'action' => url("/crm/settings/fields/{$fid}"), 'entity' => $ent, 'label' => $f['label'], 'field_key' => $f['field_key'],
                                            'type' => $f['type'], 'options' => implode("\n", $f['options']), 'help' => (string) $f['help'],
                                            'required' => (int) $f['required'], 'show_in_list' => (int) $f['show_in_list'], 'active' => (int) $f['active'],
                                        ], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('edit', 15) ?></button>
                                        <form method="post" action="<?= url("/crm/settings/fields/{$fid}/delete") ?>">
                                            <?= csrf_field() ?>
                                            <button class="btn-icon danger" title="Διαγραφή" data-confirm="Να διαγραφεί το πεδίο «<?= e($f['label']) ?>»;<?= (int) $f['uses'] ? ' Θα χαθούν οριστικά ' . (int) $f['uses'] . ' αποθηκευμένες τιμές.' : '' ?>"><?= icon('trash', 15) ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!$rows): ?>
                    <div class="empty">
                        <?= icon('list', 32) ?>
                        <h3>Δεν υπάρχουν πεδία για <?= e(mb_strtolower($label)) ?></h3>
                        <p>Προσθέστε δικά σας πεδία, π.χ. «Λήξη συμβολαίου», «Αριθμός καταστημάτων», «Κανάλι».</p>
                        <button type="button" class="btn btn-primary" data-field-new><?= icon('plus', 16) ?> Νέο πεδίο</button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="modal" id="field-modal" hidden>
    <form class="modal-box modal-form adm-modal-wide" method="post" action="<?= url('/crm/settings/fields') ?>" data-ajax-form data-field-form
          data-create-action="<?= url('/crm/settings/fields') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="entity" value="contact" data-fm-entity>
        <h3 data-fm-title>Νέο πεδίο</h3>
        <p class="muted small" data-fm-subtitle></p>
        <div class="form-grid">
            <div class="field">
                <label for="fm-label">Ετικέτα <span class="req">*</span></label>
                <input class="input" id="fm-label" name="label" maxlength="100" required placeholder="π.χ. Λήξη συμβολαίου">
                <div class="field-error" data-error-for="label" hidden></div>
            </div>
            <div class="field">
                <label for="fm-key">Κλειδί</label>
                <input class="input mono" id="fm-key" name="field_key" maxlength="50" pattern="[a-z][a-z0-9_]*" placeholder="συμπληρώνεται αυτόματα" data-fm-key>
                <div class="help" data-fm-key-help>Χρησιμοποιείται στο API / webhooks. Δεν αλλάζει μετά τη δημιουργία.</div>
                <div class="field-error" data-error-for="field_key" hidden></div>
            </div>
            <div class="field">
                <label for="fm-type">Τύπος</label>
                <select class="input" id="fm-type" name="type" data-fm-type>
                    <?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <div class="help" data-fm-type-help hidden>Η αλλαγή τύπου δεν μετατρέπει τις υπάρχουσες τιμές.</div>
            </div>
            <div class="field">
                <label for="fm-help">Βοηθητικό κείμενο</label>
                <input class="input" id="fm-help" name="help" maxlength="190" placeholder="Εμφανίζεται κάτω από το πεδίο">
            </div>
            <div class="field span-2" data-fm-options hidden>
                <label for="fm-options">Επιλογές <span class="req">*</span></label>
                <textarea class="input" id="fm-options" name="options" rows="5" placeholder="Μία επιλογή ανά γραμμή"></textarea>
                <div class="field-error" data-error-for="options" hidden></div>
            </div>
        </div>
        <div class="adm-switches">
            <label class="switch-row">
                <span>Υποχρεωτικό<small>Δεν αποθηκεύεται η φόρμα χωρίς τιμή</small></span>
                <span class="switch"><input type="checkbox" name="required" value="1"><i></i></span>
            </label>
            <label class="switch-row">
                <span>Στήλη στη λίστα<small>Εμφάνιση στον πίνακα εγγραφών</small></span>
                <span class="switch"><input type="checkbox" name="show_in_list" value="1"><i></i></span>
            </label>
            <label class="switch-row">
                <span>Ενεργό<small>Τα ανενεργά πεδία κρύβονται αλλά κρατούν τις τιμές τους</small></span>
                <input type="hidden" name="active" value="0">
                <span class="switch"><input type="checkbox" name="active" value="1" checked><i></i></span>
            </label>
        </div>
        <div class="alert alert-danger" data-form-error hidden></div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
        </div>
    </form>
</div>

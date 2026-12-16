<?php
/** @var array $tags  (id, name, color, uses) */
?>
<div data-panel="tags" hidden>
    <div class="card">
        <div class="toolbar">
            <div class="search-box">
                <?= icon('search', 16) ?>
                <input class="input" type="search" placeholder="Αναζήτηση ετικέτας…" data-filter-rows="#tags-table">
            </div>
            <form class="adm-inline adm-push" method="post" action="<?= url('/crm/settings/tags') ?>">
                <?= csrf_field() ?>
                <input type="color" class="adm-color" name="color" value="#6366f1" aria-label="Χρώμα">
                <input class="input input-sm" name="name" placeholder="Νέα ετικέτα" maxlength="50" required>
                <button class="btn btn-primary btn-sm"><?= icon('plus', 14) ?> Προσθήκη</button>
            </form>
        </div>
        <div class="table-wrap" id="tags-table">
            <table class="table adm-table">
                <thead>
                <tr>
                    <th>Ετικέτα</th>
                    <th class="hide-mobile">Προεπισκόπηση</th>
                    <th class="text-right">Χρήσεις</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tags as $t): $tgid = (int) $t['id']; ?>
                    <tr data-filter-text="<?= e($t['name']) ?>">
                        <td>
                            <form class="adm-inline" method="post" action="<?= url("/crm/settings/tags/{$tgid}") ?>" data-inline-save>
                                <?= csrf_field() ?>
                                <input type="color" class="adm-color" name="color" value="<?= e($t['color']) ?>" aria-label="Χρώμα">
                                <input class="input input-sm" name="name" value="<?= e($t['name']) ?>" maxlength="50" required aria-label="Όνομα">
                            </form>
                        </td>
                        <td class="hide-mobile"><span class="tag" style="--c:<?= e($t['color']) ?>" data-tag-preview><?= e($t['name']) ?></span></td>
                        <td class="text-right"><?= number_el($t['uses']) ?></td>
                        <td class="text-right nowrap">
                            <div class="row-actions">
                                <?php if (count($tags) > 1): ?>
                                    <button type="button" class="btn-icon" title="Συγχώνευση σε άλλη ετικέτα"
                                            data-tag-merge="<?= e(json_encode(['id' => $tgid, 'name' => $t['name'], 'uses' => (int) $t['uses'], 'action' => url("/crm/settings/tags/{$tgid}/merge")], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('swap', 15) ?></button>
                                <?php endif; ?>
                                <form method="post" action="<?= url("/crm/settings/tags/{$tgid}/delete") ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn-icon danger" title="Διαγραφή" data-confirm="Να διαγραφεί η ετικέτα «<?= e($t['name']) ?>»;<?= (int) $t['uses'] ? ' Θα αφαιρεθεί από ' . (int) $t['uses'] . ' εγγραφές.' : '' ?>"><?= icon('trash', 15) ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$tags): ?>
            <div class="empty"><?= icon('tag', 32) ?><h3>Δεν υπάρχουν ετικέτες</h3><p>Οι ετικέτες δημιουργούνται και αυτόματα όταν τις γράφετε σε επαφές, πελάτες και ευκαιρίες.</p></div>
        <?php endif; ?>
    </div>
</div>

<div class="modal" id="tag-merge" hidden>
    <form class="modal-box modal-form" method="post" action="" data-tag-merge-form>
        <?= csrf_field() ?>
        <h3>Συγχώνευση ετικέτας</h3>
        <p class="muted small">Όλες οι εγγραφές με την «<strong data-tm-name></strong>» θα πάρουν την ετικέτα προορισμού και η «<span data-tm-name></span>» θα διαγραφεί.</p>
        <div class="field">
            <label for="tm-target">Συγχώνευση σε</label>
            <select class="input" id="tm-target" name="target_id" required data-tm-target>
                <?php foreach ($tags as $t): ?><option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?> (<?= (int) $t['uses'] ?>)</option><?php endforeach; ?>
            </select>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('swap', 16) ?> Συγχώνευση</button>
        </div>
    </form>
</div>

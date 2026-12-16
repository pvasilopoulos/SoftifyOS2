<?php
/** @var array $pipelines, $stages, $kinds */
$kindBadge = ['open' => 'badge-info', 'won' => 'badge-success', 'lost' => 'badge-danger'];
?>
<div data-panel="pipelines" hidden>
    <div class="adm-intro">
        <p class="muted">Κάθε pipeline χρειάζεται τουλάχιστον ένα <strong>ανοιχτό</strong>, ένα <strong>κερδισμένο</strong> και ένα <strong>χαμένο</strong> στάδιο.
            Σύρετε τα στάδια για να αλλάξετε τη σειρά τους — οι αλλαγές αποθηκεύονται αυτόματα.</p>
        <button type="button" class="btn btn-primary" data-modal-open="#pipeline-new"><?= icon('plus', 16) ?> Νέο pipeline</button>
    </div>

    <div class="stack">
        <?php foreach ($pipelines as $p): $pid = (int) $p['id']; $pStages = $stages[$pid] ?? []; ?>
            <div class="card adm-pipeline" id="pipeline-<?= $pid ?>">
                <div class="card-header adm-pipeline-head">
                    <form class="adm-inline" method="post" action="<?= url("/crm/settings/pipelines/{$pid}") ?>" data-inline-save>
                        <?= csrf_field() ?>
                        <?= icon('columns', 18) ?>
                        <input class="input adm-title-input" name="name" value="<?= e($p['name']) ?>" maxlength="100" required aria-label="Όνομα pipeline">
                    </form>
                    <div class="adm-head-meta">
                        <?php if ((int) $p['is_default'] === 1): ?>
                            <span class="badge badge-success"><?= icon('star', 12) ?> Προεπιλογή</span>
                        <?php endif; ?>
                        <span class="badge badge-muted" title="Ενεργές ευκαιρίες"><?= icon('target', 12) ?> <?= (int) $p['deals'] ?> ευκαιρίες</span>
                        <div class="dropdown" data-dropdown>
                            <button type="button" class="btn-icon" data-dropdown-toggle aria-label="Ενέργειες"><?= icon('more', 18) ?></button>
                            <div class="dropdown-menu">
                                <?php if ((int) $p['is_default'] !== 1): ?>
                                    <form method="post" action="<?= url("/crm/settings/pipelines/{$pid}/default") ?>">
                                        <?= csrf_field() ?>
                                        <button><?= icon('star', 15) ?> Ορισμός ως προεπιλογή</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (can('crm.deals.view')): ?>
                                    <a href="<?= url('/crm/deals', ['pipeline' => $pid]) ?>"><?= icon('target', 15) ?> Προβολή ευκαιριών</a>
                                <?php endif; ?>
                                <?php if ((int) $p['is_default'] !== 1 && (int) $p['deals_all'] === 0 && count($pipelines) > 1): ?>
                                    <form method="post" action="<?= url("/crm/settings/pipelines/{$pid}/delete") ?>">
                                        <?= csrf_field() ?>
                                        <button class="danger" data-confirm="Να διαγραφεί το pipeline «<?= e($p['name']) ?>» και τα στάδιά του;"><?= icon('trash', 15) ?> Διαγραφή pipeline</button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" disabled class="muted" title="<?= (int) $p['is_default'] === 1 ? 'Το προεπιλεγμένο pipeline δεν διαγράφεται' : 'Διαγράφεται μόνο pipeline χωρίς ευκαιρίες' ?>"><?= icon('lock', 15) ?> Διαγραφή μη διαθέσιμη</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="adm-stage-cols" aria-hidden="true">
                    <span></span><span>Χρώμα</span><span>Στάδιο</span><span>Πιθανότητα</span><span>Είδος</span><span>Αδράνεια</span><span>Ευκ.</span><span></span>
                </div>
                <ul class="adm-sortable adm-stages" data-sortable data-sort-url="<?= url("/crm/settings/pipelines/{$pid}/stages/order") ?>">
                    <?php foreach ($pStages as $s): $sid = (int) $s['id'];
                        $siblings = array_values(array_map(static fn ($x) => ['id' => (int) $x['id'], 'name' => $x['name'], 'kind' => $x['kind']], array_filter($pStages, static fn ($x) => (int) $x['id'] !== $sid)));
                        ?>
                        <li class="adm-stage" data-sort-id="<?= $sid ?>" style="--c:<?= e($s['color']) ?>">
                            <span class="adm-handle" data-drag-handle title="Σύρετε για αλλαγή σειράς"><?= icon('drag', 16) ?></span>
                            <form class="adm-stage-form" method="post" action="<?= url("/crm/settings/stages/{$sid}") ?>" data-inline-save>
                                <?= csrf_field() ?>
                                <input type="color" class="adm-color" name="color" value="<?= e($s['color']) ?>" aria-label="Χρώμα">
                                <input class="input input-sm" name="name" value="<?= e($s['name']) ?>" maxlength="100" required aria-label="Όνομα σταδίου">
                                <label class="adm-num" title="Πιθανότητα κλεισίματος"><input class="input input-sm" type="number" name="probability" min="0" max="100" value="<?= (int) $s['probability'] ?>" required><span>%</span></label>
                                <select class="input input-sm adm-kind kind-<?= e($s['kind']) ?>" name="kind" aria-label="Είδος">
                                    <?php foreach ($kinds as $k => $label): ?>
                                        <option value="<?= e($k) ?>" <?= $s['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label class="adm-num" title="Ημέρες χωρίς κίνηση μέχρι η ευκαιρία να σημανθεί ως «σε αδράνεια»"><input class="input input-sm" type="number" name="rotting_days" min="1" max="365" value="<?= e($s['rotting_days']) ?>" placeholder="—"><span>ημ.</span></label>
                                <noscript><button class="btn btn-sm">OK</button></noscript>
                            </form>
                            <span class="count" title="Ευκαιρίες στο στάδιο"><?= (int) $s['deals'] ?></span>
                            <button type="button" class="btn-icon danger" title="Διαγραφή σταδίου"
                                    data-stage-delete="<?= e(json_encode(['action' => url("/crm/settings/stages/{$sid}/delete"), 'name' => $s['name'], 'deals' => (int) $s['deals_all'], 'siblings' => $siblings], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('trash', 15) ?></button>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <form class="adm-add-row" method="post" action="<?= url("/crm/settings/pipelines/{$pid}/stages") ?>">
                    <?= csrf_field() ?>
                    <span class="adm-handle muted"><?= icon('plus', 16) ?></span>
                    <input type="color" class="adm-color" name="color" value="#6366f1" aria-label="Χρώμα">
                    <input class="input input-sm" name="name" placeholder="Νέο στάδιο…" maxlength="100" required>
                    <label class="adm-num"><input class="input input-sm" type="number" name="probability" min="0" max="100" value="50" required><span>%</span></label>
                    <select class="input input-sm" name="kind">
                        <?php foreach ($kinds as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                    <label class="adm-num"><input class="input input-sm" type="number" name="rotting_days" min="1" max="365" placeholder="—"><span>ημ.</span></label>
                    <button class="btn btn-ghost btn-sm"><?= icon('plus', 14) ?> Προσθήκη</button>
                </form>
            </div>
        <?php endforeach; ?>
        <?php if (!$pipelines): ?>
            <div class="card"><div class="empty"><?= icon('columns', 32) ?><h3>Δεν υπάρχουν pipelines</h3><p>Δημιουργήστε το πρώτο pipeline πωλήσεων.</p></div></div>
        <?php endif; ?>
    </div>
</div>

<div class="modal" id="pipeline-new" hidden>
    <form class="modal-box modal-form" method="post" action="<?= url('/crm/settings/pipelines') ?>">
        <?= csrf_field() ?>
        <h3>Νέο pipeline</h3>
        <p class="muted small">Π.χ. ξεχωριστή διαδικασία για συνδρομές, έργα ή συνεργάτες.</p>
        <div class="field">
            <label for="pl-name">Όνομα <span class="req">*</span></label>
            <input class="input" id="pl-name" name="name" maxlength="100" required placeholder="π.χ. Ανανεώσεις συμβολαίων">
        </div>
        <div class="field">
            <label for="pl-copy">Στάδια</label>
            <select class="input" id="pl-copy" name="copy_from">
                <option value="">Βασικά στάδια (Νέα → Σε εξέλιξη → Πρόταση → Κερδισμένη / Χαμένη)</option>
                <?php foreach ($pipelines as $p): ?>
                    <option value="<?= (int) $p['id'] ?>">Αντιγραφή από «<?= e($p['name']) ?>»</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('plus', 16) ?> Δημιουργία</button>
        </div>
    </form>
</div>

<div class="modal" id="stage-delete" hidden>
    <form class="modal-box modal-form" method="post" action="" data-stage-delete-form>
        <?= csrf_field() ?>
        <h3>Διαγραφή σταδίου «<span data-sd-name></span>»</h3>
        <p class="muted small" data-sd-info></p>
        <div class="field" data-sd-target-wrap hidden>
            <label for="sd-target">Μεταφορά ευκαιριών στο στάδιο <span class="req">*</span></label>
            <select class="input" id="sd-target" name="target_stage_id" data-sd-target></select>
            <div class="help">Οι ευκαιρίες παίρνουν την κατάσταση του νέου σταδίου (ανοιχτή / κερδισμένη / χαμένη).</div>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-danger"><?= icon('trash', 16) ?> Διαγραφή</button>
        </div>
    </form>
</div>

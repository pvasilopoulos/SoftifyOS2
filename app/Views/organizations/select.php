<div class="page-header">
    <div>
        <h1>Οι οργανισμοί μου</h1>
        <p class="subtitle">Κάθε οργανισμός έχει τα δικά του δεδομένα CRM, μέλη, ρόλους και ρυθμίσεις.</p>
    </div>
    <?php if ($canCreate): ?>
        <div class="actions"><button class="btn btn-primary btn-icon-only" data-modal-open="#new-org" title="Νέος οργανισμός" aria-label="Νέος οργανισμός"><?= icon('plus', 16) ?></button></div>
    <?php endif; ?>
</div>

<?php if ($orgs): ?>
    <div class="org-grid">
        <?php foreach ($orgs as $o): $isCurrent = (int) $o['id'] === (int) $current; ?>
            <div class="card">
                <div class="org-card">
                    <span class="tenant-dot" style="--c:<?= e($o['color']) ?>"><?= e(mb_strtoupper(mb_substr($o['name'], 0, 1))) ?></span>
                    <div style="flex:1;min-width:0">
                        <strong><?= e($o['name']) ?></strong>
                        <div class="small muted"><?= e($o['slug']) ?> · <span class="badge badge-muted plan-badge"><?= e($o['plan']) ?></span></div>
                        <div class="chips mt-sm">
                            <?php if ($o['role_label']): ?><span class="role-chip" style="--rc:<?= e($o['role_color']) ?>"><?= e($o['role_label']) ?></span><?php endif; ?>
                            <?php if ($o['is_owner']): ?><span class="badge badge-warning"><?= icon('star', 11) ?> Ιδιοκτήτης</span><?php endif; ?>
                            <?php if ($o['status'] !== 'active'): ?><span class="badge badge-danger">Σε αναστολή</span><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="card-footer flex gap" style="justify-content:space-between;align-items:center">
                    <span class="small muted"><?= (int) $o['members'] ?> μέλη · <?= (int) $o['contacts'] ?> επαφές</span>
                    <?php if ($isCurrent): ?>
                        <span class="badge badge-success"><?= icon('check', 11) ?> Τρέχων</span>
                    <?php elseif ($o['status'] === 'active'): ?>
                        <form method="post" action="<?= url('/organizations/switch') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="tenant_id" value="<?= (int) $o['id'] ?>">
                            <button class="btn btn-primary btn-sm"><?= icon('swap', 14) ?> Μετάβαση</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card">
        <div class="empty">
            <?= icon('briefcase', 36) ?>
            <h3>Δεν ανήκετε σε κανέναν οργανισμό</h3>
            <p class="muted">Ζητήστε από τον διαχειριστή του οργανισμού σας να σας προσθέσει ως μέλος<?= $canCreate ? ' ή δημιουργήστε έναν νέο' : '' ?>.</p>
            <?php if ($canCreate): ?><button class="btn btn-primary" data-modal-open="#new-org"><?= icon('plus', 16) ?> Νέος οργανισμός</button><?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($canCreate): ?>
<div class="modal" id="new-org" hidden <?= error_for('name') ? 'data-auto-open="#new-org"' : '' ?>>
    <form class="modal-box modal-form" method="post" action="<?= url('/organizations') ?>">
        <?= csrf_field() ?>
        <h3>Νέος οργανισμός</h3>
        <p class="muted">Θα γίνετε ιδιοκτήτης. Δημιουργούνται αυτόματα pipeline πωλήσεων, λίστες και βασικοί αυτοματισμοί.</p>
        <div class="field">
            <label for="org_name">Επωνυμία</label>
            <input class="input<?= invalid('name') ?>" id="org_name" name="name" value="<?= e(old('name')) ?>" required maxlength="150" placeholder="π.χ. Acme Α.Ε.">
            <?= field_error('name') ?>
        </div>
        <div class="field">
            <label for="org_color">Χρώμα</label>
            <input type="color" id="org_color" name="color" value="#6366f1">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
            <button class="btn btn-primary"><?= icon('check', 16) ?> Δημιουργία</button>
        </div>
    </form>
</div>
<?php endif; ?>

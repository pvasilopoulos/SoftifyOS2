<?php
$editing = $user !== null;
$val = static fn (string $k, mixed $d = '') => old($k, $editing ? ($user[$k] ?? $d) : $d);
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($editing ? "/users/{$user['id']}" : '/users') ?>"><?= icon('back', 14) ?> Πίσω</a>
        <h1><?= $editing ? 'Επεξεργασία χρήστη' : 'Νέος χρήστης' ?></h1>
        <?php if ($editing): ?><p class="subtitle"><?= e($user['email']) ?></p><?php endif; ?>
    </div>
</div>

<form method="post" action="<?= url($editing ? "/users/{$user['id']}" : '/users') ?>" class="grid grid-3-1" autocomplete="off">
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="name">Ονοματεπώνυμο *</label>
                    <input class="input<?= invalid('name') ?>" id="name" name="name" value="<?= e($val('name')) ?>" required>
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="email">Email *</label>
                    <input class="input<?= invalid('email') ?>" type="email" id="email" name="email" value="<?= e($val('email')) ?>" required>
                    <?= field_error('email') ?>
                </div>
                <div class="field">
                    <label for="username">Username</label>
                    <input class="input<?= invalid('username') ?>" id="username" name="username" value="<?= e($val('username')) ?>" placeholder="προαιρετικό">
                    <?= field_error('username') ?>
                </div>
                <div class="field">
                    <label for="job_title">Θέση</label>
                    <input class="input<?= invalid('job_title') ?>" id="job_title" name="job_title" value="<?= e($val('job_title')) ?>">
                    <?= field_error('job_title') ?>
                </div>
                <div class="field">
                    <label for="phone">Τηλέφωνο</label>
                    <input class="input<?= invalid('phone') ?>" id="phone" name="phone" value="<?= e($val('phone')) ?>">
                    <?= field_error('phone') ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>Κωδικός πρόσβασης</h3>
                <?php if ($editing): ?><span class="muted small">Αφήστε κενό για να μην αλλάξει</span><?php endif; ?>
            </div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="password">Κωδικός <?= $editing ? '' : '*' ?></label>
                    <div class="input-group">
                        <input class="input<?= invalid('password') ?>" type="password" id="password" name="password" autocomplete="new-password" data-strength <?= $editing ? '' : 'required' ?>>
                        <button type="button" class="input-addon" data-generate-password title="Δημιουργία ισχυρού κωδικού"><?= icon('refresh', 16) ?></button>
                        <button type="button" class="input-addon" data-password-toggle="password" title="Εμφάνιση"><?= icon('eye', 16) ?></button>
                    </div>
                    <div class="strength"><span></span></div>
                    <div class="help"><?= e(App\Core\SecurityPolicy::passwordHint()) ?></div>
                    <?= field_error('password') ?>
                </div>
                <div class="field">
                    <label for="password_confirmation">Επιβεβαίωση</label>
                    <input class="input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password">
                </div>
                <label class="check span-2">
                    <input type="checkbox" name="must_change_password" value="1" <?= $val('must_change_password', $editing ? 0 : 1) ? 'checked' : '' ?>>
                    <span>Υποχρεωτική αλλαγή κωδικού στην επόμενη σύνδεση</span>
                </label>
            </div>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Κατάσταση</h3></div>
            <div class="card-body">
                <div class="radio-cards">
                    <?php foreach (['active' => ['Ενεργός', 'Μπορεί να συνδεθεί'], 'pending' => ['Σε αναμονή', 'Περιμένει έγκριση'], 'suspended' => ['Σε αναστολή', 'Χωρίς πρόσβαση']] as $k => [$label, $hint]): ?>
                        <label class="radio-card">
                            <input type="radio" name="status" value="<?= $k ?>" <?= $val('status', 'active') === $k ? 'checked' : '' ?>>
                            <span><strong><?= e($label) ?></strong><small><?= e($hint) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php if (!$editing && can('users.assign_roles')): ?>
        <div class="card">
            <div class="card-header"><h3>Ρόλοι</h3></div>
            <div class="card-body">
                <?php $oldRoles = array_map('intval', (array) old('roles', [])); ?>
                <?php foreach ($roles as $r): ?>
                    <label class="check role-check">
                        <input type="checkbox" name="roles[]" value="<?= (int) $r['id'] ?>" <?= in_array((int) $r['id'], $oldRoles, true) || (!$oldRoles && $r['name'] === setting('default_role', 'user')) ? 'checked' : '' ?>>
                        <span class="role-chip" style="--rc:<?= e($r['color']) ?>"><?= e($r['label']) ?></span>
                        <small class="muted">βαθμ. <?= (int) $r['level'] ?></small>
                    </label>
                <?php endforeach; ?>
                <p class="help">Εμφανίζονται μόνο ρόλοι χαμηλότερης βαθμίδας από τη δική σας.</p>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($departments)): ?>
        <div class="card">
            <div class="card-header"><h3>Τμήματα</h3></div>
            <div class="card-body">
                <input type="hidden" name="departments_present" value="1">
                <?php $selDepts = array_map('intval', (array) old('departments', $userDepartments ?? [])); ?>
                <?php foreach ($departments as $d): ?>
                    <label class="check role-check">
                        <input type="checkbox" name="departments[]" value="<?= (int) $d['id'] ?>" <?= in_array((int) $d['id'], $selDepts, true) ? 'checked' : '' ?>>
                        <span class="role-chip" style="--rc:<?= e($d['color']) ?>"><?= e($d['name']) ?></span>
                        <?php if (!(int) $d['active']): ?><small class="muted">ανενεργό</small><?php endif; ?>
                    </label>
                <?php endforeach; ?>
                <p class="help">Τμήματα υποστήριξης του οργανισμού στα οποία ανήκει ο χρήστης (βλέπει και αναλαμβάνει τα tickets τους).</p>
            </div>
        </div>
        <?php endif; ?>

        <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 16) ?> <?= $editing ? 'Αποθήκευση αλλαγών' : 'Δημιουργία χρήστη' ?></button>
    </div>
</form>

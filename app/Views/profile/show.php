<?php
$val = static fn (string $k) => old($k, $user[$k] ?? '');
$grouped = [];
foreach ($permissions as $p) {
    if ($explain[$p['name']]['granted'] || $explain[$p['name']]['denied_by']) {
        $grouped[$p['module']][] = $p;
    }
}
?>
<div class="profile-hero card">
    <div class="profile-hero-main">
        <?= avatar($user, 'avatar-xl') ?>
        <div>
            <h1><?= e($user['name']) ?></h1>
            <p class="muted"><?= e($user['email']) ?><?= $user['job_title'] ? ' · ' . e($user['job_title']) : '' ?></p>
            <div class="chips mt-sm">
                <?php foreach ($resolved['roles'] as $r): ?><?php if ($r['direct']): ?><?= role_chip($r['role']) ?><?php endif; ?><?php endforeach; ?>
                <?php if ($user['totp_enabled']): ?><span class="badge badge-success"><?= icon('lock', 11) ?> 2FA ενεργό</span><?php else: ?><span class="badge badge-warning"><?= icon('alert', 11) ?> Χωρίς 2FA</span><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($user['must_change_password']): ?>
    <div class="alert alert-warning"><?= icon('alert', 16) ?> Για λόγους ασφαλείας πρέπει να ορίσετε νέο κωδικό πριν συνεχίσετε.</div>
<?php endif; ?>

<div class="tabs" data-tabs>
    <button data-tab="account" class="active">Λογαριασμός</button>
    <button data-tab="security">Ασφάλεια</button>
    <button data-tab="sessions">Συνεδρίες <span class="count"><?= count($sessions) ?></span></button>
    <button data-tab="permissions">Τα δικαιώματά μου</button>
    <?php if (can('api.access')): ?><button data-tab="api">API</button><?php endif; ?>
</div>

<section data-panel="account">
    <div class="grid grid-3-1">
        <form method="post" action="<?= url('/profile') ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header"><h3>Προσωπικά στοιχεία</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label>Ονοματεπώνυμο</label>
                    <input class="input<?= invalid('name') ?>" name="name" value="<?= e($val('name')) ?>" required>
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label>Email</label>
                    <input class="input<?= invalid('email') ?>" type="email" name="email" value="<?= e($val('email')) ?>" required>
                    <?= field_error('email') ?>
                </div>
                <div class="field">
                    <label>Username</label>
                    <input class="input<?= invalid('username') ?>" name="username" value="<?= e($val('username')) ?>">
                    <?= field_error('username') ?>
                </div>
                <div class="field">
                    <label>Θέση</label>
                    <input class="input" name="job_title" value="<?= e($val('job_title')) ?>">
                </div>
                <div class="field">
                    <label>Τηλέφωνο</label>
                    <input class="input" name="phone" value="<?= e($val('phone')) ?>">
                </div>
            </div>
            <div class="card-footer"><button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button></div>
        </form>
        <div class="card">
            <div class="card-header"><h3>Πρόσφατη δραστηριότητα</h3></div>
            <div class="card-body"><?= partial('partials/timeline', ['items' => array_slice($activity, 0, 8), 'showUser' => false]) ?></div>
        </div>
    </div>
</section>

<section data-panel="security" hidden>
    <div class="grid grid-2">
        <form method="post" action="<?= url('/profile/password') ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header"><div><h3>Αλλαγή κωδικού</h3><p class="muted small">Τελευταία αλλαγή: <?= e(time_ago($user['password_changed_at'])) ?></p></div></div>
            <div class="card-body stack">
                <div class="field">
                    <label>Τρέχων κωδικός</label>
                    <input class="input<?= invalid('current_password') ?>" type="password" name="current_password" autocomplete="current-password" required>
                    <?= field_error('current_password') ?>
                </div>
                <div class="field">
                    <label>Νέος κωδικός</label>
                    <div class="input-group">
                        <input class="input<?= invalid('password') ?>" type="password" id="new_password" name="password" autocomplete="new-password" data-strength required>
                        <button type="button" class="input-addon" data-password-toggle="new_password"><?= icon('eye', 16) ?></button>
                    </div>
                    <div class="strength"><span></span></div>
                    <div class="help"><?= e(App\Core\SecurityPolicy::passwordHint()) ?></div>
                    <?= field_error('password') ?>
                </div>
                <div class="field">
                    <label>Επιβεβαίωση νέου κωδικού</label>
                    <input class="input" type="password" name="password_confirmation" autocomplete="new-password" required>
                </div>
                <label class="check"><input type="checkbox" name="logout_others" value="1" checked><span>Αποσύνδεση από όλες τις άλλες συσκευές</span></label>
            </div>
            <div class="card-footer"><button class="btn btn-primary"><?= icon('lock', 16) ?> Αλλαγή κωδικού</button></div>
        </form>

        <div class="card">
            <div class="card-header"><div><h3>Έλεγχος δύο βημάτων (2FA)</h3><p class="muted small">Google Authenticator, Microsoft Authenticator, Authy, 1Password…</p></div></div>
            <?php if ($user['totp_enabled']): ?>
                <div class="card-body stack">
                    <div class="alert alert-success"><?= icon('check', 16) ?> Ο λογαριασμός σας προστατεύεται με 2FA.</div>
                    <form method="post" action="<?= url('/profile/2fa/disable') ?>" class="stack">
                        <?= csrf_field() ?>
                        <div class="field">
                            <label>Κωδικός για απενεργοποίηση</label>
                            <input class="input<?= invalid('disable_password') ?>" type="password" name="password" required>
                            <?= field_error('disable_password') ?>
                        </div>
                        <button class="btn btn-danger" data-confirm="Η απενεργοποίηση του 2FA μειώνει την ασφάλεια του λογαριασμού σας.">Απενεργοποίηση 2FA</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="card-body stack">
                    <ol class="steps">
                        <li>Ανοίξτε την εφαρμογή authenticator και επιλέξτε <strong>«Προσθήκη λογαριασμού → Εισαγωγή κλειδιού»</strong>.</li>
                        <li>Εισάγετε το κλειδί:
                            <div class="secret-box">
                                <code data-secret><?= e(trim(chunk_split($setupSecret, 4, ' '))) ?></code>
                                <button type="button" class="btn-icon" data-copy="<?= e($setupSecret) ?>" title="Αντιγραφή"><?= icon('copy', 16) ?></button>
                            </div>
                            <a class="link small" href="<?= e($otpUri) ?>">Άνοιγμα σε εφαρμογή (κινητό)</a>
                        </li>
                        <li>Πληκτρολογήστε τον 6ψήφιο κωδικό που εμφανίζεται:</li>
                    </ol>
                    <form method="post" action="<?= url('/profile/2fa/enable') ?>" class="inline-form">
                        <?= csrf_field() ?>
                        <input class="input otp-input<?= invalid('code') ?>" name="code" inputmode="numeric" maxlength="7" placeholder="000000" autocomplete="one-time-code" required>
                        <button class="btn btn-primary">Ενεργοποίηση</button>
                    </form>
                    <?= field_error('code') ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section data-panel="sessions" hidden>
    <div class="card">
        <div class="card-header">
            <div><h3>Συνδεδεμένες συσκευές</h3><p class="muted small">Αν δεν αναγνωρίζετε μια συσκευή, τερματίστε τη και αλλάξτε κωδικό.</p></div>
            <?php if (count($sessions) > 1): ?>
                <form method="post" action="<?= url('/profile/sessions/others') ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-ghost btn-sm" data-confirm="Να αποσυνδεθούν όλες οι άλλες συσκευές;"><?= icon('logout', 14) ?> Αποσύνδεση άλλων</button>
                </form>
            <?php endif; ?>
        </div>
        <?= partial('partials/sessions', ['sessions' => $sessions, 'currentKey' => $currentKey, 'revokeUrl' => url('/profile/sessions/{id}/revoke')]) ?>
    </div>
</section>

<section data-panel="permissions" hidden>
    <div class="card">
        <div class="card-header">
            <div><h3>Τι μπορώ να κάνω;</h3><p class="muted small">Όλα τα δικαιώματά σας και η προέλευσή τους.</p></div>
            <input class="input input-sm" type="search" placeholder="Φίλτρο…" data-filter-rows="#my-perms">
        </div>
        <div class="table-wrap">
            <table class="table" id="my-perms">
                <thead><tr><th>Δικαίωμα</th><th>Κατάσταση</th><th>Πηγή</th></tr></thead>
                <?php foreach ($grouped as $module => $perms): ?>
                    <tbody>
                    <tr class="group-row"><td colspan="3"><?= e(module_label($module)) ?></td></tr>
                    <?php foreach ($perms as $p): $x = $explain[$p['name']]; ?>
                        <tr data-filter-text="<?= e($p['name'] . ' ' . $p['label']) ?>">
                            <td><strong><?= e($p['label']) ?></strong> <code class="small"><?= e($p['name']) ?></code></td>
                            <td><?= $x['granted'] ? '<span class="badge badge-success">' . icon('check', 11) . ' Ναι</span>' : '<span class="badge badge-danger">' . icon('x', 11) . ' Άρνηση</span>' ?></td>
                            <td class="small muted"><?= e(implode(' · ', array_merge($x['denied_by'], $x['sources']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
</section>

<?php if (can('api.access')): ?>
<section data-panel="api" hidden>
    <div class="grid grid-1-2">
        <form method="post" action="<?= url('/profile/tokens') ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header"><h3>Νέο API token</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label>Όνομα</label>
                    <input class="input<?= invalid('token_name') ?>" name="token_name" placeholder="π.χ. CI server" required>
                    <?= field_error('token_name') ?>
                </div>
                <div class="field">
                    <label>Λήξη</label>
                    <select class="input" name="expires_days">
                        <option value="30">30 ημέρες</option>
                        <option value="90" selected>90 ημέρες</option>
                        <option value="365">1 έτος</option>
                        <option value="">Χωρίς λήξη</option>
                    </select>
                </div>
                <p class="help">Το token κληρονομεί τα δικαιώματα του λογαριασμού σας και δένεται στον τρέχοντα οργανισμό<?= App\Core\Tenant::current() ? " («" . e(App\Core\Tenant::current()["name"]) . "»)" : "" ?>.</p>
            </div>
            <div class="card-footer"><button class="btn btn-primary"><?= icon('plus', 16) ?> Δημιουργία</button></div>
        </form>

        <div class="card">
            <div class="card-header"><h3>Τα tokens μου</h3></div>
            <div class="card-body stack">
                <?php if ($newToken): ?>
                    <div class="alert alert-success">
                        <div>
                            <strong>Αντιγράψτε το token τώρα — δεν θα εμφανιστεί ξανά:</strong>
                            <div class="secret-box mt-sm"><code><?= e($newToken) ?></code><button type="button" class="btn-icon" data-copy="<?= e($newToken) ?>"><?= icon('copy', 16) ?></button></div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($tokens): ?>
                    <ul class="session-list">
                        <?php foreach ($tokens as $t): $expired = $t['expires_at'] && strtotime($t['expires_at']) < time(); ?>
                            <li>
                                <span class="session-icon"><?= icon('code', 18) ?></span>
                                <div class="session-info">
                                    <strong><?= e($t['name']) ?> <code class="small">sft_…<?= e($t['last_four']) ?></code> <?= $expired ? '<span class="badge badge-danger">έληξε</span>' : '' ?></strong>
                                    <small class="muted"><?= $t["tenant_name"] ? "Οργανισμός: " . e($t["tenant_name"]) . " · " : "" ?>Χρήση: <?= e(time_ago($t["last_used_at"])) ?> · Λήξη: <?= e($t['expires_at'] ? format_date($t['expires_at'], 'd/m/Y') : 'ποτέ') ?></small>
                                </div>
                                <form method="post" action="<?= url("/profile/tokens/{$t['id']}/delete") ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-ghost btn-sm" data-confirm="Ανάκληση του token «<?= e($t['name']) ?>»;">Ανάκληση</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="muted small">Δεν έχετε δημιουργήσει tokens.</p>
                <?php endif; ?>
                <details class="api-docs">
                    <summary>Παράδειγμα χρήσης</summary>
<pre class="json">curl -H "Authorization: Bearer sft_xxx" \
     <?= e((is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('/api/v1/me')) ?>

GET /api/v1/me
GET /api/v1/users?q=&amp;status=&amp;page=
GET /api/v1/users/{id}
GET /api/v1/roles
GET /api/v1/can?permission=users.edit</pre>
                </details>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<?php
$canSettings = can('org.settings');
$canMembers = can('org.members');
$s = static fn (string $k) => old($k, $settings[$k] ?? '');
$me = (int) auth()['id'];
?>
<div class="record-hero card">
    <div class="record-hero-main">
        <span class="tenant-dot" style="--c:<?= e($tenant['color']) ?>;width:56px;height:56px;font-size:24px;border-radius:14px"><?= e(mb_strtoupper(mb_substr($tenant['name'], 0, 1))) ?></span>
        <div>
            <h1><?= e($tenant['name']) ?> <span class="badge badge-muted plan-badge"><?= e($tenant['plan']) ?></span></h1>
            <p class="muted"><code><?= e($tenant['slug']) ?></code> · Δημιουργήθηκε <?= e(format_date($tenant['created_at'], 'd/m/Y')) ?><?= $tenant['max_users'] ? ' · Όριο ' . (int) $tenant['max_users'] . ' μελών' : '' ?></p>
        </div>
    </div>
</div>

<div class="mini-stats card">
    <div><strong><?= $stats['members'] ?></strong><span>Μέλη</span></div>
    <div><strong><?= $stats['contacts'] ?></strong><span>Επαφές</span></div>
    <div><strong><?= $stats['companies'] ?></strong><span>Εταιρείες</span></div>
    <div><strong><?= $stats['deals'] ?></strong><span>Ευκαιρίες</span></div>
</div>

<div class="tabs" data-tabs>
    <?php if ($canMembers): ?><button data-tab="members"><?= icon('users', 15) ?> Μέλη & ρόλοι</button><?php endif; ?>
    <?php if ($canSettings): ?><button data-tab="settings"><?= icon('settings', 15) ?> Στοιχεία & παραστατικά</button><?php endif; ?>
</div>

<?php if ($canMembers): ?>
<div data-panel="members" class="grid grid-3-1">
    <div class="card">
        <div class="card-header"><h3>Μέλη οργανισμού</h3></div>
        <?php if ($newUser): ?>
            <div class="card-body">
                <div class="alert alert-success">
                    <div>
                        <strong>Δημιουργήθηκε λογαριασμός για <?= e($newUser['email']) ?>.</strong> Δώστε του τον προσωρινό κωδικό (θα του ζητηθεί αλλαγή στην πρώτη σύνδεση):
                        <div class="secret-box mt-sm"><code><?= e($newUser['password']) ?></code><button type="button" class="btn-icon" data-copy="<?= e($newUser['password']) ?>"><?= icon('copy', 16) ?></button></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Μέλος</th><th>Ρόλος στον οργανισμό</th><th class="hide-mobile">Ομάδες</th><th class="hide-mobile">Ανοιχτές ευκ.</th><th class="hide-mobile">Τελ. σύνδεση</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($members as $m):
                    $uid = (int) $m['user_id'];
                    $editable = $uid !== $me && (!$m['is_owner'] || App\Core\Gate::isSuper($me)) && (App\Core\Gate::isSuper($me) || (int) ($m['role_level'] ?? 0) < App\Core\Gate::level($me));
                ?>
                    <tr>
                        <td>
                            <div class="user-cell">
                                <?= avatar($m) ?>
                                <span><strong><?= e($m['name']) ?><?= $uid === $me ? ' <span class="badge badge-muted">εσείς</span>' : '' ?><?= $m['is_owner'] ? ' <span class="badge badge-warning">' . icon('star', 10) . ' Ιδιοκτήτης</span>' : '' ?></strong><small><?= e($m['email']) ?></small></span>
                            </div>
                        </td>
                        <td>
                            <?php if ($editable && $roles): ?>
                                <form method="post" action="<?= url("/organization/members/{$uid}") ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select class="input input-sm" name="role_id" data-autosubmit>
                                        <?php if (!$m['role_id']): ?><option value="">—</option><?php endif; ?>
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= (int) $r['id'] ?>" <?= (int) $m['role_id'] === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            <?php else: ?>
                                <?= $m['role_label'] ? '<span class="role-chip" style="--rc:' . e($m['role_color']) . '">' . e($m['role_label']) . '</span>' : '<span class="muted">—</span>' ?>
                            <?php endif; ?>
                        </td>
                        <td class="hide-mobile small"><?= e($m['teams'] ?: '—') ?></td>
                        <td class="hide-mobile"><?= (int) $m['open_deals'] ?></td>
                        <td class="hide-mobile muted"><?= e(time_ago($m['last_login_at'])) ?></td>
                        <td class="text-right">
                            <?php if ($editable): ?>
                                <form method="post" action="<?= url("/organization/members/{$uid}/remove") ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn-icon danger" title="Αφαίρεση" data-confirm="Αφαίρεση του/της <?= e($m['name']) ?> από τον οργανισμό; Οι εγγραφές του/της παραμένουν."><?= icon('user-x', 16) ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="stack">
        <form class="card" method="post" action="<?= url('/organization/members') ?>">
            <?= csrf_field() ?>
            <div class="card-header"><h3>Προσθήκη μέλους</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="m_email">Email</label>
                    <input class="input<?= invalid('email') ?>" id="m_email" type="email" name="email" value="<?= e(old('email')) ?>" required>
                    <?= field_error('email') ?>
                </div>
                <div class="field">
                    <label for="m_name">Ονοματεπώνυμο</label>
                    <input class="input<?= invalid('name') ?>" id="m_name" name="name" value="<?= e(old('name')) ?>" placeholder="Μόνο αν δεν έχει λογαριασμό">
                    <?= field_error('name') ?>
                    <div class="help">Αν δεν υπάρχει λογαριασμός με αυτό το email, δημιουργείται με προσωρινό κωδικό.</div>
                </div>
                <div class="field">
                    <label for="m_role">Ρόλος</label>
                    <select class="input" id="m_role" name="role_id" required>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int) $r['id'] ?>" <?= $r['name'] === 'sales_rep' ? 'selected' : '' ?>><?= e($r['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="card-footer"><button class="btn btn-primary" <?= $roles ? '' : 'disabled' ?>><?= icon('plus', 16) ?> Προσθήκη</button></div>
        </form>
        <div class="card">
            <div class="card-header"><h3>Ρόλοι οργανισμού</h3></div>
            <div class="card-body stack small">
                <?php foreach ($roles as $r): ?>
                    <div><span class="role-chip" style="--rc:<?= e($r['color']) ?>"><?= e($r['label']) ?></span><div class="muted mt-sm"><?= e($r['description'] ?? '') ?></div></div>
                <?php endforeach; ?>
                <p class="help">Ο ρόλος ισχύει μόνο μέσα σε αυτόν τον οργανισμό και δίνει μόνο δικαιώματα CRM/οργανισμού. Η ορατότητα «ομάδας» ρυθμίζεται από τις <a href="<?= url('/crm/settings#teams') ?>">ομάδες</a>.</p>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canSettings): ?>
<form data-panel="settings" method="post" action="<?= url('/organization') ?>" class="grid grid-2" hidden>
    <?= csrf_field() ?>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Οργανισμός</h3></div>
            <div class="card-body form-grid">
                <div class="field"><label>Όνομα οργανισμού</label><input class="input<?= invalid('name') ?>" name="name" value="<?= e(old('name', $tenant['name'])) ?>" required><?= field_error('name') ?></div>
                <div class="field"><label>Χρώμα</label><input type="color" name="color" value="<?= e(old('color', $tenant['color'])) ?>"></div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Στοιχεία εταιρείας (στα παραστατικά)</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2"><label>Επωνυμία</label><input class="input" name="company_name" value="<?= e($s('company_name')) ?>"></div>
                <div class="field"><label>ΑΦΜ</label><input class="input" name="company_vat" value="<?= e($s('company_vat')) ?>"></div>
                <div class="field"><label>ΔΟΥ</label><input class="input" name="company_tax_office" value="<?= e($s('company_tax_office')) ?>"></div>
                <div class="field span-2"><label>Διεύθυνση</label><input class="input" name="company_address" value="<?= e($s('company_address')) ?>"></div>
                <div class="field"><label>Τηλέφωνο</label><input class="input" name="company_phone" value="<?= e($s('company_phone')) ?>"></div>
                <div class="field"><label>Email</label><input class="input<?= invalid('company_email') ?>" type="email" name="company_email" value="<?= e($s('company_email')) ?>"><?= field_error('company_email') ?></div>
                <div class="field"><label>Website</label><input class="input" name="company_website" value="<?= e($s('company_website')) ?>"></div>
                <div class="field"><label>IBAN</label><input class="input mono" name="company_iban" value="<?= e($s('company_iban')) ?>"></div>
            </div>
        </div>
    </div>
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Οικονομικά</h3></div>
            <div class="card-body form-grid">
                <div class="field"><label>Νόμισμα</label>
                    <select class="input" name="currency"><?php foreach (['EUR' => 'Ευρώ (€)', 'USD' => 'Δολάριο ($)', 'GBP' => 'Λίρα (£)', 'CHF' => 'Φράγκο (CHF)', 'BGN' => 'Λέβα', 'RON' => 'Λέι'] as $k => $l): ?><option value="<?= $k ?>" <?= $s('currency') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                </div>
                <div class="field"><label>«Στάσιμη» ευκαιρία μετά από (ημέρες)</label><input class="input" type="number" min="1" max="365" name="deal_rotting_days" value="<?= e($s('deal_rotting_days')) ?>"></div>
            </div>
            <div class="card-footer"><button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button></div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('receipt', 16) ?> Προσφορές & τιμολόγια</h3></div>
            <div class="card-body">
                <p class="muted small">Αρίθμηση, ΦΠΑ, μονάδες, τρόποι πληρωμής, όροι, κανόνες και δικαιώματα ορίζονται στις ρυθμίσεις τιμολόγησης.</p>
                <div class="small mt-sm">Επόμενοι αριθμοί: <code><?= e(App\Crm\Sequence::peek('quote')) ?></code> · <code><?= e(App\Crm\Sequence::peek('invoice')) ?></code></div>
            </div>
            <?php if (can('crm.billing.customize')): ?>
                <div class="card-footer"><a class="btn btn-ghost" href="<?= url('/crm/billing/settings') ?>"><?= icon('settings', 16) ?> Ρυθμίσεις τιμολόγησης</a></div>
            <?php endif; ?>
        </div>
    </div>
</form>
<?php endif; ?>

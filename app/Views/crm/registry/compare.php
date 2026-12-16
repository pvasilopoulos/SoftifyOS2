<?php
use App\Integrations\Registry;

/** @var array $co, $available, $sources, $diff; ?array $result; ?string $error */
$id = (int) $co['id'];
$valueFor = static fn ($v) => $v === null ? '' : (string) $v;
?>
<div class="page-header">
    <div>
        <h1>Ενημέρωση από ΑΑΔΕ &amp; ΓΕΜΗ</h1>
        <p class="subtitle"><a href="<?= url("/crm/companies/{$id}") ?>"><?= e($co['name']) ?></a> · ΑΦΜ <span class="mono"><?= e($co['vat_number'] ?: '—') ?></span><?= $co['registry_synced_at'] ? ' · τελευταίος έλεγχος ' . e(format_date($co['registry_synced_at'])) : '' ?></p>
    </div>
    <?php if ($available): ?>
        <form class="actions" method="get" action="<?= url("/crm/companies/{$id}/registry") ?>">
            <?php foreach (Registry::SOURCES as $sk => $sl): if (!in_array($sk, $available, true)) { continue; } ?>
                <label class="check"><input type="checkbox" name="sources[]" value="<?= e($sk) ?>" <?= in_array($sk, $sources, true) ? 'checked' : '' ?>> <?= e($sl) ?></label>
            <?php endforeach; ?>
            <button class="btn btn-ghost" type="submit"><?= icon('refresh', 16) ?> Νέα άντληση</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($error): ?>
    <div class="alert alert-warning"><?= icon('alert', 16) ?> <span><?= e($error) ?>
        <?php if (!$available && can('crm.customize')): ?>&nbsp;<a href="<?= url('/crm/registry/settings') ?>">Ρυθμίσεις ΑΑΔΕ &amp; ΓΕΜΗ</a><?php endif; ?></span></div>
<?php elseif ($result): ?>
    <?php if ($result['test']): ?>
        <div class="alert alert-warning" style="margin-bottom:12px"><?= icon('alert', 16) ?> <span>Δοκιμαστική λειτουργία: τα στοιχεία είναι ψεύτικα.</span></div>
    <?php endif; ?>
    <?php foreach ($result['errors'] as $src => $err): ?>
        <div class="alert alert-danger" style="margin-bottom:12px"><?= icon('alert', 16) ?> <span><strong><?= e(Registry::SOURCES[$src]) ?>:</strong>&nbsp;<?= e($err) ?></span></div>
    <?php endforeach; ?>

    <?php if ($result['values']): ?>
        <form method="post" action="<?= url("/crm/companies/{$id}/registry") ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header">
                <div>
                    <h3><?= icon('swap', 16) ?> Διαφορές</h3>
                    <p class="small muted">Τσεκάρετε τα πεδία που θα πάρουν την τιμή του μητρώου. Προεπιλεγμένα είναι όλα, εκτός από την επωνυμία και τον διακριτικό τίτλο όταν έχουν ήδη τιμή.</p>
                </div>
                <span class="count"><?= count($diff) ?></span>
            </div>
            <?php if ($diff): ?>
                <div class="table-wrap">
                    <table class="table reg-diff">
                        <thead><tr><th style="width:36px"><input type="checkbox" data-check-all aria-label="Όλα"></th><th>Πεδίο</th><th>Τώρα</th><th>Από μητρώο</th></tr></thead>
                        <tbody>
                        <?php foreach ($diff as $f => $d): $pre = !in_array($f, ['name', 'trade_name'], true) || $d['old'] === null || $d['old'] === ''; ?>
                            <tr class="<?= $d['old'] === null || $d['old'] === '' ? 'is-new' : '' ?>">
                                <td><input type="checkbox" name="apply[]" value="<?= e($f) ?>" <?= $pre ? 'checked' : '' ?> data-check-item>
                                    <input type="hidden" name="value[<?= e($f) ?>]" value="<?= e($valueFor($d['new'])) ?>"></td>
                                <td><strong><?= e($d['label']) ?></strong></td>
                                <td class="muted"><?= e(Registry::show($f, $d['old'])) ?></td>
                                <td><?= e(Registry::show($f, $d['new'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body"><p class="muted" style="margin:0"><?= icon('check', 16) ?> Τα στοιχεία του πελάτη συμφωνούν με το μητρώο.</p></div>
            <?php endif; ?>
            <div class="card-body flex gap" style="justify-content:flex-end;border-top:1px solid var(--border)">
                <a class="btn btn-ghost" href="<?= url("/crm/companies/{$id}") ?>">Άκυρο</a>
                <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> <?= $diff ? 'Ενημέρωση επιλεγμένων' : 'Σήμανση ως ελεγμένου' ?></button>
            </div>
        </form>

        <?php
        $acts = $result['info']['aade']['activities'] ?? $result['info']['gemi']['activities'] ?? [];
        $persons = $result['info']['gemi']['persons'] ?? [];
        ?>
        <?php if ($acts || $persons): ?>
            <div class="grid-2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px">
                <?php if ($acts): ?>
                    <div class="card">
                        <div class="card-header"><h3><?= icon('briefcase', 16) ?> Δραστηριότητες (ΚΑΔ)</h3><span class="count"><?= count($acts) ?></span></div>
                        <ul class="reg-list">
                            <?php foreach ($acts as $a): ?>
                                <li><span class="mono"><?= e(strlen(preg_replace('/\D/', '', (string) $a['code'])) === 8 ? implode('.', str_split(preg_replace('/\D/', '', (string) $a['code']), 2)) : (string) $a['code']) ?></span>
                                    <span><?= e($a['descr']) ?></span><?php if ($a['kind_descr'] !== ''): ?><span class="badge badge-muted"><?= e($a['kind_descr']) ?></span><?php endif; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($persons): ?>
                    <div class="card">
                        <div class="card-header"><h3><?= icon('users', 16) ?> Πρόσωπα (ΓΕΜΗ)</h3><span class="count"><?= count($persons) ?></span></div>
                        <ul class="reg-list">
                            <?php foreach ($persons as $p): ?><li><span><?= e($p['name']) ?></span><span class="muted"><?= e($p['role']) ?></span></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php else: ?>
    <div class="alert alert-info">Επιλέξτε τουλάχιστον μία πηγή.</div>
<?php endif; ?>

<?php
/**
 * Ρυθμίσεις ευρετηρίων: επεξεργασία ενός επιπέδου (οργανισμός / ρόλος / χρήστης) για μια λίστα.
 *
 * @var string $entity, $scope
 * @var int    $scopeId
 * @var array  $def, $entities, $roles, $members, $layer, $inherited, $effective, $overrides
 */
use App\Crm\ListViews;

$inh = $inherited['config'];
$inhSrc = $inherited['source'] ?? [];
$eff = $effective['config'];
$effSrc = $effective['source'];
$srcLabel = static fn (?string $s) => ListViews::scopeLabel($s ?? 'default');
$targetName = match ($scope) {
    'tenant' => 'Όλος ο οργανισμός',
    'role'   => 'Ρόλος «' . ($roles[$scopeId] ?? '—') . '»',
    'user'   => 'Χρήστης «' . (array_column($members, 'name', 'id')[$scopeId] ?? '—') . '»',
};
$link = static fn (array $q) => url('/crm/list-views', array_filter($q + ['entity' => $entity]));
$sortedKeys = static function (array $all, array $selected): array {
    // επιλεγμένες με τη σειρά τους, μετά οι υπόλοιπες
    return array_values(array_unique([...array_values(array_intersect($selected, array_keys($all))), ...array_keys($all)]));
};
?>
<div class="page-header">
    <div>
        <h1>Ρυθμίσεις ευρετηρίων</h1>
        <p class="subtitle">Ποιες στήλες, ποια φίλτρα και ποιες προεπιλογές βλέπει κάθε οργανισμός, ρόλος και χρήστης στις λίστες</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/saved-views', ['entity' => $entity]) ?>"><?= icon('layers', 16) ?> Προβολές λίστας</a>
        <a class="btn btn-ghost" href="<?= url('/crm/settings') ?>"><?= icon('settings', 16) ?> Παραμετροποίηση CRM</a>
        <a class="btn btn-ghost" href="<?= url($def['url']) ?>"><?= icon($def['icon'], 16) ?> Άνοιγμα λίστας</a>
    </div>
</div>

<div class="lv-layout">
    <aside class="lv-side">
        <div class="card">
            <div class="card-header"><h3>Λίστα</h3></div>
            <nav class="lv-entities">
                <?php foreach ($entities as $ek => $e): ?>
                    <a class="<?= $ek === $entity ? 'active' : '' ?>" href="<?= url('/crm/list-views', ['entity' => $ek, 'scope' => $scope, 'id' => $scope === 'tenant' ? null : $scopeId]) ?>"><?= icon($e['icon'], 16) ?> <?= e($e['label']) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>

        <div class="card">
            <div class="card-header"><h3>Επίπεδο</h3></div>
            <div class="card-body lv-scope">
                <div class="segmented lv-seg">
                    <?php foreach (ListViews::SCOPES as $sk => $sl): ?>
                        <a class="<?= $scope === $sk ? 'active' : '' ?>" href="<?= $link(['scope' => $sk]) ?>"><?= e($sl) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($scope === 'role'): ?>
                    <form method="get" action="<?= url('/crm/list-views') ?>">
                        <input type="hidden" name="entity" value="<?= e($entity) ?>"><input type="hidden" name="scope" value="role">
                        <label class="field"><span>Ρόλος</span>
                            <select class="input" name="id" data-autosubmit>
                                <?php foreach ($roles as $rid => $rl): ?><option value="<?= $rid ?>" <?= $rid === $scopeId ? 'selected' : '' ?>><?= e($rl) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                    </form>
                <?php elseif ($scope === 'user'): ?>
                    <form method="get" action="<?= url('/crm/list-views') ?>">
                        <input type="hidden" name="entity" value="<?= e($entity) ?>"><input type="hidden" name="scope" value="user">
                        <label class="field"><span>Χρήστης</span>
                            <select class="input" name="id" data-autosubmit>
                                <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === $scopeId ? 'selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <?php if ($targetRole): ?><p class="small muted">Ρόλος στον οργανισμό: <strong><?= e($roles[$targetRole] ?? '—') ?></strong></p><?php endif; ?>
                    </form>
                <?php endif; ?>

                <ol class="lv-chain" aria-label="Σειρά εφαρμογής">
                    <?php foreach (['default' => 'Προεπιλογή εφαρμογής', 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης'] as $lk => $ll): ?>
                        <li class="<?= $lk === $scope ? 'is-current' : '' ?>"><span class="lv-chain-dot"></span><?= e($ll) ?><?= $lk === $scope ? ' <small>· επεξεργάζεστε</small>' : '' ?></li>
                    <?php endforeach; ?>
                </ol>
                <p class="small muted">Το ειδικότερο επίπεδο υπερισχύει ανά ενότητα. Ό,τι δεν ορίζει ένα επίπεδο, το κληρονομεί από το προηγούμενο.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Ενεργές παρακάμψεις</h3><span class="count"><?= count($overrides) ?></span></div>
            <?php if ($overrides): ?>
                <ul class="lv-overrides">
                    <?php foreach ($overrides as $o):
                        $oid = (int) $o['scope_id'];
                        $name = match ($o['scope']) { 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος · ' . ($o['role_label'] ?? $oid), default => 'Χρήστης · ' . ($o['user_name'] ?? $oid) };
                        $isCur = $o['scope'] === $scope && ($scope === 'tenant' || $oid === $scopeId);
                    ?>
                        <li class="<?= $isCur ? 'is-current' : '' ?>">
                            <a href="<?= $link(['scope' => $o['scope'], 'id' => $o['scope'] === 'tenant' ? null : $oid]) ?>"><?= e($name) ?></a>
                            <small class="muted"><?= e(time_ago($o['updated_at'])) ?><?= $o['updated_by_name'] ? ' · ' . e($o['updated_by_name']) : '' ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="card-body small muted">Δεν υπάρχουν παρακάμψεις· ισχύουν οι προεπιλογές της εφαρμογής.</div>
            <?php endif; ?>
        </div>
    </aside>

    <form class="lv-main" method="post" action="<?= url('/crm/list-views') ?>" data-lv-form>
        <?= csrf_field() ?>
        <input type="hidden" name="entity" value="<?= e($entity) ?>">
        <input type="hidden" name="scope" value="<?= e($scope) ?>">
        <input type="hidden" name="id" value="<?= (int) $scopeId ?>">

        <div class="lv-target card">
            <div>
                <span class="lv-target-kicker"><?= e($def['label']) ?> · <?= e(ListViews::SCOPES[$scope]) ?></span>
                <h2><?= e($targetName) ?></h2>
                <p class="small muted"><?= $layer ? 'Αυτό το επίπεδο έχει δικές του ρυθμίσεις.' : 'Αυτό το επίπεδο δεν έχει δικές του ρυθμίσεις· κληρονομεί τα πάντα.' ?></p>
            </div>
            <div class="flex gap">
                <?php if ($layer): ?>
                    <button type="submit" class="btn btn-ghost" formaction="<?= url('/crm/list-views/reset') ?>" data-confirm="Να διαγραφούν οι ρυθμίσεις αυτού του επιπέδου; Θα ισχύσουν όσα κληρονομεί."><?= icon('refresh', 16) ?> Επαναφορά</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
            </div>
        </div>

        <?php if (!empty($personalUsers)): $pn = count($personalUsers); ?>
            <div class="lv-personal lv-personal-warn card">
                <?= icon('alert', 16) ?>
                <div>
                    <strong><?= $pn === 1 ? '1 χρήστης έχει δικές του' : $pn . ' χρήστες έχουν δικές τους' ?> επιλογές που υπερισχύουν</strong>
                    <p class="small muted"><?= e(implode(' · ', array_map(static fn ($u) => $u['name'] . ' (' . implode(', ', $u['what']) . ')', $personalUsers))) ?>. Προέρχονται από τα κουμπιά «Στήλες» / «Φίλτρα πεδίων» της λίστας<?= !empty($eff['lock']['columns']) ? '' : ', οπότε δεν ισχύουν για αυτούς οι στήλες και τα φίλτρα που ορίζονται εδώ' ?>. Μπορείτε να τις σβήσετε ή να κλειδώσετε τις στήλες παρακάτω.</p>
                </div>
                <button type="submit" class="btn btn-ghost btn-sm" formaction="<?= url('/crm/list-views/clear-personal') ?>" data-confirm="Να σβηστούν οι προσωπικές επιλογές <?= $pn === 1 ? 'του χρήστη' : 'των ' . $pn . ' χρηστών' ?>; Θα δουν τις ρυθμίσεις αυτού του επιπέδου."><?= icon('trash', 14) ?> Μηδενισμός</button>
            </div>
        <?php endif; ?>

        <?php if ($scope === 'user' && (!empty($layer['personal']['columns']) || !empty($layer['personal']['filters']))): ?>
            <div class="lv-personal card">
                <?= icon('user', 16) ?>
                <div>
                    <strong>Ο χρήστης έχει δικές του επιλογές στηλών</strong>
                    <p class="small muted">Από τα κουμπιά «Στήλες» / «Φίλτρα πεδίων» της λίστας (<?= e(implode(', ', [...array_map(static fn ($k) => 'στήλες ' . ($def['layouts'][$k]['label'] ?? $k), array_keys($layer['personal']['columns'] ?? [])), ...(!empty($layer['personal']['filters']) ? ['φίλτρα'] : [])])) ?>). Υπερισχύουν όσων ορίζονται εδώ, εκτός αν οι στήλες είναι κλειδωμένες από οργανισμό ή ρόλο.</p>
                </div>
                <label class="check small"><input type="checkbox" name="clear_personal" value="1"> Διαγραφή κατά την αποθήκευση</label>
            </div>
        <?php endif; ?>

        <?php if (array_key_exists('avatar', $def['defaults'])): ?>
            <section class="card lv-section" id="lv-display">
                <div class="card-header">
                    <div>
                        <h3><?= icon('eye', 16) ?> Εμφάνιση ονόματος</h3>
                        <p class="small muted">Το εικονίδιο και τα πεδία που φαίνονται κάτω από το όνομα σε κάθε γραμμή της λίστας<?= $def['views'] ? ' (' . e(implode(', ', $def['views'])) . ')' : '' ?>. Έως <?= ListViews::SUB_MAX ?> πεδία ανά επίπεδο.</p>
                    </div>
                </div>
                <div class="card-body stack">
                    <label class="field lv-disp-avatar"><span><?= e($def['avatarLabel'] ?? 'Εικονίδιο πελάτη (αρχικά)') ?></span>
                        <select class="input" name="defaults[avatar]">
                            <option value="">Κληρονομείται (<?= !empty($inh['defaults']['avatar']) ? 'εμφανίζεται' : 'κρυφό' ?>)</option>
                            <option value="1" <?= isset($layer['defaults']['avatar']) && (int) $layer['defaults']['avatar'] === 1 ? 'selected' : '' ?>>Εμφανίζεται</option>
                            <option value="0" <?= isset($layer['defaults']['avatar']) && (int) $layer['defaults']['avatar'] === 0 ? 'selected' : '' ?>>Κρυφό</option>
                        </select>
                    </label>
                    <?php foreach (['co' => 'Κάτω από τον πελάτη', 'br' => 'Κάτω από το υποκατάστημα', 'sp' => 'Κάτω από τον χώρο', 'ct' => 'Κάτω από την επαφή', 'dl' => 'Κάτω από την ευκαιρία'] as $lvl => $lvlLabel): if (!array_key_exists('sub_' . $lvl, $def['defaults'])) { continue; }
                        $dk = 'sub_' . $lvl;
                        $own = array_key_exists($dk, $layer['defaults'] ?? []);
                        $selSub = $own ? (array) $layer['defaults'][$dk] : (array) ($inh['defaults'][$dk] ?? []);
                        $opts = ListViews::subOptions($lvl);
                    ?>
                        <fieldset class="lv-sub" data-lv-section data-lv-sub data-max="<?= ListViews::SUB_MAX ?>">
                            <div class="lv-sub-head">
                                <strong><?= e($lvlLabel) ?></strong>
                                <label class="switch-row"><input type="checkbox" name="defaults[<?= e($dk) ?>][_on]" value="1" data-lv-override <?= $own ? 'checked' : '' ?>><span>Παράκαμψη</span></label>
                            </div>
                            <div class="lv-inherit small muted" data-lv-inherit <?= $own ? 'hidden' : '' ?>>
                                Κληρονομείται: <?= e(implode(' · ', array_map(static fn ($k) => $opts[$k] ?? $k, (array) ($inh['defaults'][$dk] ?? []))) ?: 'τίποτα') ?>
                            </div>
                            <div class="lv-sub-chips" data-lv-body <?= $own ? '' : 'hidden' ?>>
                                <?php foreach ($opts as $ok => $ol): ?>
                                    <label class="chip-check"><input type="checkbox" name="defaults[<?= e($dk) ?>][]" value="<?= e($ok) ?>" <?= in_array($ok, $selSub, true) ? 'checked' : '' ?>><span><?= e($ol) ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php foreach ($def['layouts'] as $lk => $lay):
            $own = isset($layer['columns'][$lk]);
            $selected = $own ? $layer['columns'][$lk] : $inh['columns'][$lk];
            $keys = $sortedKeys($lay['columns'], $selected);
        ?>
            <section class="card lv-section" data-lv-section>
                <div class="card-header">
                    <div>
                        <h3><?= icon('columns', 16) ?> Στήλες · <?= e($lay['label']) ?></h3>
                        <p class="small muted">Επιλέξτε ποιες στήλες εμφανίζονται και αλλάξτε τη σειρά τους (σύρετε ή χρησιμοποιήστε τα βέλη).</p>
                    </div>
                    <label class="switch-row">
                        <input type="checkbox" name="override[columns][<?= e($lk) ?>]" value="1" data-lv-override <?= $own ? 'checked' : '' ?>>
                        <span>Παράκαμψη</span>
                    </label>
                </div>
                <div class="lv-inherit" data-lv-inherit <?= $own ? 'hidden' : '' ?>>
                    <?= icon('alert', 14) ?> Κληρονομείται από: <strong><?= e($srcLabel($inhSrc['columns.' . $lk] ?? 'default')) ?></strong> · <?= count($inh['columns'][$lk]) ?> στήλες
                </div>
                <fieldset class="lv-body" <?= $own ? '' : 'disabled' ?>>
                    <div class="lv-col-tools">
                        <span class="small muted"><strong data-lv-count><?= count(array_intersect($keys, $selected)) ?></strong> / <?= count($keys) ?> ορατές</span>
                        <button type="button" class="link-btn" data-lv-all>Όλες</button>
                        <button type="button" class="link-btn" data-lv-none>Καμία</button>
                    </div>
                    <ul class="lv-cols" data-lv-sortable>
                        <li class="lv-fixed"><span class="lv-grip"></span><label class="check"><input type="checkbox" checked disabled> <?= e($def['first'] ?? 'Όνομα') ?></label><small class="muted">πάντα πρώτη</small></li>
                        <?php foreach ($keys as $k): $isCf = str_starts_with($k, 'cf_'); ?>
                            <li draggable="true" data-key="<?= e($k) ?>">
                                <span class="lv-grip" title="Σύρετε"><?= icon('drag', 14) ?></span>
                                <label class="check"><input type="checkbox" name="columns[<?= e($lk) ?>][]" value="<?= e($k) ?>" <?= in_array($k, $selected, true) ? 'checked' : '' ?>> <?= e($lay['columns'][$k]) ?></label>
                                <?php if ($isCf || str_contains($k, '.cf_')): ?><span class="badge badge-muted">δικό σας πεδίο</span><?php elseif (isset($lay['groups'][$k])): ?><span class="badge badge-muted">πεδίο</span><?php endif; ?>
                                <span class="lv-move">
                                    <button type="button" class="btn-icon" data-lv-up aria-label="Πάνω"><?= icon('chevron', 14) ?></button>
                                    <button type="button" class="btn-icon" data-lv-down aria-label="Κάτω"><?= icon('chevron', 14) ?></button>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </fieldset>
            </section>
        <?php endforeach; ?>

        <?php $ownF = array_key_exists('filters', $layer); $selF = $ownF ? $layer['filters'] : $inh['filters']; ?>
        <section class="card lv-section" data-lv-section>
            <div class="card-header">
                <div>
                    <h3><?= icon('filter', 16) ?> Φίλτρα</h3>
                    <p class="small muted">Ποια φίλτρα εμφανίζονται στη γραμμή αναζήτησης. Ένα κρυφό φίλτρο δεν εφαρμόζεται ούτε από το URL.</p>
                </div>
                <label class="switch-row"><input type="checkbox" name="override[filters]" value="1" data-lv-override <?= $ownF ? 'checked' : '' ?>><span>Παράκαμψη</span></label>
            </div>
            <div class="lv-inherit" data-lv-inherit <?= $ownF ? 'hidden' : '' ?>>
                <?= icon('alert', 14) ?> Κληρονομείται από: <strong><?= e($srcLabel($inhSrc['filters'] ?? 'default')) ?></strong> · <?= count($inh['filters']) ?> φίλτρα
            </div>
            <fieldset class="lv-body" <?= $ownF ? '' : 'disabled' ?>>
                <div class="lv-filters">
                    <?php foreach ($def['defaultFilters'] as $fk): ?>
                        <label class="lv-chip"><input type="checkbox" name="filters[]" value="<?= e($fk) ?>" <?= in_array($fk, $selF, true) ? 'checked' : '' ?>> <span><?= e($def['filters'][$fk]) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <?php if ($def['filterGroups']): ?>
                    <p class="small muted lv-ff-note">Φίλτρα πεδίων: κάθε πεδίο (και τα δικά σας, και όσα προσθέσετε στο μέλλον) μπορεί να γίνει φίλτρο. Κείμενο = «περιέχει», αριθμοί και ημερομηνίες = από–έως.</p>
                    <?php foreach ($def['filterGroups'] as $gl => $gf): ?>
                        <div class="lv-ff-group">
                            <strong class="small"><?= e($gl) ?></strong>
                            <div class="lv-filters">
                                <?php foreach ($gf as $fk => $fl): ?>
                                    <label class="lv-chip"><input type="checkbox" name="filters[]" value="<?= e($fk) ?>" <?= in_array($fk, $selF, true) ? 'checked' : '' ?>> <span><?= e($fl) ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </fieldset>
        </section>

        <section class="card lv-section">
            <div class="card-header">
                <div>
                    <h3><?= icon('settings', 16) ?> Προεπιλογές</h3>
                    <p class="small muted">Τι βλέπει ο χρήστης όταν ανοίγει τη λίστα χωρίς δικές του επιλογές. «Κληρονομείται» = δεν ορίζεται σε αυτό το επίπεδο.</p>
                </div>
            </div>
            <div class="card-body form-grid">
                <?php if ($def['views']): ?>
                    <label class="field"><span>Προβολή</span>
                        <select class="input" name="defaults[view]">
                            <option value="">Κληρονομείται (<?= e($def['views'][$inh['defaults']['view']] ?? '—') ?>)</option>
                            <?php foreach ($def['views'] as $vk => $vl): ?><option value="<?= e($vk) ?>" <?= ($layer['defaults']['view'] ?? '') === $vk ? 'selected' : '' ?>><?= e($vl) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label class="field"><span>Ταξινόμηση</span>
                    <select class="input" name="defaults[sort]">
                        <option value="">Κληρονομείται (<?= e($def['sorts'][$inh['defaults']['sort']] ?? '—') ?>)</option>
                        <?php foreach ($def['sorts'] as $sk => $sl): ?><option value="<?= e($sk) ?>" <?= ($layer['defaults']['sort'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="field"><span>Κατεύθυνση</span>
                    <select class="input" name="defaults[dir]">
                        <option value="">Κληρονομείται (<?= $inh['defaults']['dir'] === 'asc' ? 'αύξουσα' : 'φθίνουσα' ?>)</option>
                        <option value="asc" <?= ($layer['defaults']['dir'] ?? '') === 'asc' ? 'selected' : '' ?>>Αύξουσα</option>
                        <option value="desc" <?= ($layer['defaults']['dir'] ?? '') === 'desc' ? 'selected' : '' ?>>Φθίνουσα</option>
                    </select>
                </label>
                <label class="field"><span>Εγγραφές / σελίδα</span>
                    <select class="input" name="defaults[per_page]">
                        <option value="">Κληρονομείται (<?= (int) $inh['defaults']['per_page'] ?>)</option>
                        <?php foreach (ListViews::PER_PAGE as $pp): ?><option value="<?= $pp ?>" <?= (int) ($layer['defaults']['per_page'] ?? 0) === $pp ? 'selected' : '' ?>><?= $pp ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
        </section>

        <?php if ($scope !== 'user'): ?>
            <section class="card lv-section">
                <div class="card-header">
                    <div>
                        <h3><?= icon('lock', 16) ?> Κλείδωμα</h3>
                        <p class="small muted">Όταν είναι κλειδωμένο, οι χρήστες <?= $scope === 'role' ? 'αυτού του ρόλου ' : '' ?>δεν αλλάζουν μόνοι τους τις ρυθμίσεις τους (π.χ. από το κουμπί «Στήλες»). Ρυθμίσεις χρήστη που ορίζει διαχειριστής εδώ εξακολουθούν να ισχύουν.</p>
                    </div>
                </div>
                <div class="card-body lv-locks">
                    <label class="check"><input type="checkbox" name="lock[columns]" value="1" <?= !empty($layer['lock']['columns']) ? 'checked' : '' ?>> Κλείδωμα στηλών</label>
                    <label class="check"><input type="checkbox" name="lock[filters]" value="1" <?= !empty($layer['lock']['filters']) ? 'checked' : '' ?>> Κλείδωμα φίλτρων</label>
                    <?php $inhLocks = array_keys(array_filter($inh['lock'])); ?>
                    <?php if ($scope === 'role' && $inhLocks): ?>
                        <p class="small muted">Ο οργανισμός έχει ήδη κλειδώσει: <?= e(implode(', ', array_map(static fn ($k) => $k === 'columns' ? 'στήλες' : 'φίλτρα', $inhLocks))) ?>.</p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="card lv-section lv-result">
            <div class="card-header">
                <div>
                    <h3><?= icon('eye', 16) ?> Αποτέλεσμα</h3>
                    <p class="small muted">Τι ισχύει τελικά για <?= e(mb_strtolower($targetName)) ?> (μετά την αποθήκευση), και από ποιο επίπεδο προέρχεται.</p>
                </div>
            </div>
            <div class="card-body">
                <table class="table lv-result-table" data-no-cards>
                    <thead><tr><th>Ενότητα</th><th>Τιμή</th><th>Προέλευση</th></tr></thead>
                    <tbody>
                    <?php foreach ($def['layouts'] as $lk => $lay): ?>
                        <tr>
                            <td>Στήλες · <?= e($lay['label']) ?></td>
                            <td><?= e(implode(', ', array_map(static fn ($k) => $lay['columns'][$k] ?? $k, $eff['columns'][$lk]))) ?></td>
                            <td><span class="lv-src lv-src-<?= e($effSrc['columns.' . $lk] ?? 'default') ?>"><?= e($srcLabel($effSrc['columns.' . $lk] ?? 'default')) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td>Φίλτρα</td>
                        <td><?= e(implode(', ', array_map(static fn ($k) => $def['filters'][$k] ?? $k, $eff['filters'])) ?: '—') ?></td>
                        <td><span class="lv-src lv-src-<?= e($effSrc['filters'] ?? 'default') ?>"><?= e($srcLabel($effSrc['filters'] ?? 'default')) ?></span></td>
                    </tr>
                    <?php foreach (['view' => 'Προβολή', 'sort' => 'Ταξινόμηση', 'dir' => 'Κατεύθυνση', 'per_page' => 'Εγγραφές / σελίδα'] as $dk => $dl): if (!isset($eff['defaults'][$dk])) { continue; } ?>
                        <tr>
                            <td><?= e($dl) ?></td>
                            <td><?= e(match ($dk) { 'view' => $def['views'][$eff['defaults'][$dk]] ?? '—', 'sort' => $def['sorts'][$eff['defaults'][$dk]] ?? '—', 'dir' => $eff['defaults'][$dk] === 'asc' ? 'Αύξουσα' : 'Φθίνουσα', default => (string) $eff['defaults'][$dk] }) ?></td>
                            <td><span class="lv-src lv-src-<?= e($effSrc['defaults.' . $dk] ?? 'default') ?>"><?= e($srcLabel($effSrc['defaults.' . $dk] ?? 'default')) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (array_key_exists('avatar', $def['defaults'])): ?>
                        <tr><td><?= e($def['avatarLabel'] ?? 'Εικονίδιο πελάτη') ?></td><td><?= !empty($eff['defaults']['avatar']) ? 'Εμφανίζεται' : 'Κρυφό' ?></td><td><span class="lv-src lv-src-<?= e($effSrc['defaults.avatar'] ?? 'default') ?>"><?= e($srcLabel($effSrc['defaults.avatar'] ?? 'default')) ?></span></td></tr>
                        <?php foreach (['co' => 'Γραμμή πελάτη', 'br' => 'Γραμμή υποκαταστήματος', 'sp' => 'Γραμμή χώρου', 'ct' => 'Γραμμή επαφής', 'dl' => 'Γραμμή ευκαιρίας'] as $lvl => $lvlLabel): if (!array_key_exists('sub_' . $lvl, $def['defaults'])) { continue; } $o = ListViews::subOptions($lvl); ?>
                            <tr><td><?= e($lvlLabel) ?></td><td><?= e(implode(' · ', array_map(static fn ($k) => $o[$k] ?? $k, (array) ($eff['defaults']['sub_' . $lvl] ?? []))) ?: '—') ?></td><td><span class="lv-src lv-src-<?= e($effSrc['defaults.sub_' . $lvl] ?? 'default') ?>"><?= e($srcLabel($effSrc['defaults.sub_' . $lvl] ?? 'default')) ?></span></td></tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr>
                        <td>Κλείδωμα</td>
                        <td><?= !empty($eff['lock']['columns']) || !empty($eff['lock']['filters']) ? e(implode(', ', array_map(static fn ($k) => $k === 'columns' ? 'στήλες' : 'φίλτρα', array_keys(array_filter($eff['lock']))))) : 'Όχι — ο χρήστης μπορεί να προσαρμόσει' ?></td>
                        <td><?php foreach (['columns', 'filters'] as $lkk): if (!empty($effSrc['lock.' . $lkk])): ?><span class="lv-src lv-src-<?= e($effSrc['lock.' . $lkk]) ?>"><?= e($srcLabel($effSrc['lock.' . $lkk])) ?></span> <?php endif; endforeach; ?></td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </form>
</div>

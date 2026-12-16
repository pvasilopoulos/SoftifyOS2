<?php
/**
 * Πλοήγηση & καρτέλες: ρυθμίσεις ενός επιπέδου (οργανισμός / ρόλος / χρήστης).
 *
 * @var string $scope
 * @var int    $scopeId
 * @var array  $roles, $members, $layer, $inherited, $effective, $overrides
 */
use App\Crm\NavPrefs;

$inh = $inherited['values'];
$inhSrc = $inherited['source'];
$own = $layer['values'] ?? [];
$eff = $effective['values'];
$memberNames = array_column($members, 'name', 'id');
$targetName = match ($scope) {
    'tenant' => 'Όλος ο οργανισμός',
    'role'   => 'Ρόλος «' . ($roles[$scopeId] ?? '—') . '»',
    'user'   => 'Χρήστης «' . ($memberNames[$scopeId] ?? '—') . '»',
};
$link = static fn (array $q) => url('/crm/navigation', array_filter($q));
$src = static fn (string $s) => '<span class="lv-src lv-src-' . e($s) . '">' . e(NavPrefs::scopeLabel($s)) . '</span>';
$boolLabel = static fn ($v) => $v ? 'Ναι' : 'Όχι';
$showVal = static fn (string $k, $v) => match ($k) {
    'tabs', 'restore' => $boolLabel($v),
    'record_open'     => NavPrefs::RECORD_OPEN[$v][0] ?? $v,
    default           => (string) $v,
};
?>
<div class="page-header">
    <div>
        <h1>Πλοήγηση & καρτέλες</h1>
        <p class="subtitle">Καρτέλες εφαρμογής και πού ανοίγουν οι εγγραφές — ανά οργανισμό, ρόλο και χρήστη</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/list-views') ?>"><?= icon('columns', 16) ?> Ευρετήρια & φίλτρα</a>
    </div>
</div>

<div class="lv-layout">
    <aside class="lv-side">
        <div class="card">
            <div class="card-header"><h3>Επίπεδο</h3></div>
            <div class="card-body lv-scope">
                <div class="segmented lv-seg">
                    <?php foreach (NavPrefs::SCOPES as $sk => $sl): ?>
                        <a class="<?= $scope === $sk ? 'active' : '' ?>" href="<?= $link(['scope' => $sk === 'tenant' ? null : $sk]) ?>"><?= e($sl) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($scope !== 'tenant'): ?>
                    <form method="get" action="<?= url('/crm/navigation') ?>">
                        <input type="hidden" name="scope" value="<?= e($scope) ?>">
                        <label class="field"><span><?= $scope === 'role' ? 'Ρόλος' : 'Χρήστης' ?></span>
                            <select class="input" name="id" data-autosubmit>
                                <?php foreach ($scope === 'role' ? $roles : $memberNames as $oid => $ol): ?>
                                    <option value="<?= (int) $oid ?>" <?= (int) $oid === $scopeId ? 'selected' : '' ?>><?= e($ol) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </form>
                <?php endif; ?>
                <ol class="lv-chain" aria-label="Σειρά εφαρμογής">
                    <?php foreach (['default' => 'Προεπιλογή εφαρμογής', 'tenant' => 'Οργανισμός', 'role' => 'Ρόλος', 'user' => 'Χρήστης'] as $lk => $ll): ?>
                        <li class="<?= $lk === $scope ? 'is-current' : '' ?>"><span class="lv-chain-dot"></span><?= e($ll) ?><?= $lk === $scope ? ' <small>· επεξεργάζεστε</small>' : '' ?></li>
                    <?php endforeach; ?>
                </ol>
                <p class="small muted">Το ειδικότερο επίπεδο υπερισχύει ανά ρύθμιση. Ο χρήστης μπορεί να αλλάξει μόνος του τις καρτέλες και το άνοιγμα εγγραφών από το μενού της γραμμής καρτελών, εκτός αν τα κλειδώσετε.</p>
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
                            <a href="<?= $link(['scope' => $o['scope'] === 'tenant' ? null : $o['scope'], 'id' => $o['scope'] === 'tenant' ? null : $oid]) ?>"><?= e($name) ?></a>
                            <small class="muted"><?= e(time_ago($o['updated_at'])) ?><?= $o['updated_by_name'] ? ' · ' . e($o['updated_by_name']) : '' ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="card-body small muted">Δεν υπάρχουν παρακάμψεις· ισχύουν οι προεπιλογές της εφαρμογής.</div>
            <?php endif; ?>
        </div>
    </aside>

    <form class="lv-main" method="post" action="<?= url('/crm/navigation') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="scope" value="<?= e($scope) ?>">
        <input type="hidden" name="id" value="<?= (int) $scopeId ?>">

        <div class="lv-target card">
            <div>
                <span class="lv-target-kicker">Πλοήγηση · <?= e(NavPrefs::SCOPES[$scope]) ?></span>
                <h2><?= e($targetName) ?></h2>
                <p class="small muted"><?= $layer ? 'Αυτό το επίπεδο έχει δικές του ρυθμίσεις.' : 'Αυτό το επίπεδο δεν έχει δικές του ρυθμίσεις· κληρονομεί τα πάντα.' ?></p>
            </div>
            <div class="flex gap">
                <?php if ($layer): ?>
                    <button type="submit" class="btn btn-ghost" formaction="<?= url('/crm/navigation/reset') ?>" data-confirm="Να διαγραφούν οι ρυθμίσεις αυτού του επιπέδου;"><?= icon('refresh', 16) ?> Επαναφορά</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
            </div>
        </div>

        <?php if ($scope === 'user' && !empty($layer['personal'])): ?>
            <div class="lv-personal card">
                <?= icon('user', 16) ?>
                <div>
                    <strong>Ο χρήστης έχει δικές του επιλογές</strong>
                    <p class="small muted"><?= e(implode(' · ', array_map(static fn ($k, $v) => NavPrefs::SETTINGS[$k][0] . ': ' . $showVal($k, $v), array_keys($layer['personal']), $layer['personal']))) ?>. Υπερισχύουν όσων ορίζονται εδώ, εκτός αν η ρύθμιση είναι κλειδωμένη.</p>
                </div>
                <label class="check small"><input type="checkbox" name="clear_personal" value="1"> Διαγραφή κατά την αποθήκευση</label>
            </div>
        <?php endif; ?>

        <section class="card lv-section">
            <div class="card-header">
                <div>
                    <h3><?= icon('external', 16) ?> Άνοιγμα εγγραφών</h3>
                    <p class="small muted">Τι γίνεται όταν πατάτε σύνδεσμο προς εγγραφή (πελάτη, επαφή, ευκαιρία, τιμολόγιο…) από λίστες και σελίδες. Ctrl/⌘ + κλικ ανοίγει πάντα νέα καρτέλα του browser· Alt + κλικ νέα καρτέλα της εφαρμογής.</p>
                </div>
            </div>
            <div class="card-body nv-options">
                <label class="nv-option">
                    <input type="radio" name="values[record_open]" value="" <?= !isset($own['record_open']) ? 'checked' : '' ?>>
                    <span><strong>Κληρονομείται</strong><small><?= e(NavPrefs::RECORD_OPEN[$inh['record_open']][0]) ?> · από <?= e(NavPrefs::scopeLabel($inhSrc['record_open'])) ?></small></span>
                </label>
                <?php foreach (NavPrefs::RECORD_OPEN as $rk => [$rl, $rd]): ?>
                    <label class="nv-option">
                        <input type="radio" name="values[record_open]" value="<?= e($rk) ?>" <?= ($own['record_open'] ?? null) === $rk ? 'checked' : '' ?>>
                        <span class="nv-illu nv-illu-<?= e($rk) ?>" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span><strong><?= e($rl) ?></strong><small><?= e($rd) ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card lv-section">
            <div class="card-header">
                <div>
                    <h3><?= icon('tabs', 16) ?> Καρτέλες εφαρμογής</h3>
                    <p class="small muted">Γραμμή καρτελών κάτω από την επάνω μπάρα: κρατά ανοιχτές πολλές σελίδες, με καρφίτσωμα, αναδιάταξη και συντομεύσεις (Alt + 1…9, Alt + W).</p>
                </div>
            </div>
            <div class="card-body form-grid">
                <?php foreach (['tabs' => 'Ενεργές', 'restore' => 'Διατήρηση μετά την αποσύνδεση'] as $bk => $bl): ?>
                    <label class="field"><span><?= e(NavPrefs::SETTINGS[$bk][0]) ?></span>
                        <select class="input" name="values[<?= $bk ?>]">
                            <option value="">Κληρονομείται (<?= $boolLabel($inh[$bk]) ?>)</option>
                            <option value="1" <?= ($own[$bk] ?? null) === true ? 'selected' : '' ?>>Ναι</option>
                            <option value="0" <?= ($own[$bk] ?? null) === false ? 'selected' : '' ?>>Όχι</option>
                        </select>
                    </label>
                <?php endforeach; ?>
                <label class="field"><span><?= e(NavPrefs::SETTINGS['max_tabs'][0]) ?></span>
                    <select class="input" name="values[max_tabs]">
                        <option value="">Κληρονομείται (<?= (int) $inh['max_tabs'] ?>)</option>
                        <?php foreach (NavPrefs::MAX_TABS as $mt): ?><option value="<?= $mt ?>" <?= (int) ($own['max_tabs'] ?? 0) === $mt ? 'selected' : '' ?>><?= $mt ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <p class="card-body small muted nv-note">Όταν ξεπεραστεί το όριο, κλείνει αυτόματα η καρτέλα που χρησιμοποιήθηκε λιγότερο πρόσφατα (εκτός από τις καρφιτσωμένες).</p>
        </section>

        <?php if ($scope !== 'user'): ?>
            <section class="card lv-section">
                <div class="card-header">
                    <div>
                        <h3><?= icon('lock', 16) ?> Κλείδωμα</h3>
                        <p class="small muted">Οι χρήστες <?= $scope === 'role' ? 'αυτού του ρόλου ' : '' ?>δεν μπορούν να αλλάξουν μόνοι τους τις κλειδωμένες ρυθμίσεις.</p>
                    </div>
                </div>
                <div class="card-body lv-locks">
                    <?php foreach (NavPrefs::PERSONAL as $pk): ?>
                        <label class="check"><input type="checkbox" name="lock[<?= $pk ?>]" value="1" <?= !empty($layer['lock'][$pk]) ? 'checked' : '' ?>> <?= e(NavPrefs::SETTINGS[$pk][0]) ?></label>
                    <?php endforeach; ?>
                    <?php if ($scope === 'role' && $inherited['lock']): ?>
                        <p class="small muted">Ο οργανισμός έχει ήδη κλειδώσει: <?= e(implode(', ', array_map(static fn ($k) => NavPrefs::SETTINGS[$k][0], array_keys($inherited['lock'])))) ?>.</p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="card lv-section">
            <div class="card-header">
                <div>
                    <h3><?= icon('eye', 16) ?> Αποτέλεσμα</h3>
                    <p class="small muted">Τι ισχύει τελικά για <?= e(mb_strtolower($targetName)) ?> και από ποιο επίπεδο προέρχεται.</p>
                </div>
            </div>
            <div class="card-body">
                <table class="table lv-result-table" data-no-cards>
                    <thead><tr><th>Ρύθμιση</th><th>Τιμή</th><th>Προέλευση</th></tr></thead>
                    <tbody>
                    <?php foreach (NavPrefs::SETTINGS as $k => [$label]): ?>
                        <tr>
                            <td><?= e($label) ?></td>
                            <td><?= e($showVal($k, $eff[$k])) ?><?= !empty($effective['lock'][$k]) ? ' <span class="badge badge-muted">' . icon('lock', 10) . ' κλειδωμένο</span>' : '' ?></td>
                            <td><?= $src($effective['source'][$k]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </form>
</div>

<?php
/** @var array $rows  @var array $macros  @var string $section */
use App\Tickets\Lists;
use App\Tickets\Templates;

$custom = [];
foreach ($rows as $r) {
    $custom[$r['key']][] = $r;
}
$depts = Lists::get('departments');
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card">
            <div class="card-header"><h3>Αυτόματα email προς πελάτες</h3></div>
            <div class="card-body">
                <p class="muted small">Γράψτε <code>{{</code> σε θέμα ή κείμενο για λίστα μεταβλητών, ή διαλέξτε από το panel «Μεταβλητές». Η εμφάνιση γύρω από το κείμενο (λογότυπο, χρώματα) ορίζεται στη <a href="<?= url('/settings/tickets/design') ?>">Σχεδίαση email</a>.</p>
                <?php foreach (Templates::DEFAULTS as $key => [$label, $desc, $subject, $body]): ?>
                    <details class="tks-tpl">
                        <summary><b><?= e($label) ?></b> <span class="muted small">· <?= e($desc) ?></span>
                            <?php foreach ($custom[$key] ?? [] as $c): ?><span class="tk-badge" style="--c:<?= $c['active'] ? '#6366f1' : '#94a3b8' ?>"><?= e($c['department_id'] ? Lists::name('departments', $c['department_id'], '') : 'Όλα') ?> · <?= e(strtoupper($c['language'])) ?><?= $c['active'] ? '' : ' · ανενεργό' ?></span><?php endforeach; ?>
                        </summary>
                        <?php foreach (array_merge($custom[$key] ?? [], ($custom[$key] ?? []) ? [] : [['id' => 0, 'department_id' => null, 'language' => 'el', 'subject' => $subject, 'body' => $body, 'active' => 1]]) as $c): ?>
                            <form method="post" action="<?= url('/settings/tickets/templates') ?>" class="form-grid tks-tpl-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="key" value="<?= e($key) ?>">
                                <div class="field">
                                    <label>Τμήμα</label>
                                    <select class="input" name="department_id">
                                        <option value="">Όλα τα τμήματα</option>
                                        <?php foreach ($depts as $did => $d): ?><option value="<?= $did ?>" <?= (int) $c['department_id'] === $did ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="field">
                                    <label>Γλώσσα</label>
                                    <select class="input" name="language"><option value="el" <?= $c['language'] === 'el' ? 'selected' : '' ?>>Ελληνικά</option><option value="en" <?= $c['language'] === 'en' ? 'selected' : '' ?>>English</option></select>
                                </div>
                                <div class="field span-2"><label>Θέμα</label><input class="input" name="subject" value="<?= e($c['subject']) ?>" maxlength="255" required data-tk-vars></div>
                                <div class="field span-2"><label>Κείμενο</label><textarea class="input" name="body" rows="7" maxlength="20000" required data-tk-vars><?= e($c['body']) ?></textarea></div>
                                <label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" <?= $c['active'] ? 'checked' : '' ?>> Ενεργό</label>
                                <div class="tks-form-actions">
                                    <?php if ($c['id']): ?>
                                        <button class="btn btn-ghost btn-sm" form="tks-reset-<?= (int) $c['id'] ?>"><?= icon('refresh', 13) ?> Επαναφορά προεπιλογής</button>
                                    <?php endif; ?>
                                    <button class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Αποθήκευση</button>
                                </div>
                            </form>
                            <?php if ($c['id']): ?><form method="post" id="tks-reset-<?= (int) $c['id'] ?>" action="<?= url('/settings/tickets/templates/' . (int) $c['id'] . '/reset') ?>" data-confirm="Να διαγραφεί η παραλλαγή και να ισχύσει η προεπιλογή;"><?= csrf_field() ?></form><?php endif; ?>
                        <?php endforeach; ?>
                        <p class="muted small">Για διαφορετικό κείμενο ανά τμήμα ή γλώσσα, αλλάξτε τμήμα / γλώσσα και αποθηκεύστε: δημιουργείται νέα παραλλαγή.</p>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>

        <?= partial('tickets/settings/_vars') ?>

        <section class="card" id="macros">
            <div class="card-header"><h3>Macros (έτοιμες απαντήσεις)</h3></div>
            <div class="card-body">
                <?php if ($macros): ?>
                    <ul class="tk-mini-list">
                        <?php foreach ($macros as $m): ?>
                            <li><b><?= e($m['name']) ?></b> <span class="muted small"><?= e(['personal' => 'Προσωπικό · ' . ($m['owner_name'] ?? ''), 'department' => 'Τμήμα · ' . Lists::name('departments', $m['department_id'], ''), 'global' => 'Όλοι'][$m['scope']] ?? $m['scope']) ?> · <?= (int) $m['uses'] ?> χρήσεις</span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="muted">Δεν υπάρχουν macros ακόμα.</p>
                <?php endif; ?>
                <p class="muted small"><?= icon('info', 13) ?> Τα macros δημιουργούνται και επεξεργάζονται από τη σελίδα <a href="<?= url('/settings/tickets/macros') ?>">Macros</a>.</p>
            </div>
        </section>
    </div>
</div>

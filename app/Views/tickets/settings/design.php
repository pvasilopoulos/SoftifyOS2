<?php
/** @var array $layouts  @var array $presets  @var array $usage  @var string $section */
$default = null;
foreach ($layouts as $l) {
    if ((int) $l['is_default']) {
        $default = $l;
    }
}
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <div class="alert <?= $default ? 'alert-success' : 'alert-info' ?>">
            <?= icon($default ? 'check' : 'info', 15) ?>
            <div>
                <?php if ($default): ?>
                    Όλα τα email των tickets (απαντήσεις, προωθήσεις, αυτόματα email) στέλνονται με το πλαίσιο <b><?= e($default['name']) ?></b>,
                    εκτός από τα mailbox που έχουν δικό τους (Email &amp; mailbox → Ρυθμίσεις mailbox).
                <?php else: ?>
                    Δεν έχει οριστεί προεπιλεγμένο πλαίσιο: τα email στέλνονται απλά, με το κείμενο και την υπογραφή.
                    Φτιάξτε ένα πλαίσιο από τα έτοιμα παρακάτω και πατήστε «Ορισμός ως προεπιλογής» όταν είναι έτοιμο.
                <?php endif; ?>
            </div>
        </div>

        <section class="card">
            <div class="card-header"><h3>Πλαίσια email</h3><span class="muted small"><?= count($layouts) ?></span></div>
            <?php if ($layouts): ?>
                <div class="eb-list">
                    <?php foreach ($layouts as $l): $lid = (int) $l['id']; ?>
                        <article class="eb-item<?= (int) $l['is_default'] ? ' is-default' : '' ?>">
                            <a class="eb-item-main" href="<?= url('/settings/tickets/design/' . $lid) ?>">
                                <span class="eb-item-icon"><?= icon('layout', 18) ?></span>
                                <span>
                                    <b><?= e($l['name']) ?></b>
                                    <?php if ((int) $l['is_default']): ?><span class="tk-badge" style="--c:#10b981">Προεπιλογή</span><?php endif; ?>
                                    <span class="muted small d-block">
                                        Έκδοση <?= (int) $l['version'] ?> · <?= e(time_ago((string) ($l['updated_at'] ?? $l['created_at']))) ?><?= $l['updated_by_name'] ? ' · ' . e($l['updated_by_name']) : '' ?>
                                        <?php if (!empty($usage[$lid])): ?> · Mailbox: <?= e(implode(', ', $usage[$lid])) ?><?php endif; ?>
                                    </span>
                                </span>
                            </a>
                            <div class="eb-item-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= url('/settings/tickets/design/' . $lid) ?>"><?= icon('edit', 14) ?> Επεξεργασία</a>
                                <form method="post" action="<?= url('/settings/tickets/design/' . $lid . '/action') ?>">
                                    <?= csrf_field() ?>
                                    <?php if ((int) $l['is_default']): ?>
                                        <button class="btn btn-ghost btn-sm" name="action" value="undefault" data-confirm="Να σταλούν τα email χωρίς πλαίσιο (εκτός από τα mailbox με δικό τους);">Κατάργηση προεπιλογής</button>
                                    <?php else: ?>
                                        <button class="btn btn-ghost btn-sm" name="action" value="default" data-confirm="Όλα τα email των tickets θα στέλνονται με το «<?= e($l['name']) ?>». Συνέχεια;"><?= icon('check', 14) ?> Ορισμός ως προεπιλογής</button>
                                    <?php endif; ?>
                                    <button class="btn btn-ghost btn-sm" name="action" value="duplicate" title="Αντιγραφή"><?= icon('copy', 14) ?><span class="sr-only">Αντιγραφή</span></button>
                                    <?php if (!(int) $l['is_default']): ?>
                                        <button class="btn btn-ghost btn-sm danger" name="action" value="delete" title="Διαγραφή" data-confirm="Να διαγραφεί το πλαίσιο «<?= e($l['name']) ?>» και το ιστορικό του;"><?= icon('trash', 14) ?><span class="sr-only">Διαγραφή</span></button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν πλαίσια ακόμα. Ξεκινήστε από ένα έτοιμο.</p></div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-header"><h3>Νέο πλαίσιο από έτοιμο</h3></div>
            <div class="card-body">
                <div class="eb-presets">
                    <?php foreach ($presets as $key => [$name, $desc, $blocks]): ?>
                        <form method="post" action="<?= url('/settings/tickets/design') ?>" class="eb-preset">
                            <?= csrf_field() ?>
                            <input type="hidden" name="preset" value="<?= e($key) ?>">
                            <div class="eb-preset-art eb-preset-<?= e($key) ?>" aria-hidden="true">
                                <?php foreach ($blocks as $b): ?><i class="eb-pa eb-pa-<?= e($b['type']) ?><?= ($b['style'] ?? '') === 'brand' ? ' is-brand' : '' ?>"></i><?php endforeach; ?>
                            </div>
                            <b><?= e($name) ?></b>
                            <p class="muted small"><?= e($desc) ?></p>
                            <button class="btn btn-ghost btn-sm"><?= icon('plus', 14) ?> Δημιουργία</button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </div>
</div>

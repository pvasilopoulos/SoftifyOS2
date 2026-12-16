<?php
/**
 * Μενού «Στήλες» (Advanced & Ιεραρχία). Οι επιλογές αποθηκεύονται ως προσωπικές στήλες του χρήστη.
 *
 * @var array $groups  ομάδα => [key => ετικέτα]
 * @var bool  $locked
 * @var string $src    προέλευση των στηλών (default|tenant|role|user|mine)
 */
use App\Crm\ListViews;
?>
        <div class="adv-cols">
            <button type="button" class="btn btn-ghost btn-sm" data-adv-cols-toggle aria-expanded="false" aria-controls="adv-cols-menu"><?= icon($locked ? 'lock' : 'columns', 14) ?> Στήλες <span class="count" data-adv-cols-count></span></button>
            <div class="adv-cols-menu" id="adv-cols-menu" hidden>
                <div class="adv-cols-head">
                    <strong>Εμφανιζόμενες στήλες</strong>
                    <?php if (!$locked && $src === 'mine'): ?><button type="button" class="link-btn" data-adv-cols-reset>Επαναφορά</button><?php endif; ?>
                </div>
                <p class="adv-cols-note">Πηγή: <span class="lv-src lv-src-<?= e($src) ?>"><?= e(ListViews::scopeLabel($src)) ?></span><?= $locked ? '' : ' · οι αλλαγές σας αποθηκεύονται στον λογαριασμό σας' ?></p>
                <?php if ($locked): ?><p class="adv-cols-locked"><?= icon('lock', 12) ?> Οι στήλες ορίζονται από τον διαχειριστή.</p><?php endif; ?>
                <?php foreach ($groups as $g => $list): ?>
                    <fieldset <?= $locked ? 'disabled' : '' ?>>
                        <legend><?= e($g) ?></legend>
                        <?php foreach ($list as $k => $label): ?>
                            <label class="check"><input type="checkbox" value="<?= e($k) ?>" data-adv-col> <?= e($label) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
                <?php if (can('crm.customize')): ?><p class="adv-cols-note"><a href="<?= url('/crm/list-views', ['entity' => $entity ?? 'companies']) ?>">Ρυθμίσεις για οργανισμό, ρόλους και χρήστες →</a></p><?php endif; ?>
            </div>
        </div>

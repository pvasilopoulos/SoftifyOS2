<?php
/** @var array $lists, $listUsage */
$listIcons = ['source' => 'globe', 'industry' => 'building', 'lost_reason' => 'flag', 'space_type' => 'grid', 'region' => 'pin', 'fee_schedule' => 'receipt', 'ongoing_status' => 'activity', 'drive' => 'target'];
$listHelp = [
    'source'      => 'Από πού ήρθε η επαφή / πελάτης / ευκαιρία.',
    'industry'    => 'Κλάδος δραστηριότητας πελατών.',
    'lost_reason' => 'Γιατί χάθηκε μια ευκαιρία — τροφοδοτεί τις αναφορές.',
    'space_type'  => 'Κατηγορίες χώρων στα υποκαταστήματα πελατών.',
    'region'         => 'Νομός πελάτη και υποκαταστήματος.',
    'fee_schedule'   => 'Αμοιβολόγιο υποκαταστήματος / χώρου.',
    'ongoing_status' => 'Τρέχουσα κατάσταση υποκαταστήματος / χώρου — το χρώμα φαίνεται στις λίστες.',
    'drive'          => 'Εξόρμηση στην οποία ανήκει το υποκατάστημα / ο χώρος.',
];
?>
<div data-panel="lists" hidden>
    <div class="adm-lists">
        <?php foreach (App\Crm\Lists::TYPES as $type => $title): $items = $lists[$type] ?? []; ?>
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3><?= icon($listIcons[$type] ?? 'list', 16) ?> <?= e($title) ?></h3>
                        <div class="small muted"><?= e($listHelp[$type] ?? '') ?></div>
                    </div>
                    <span class="count"><?= count($items) ?></span>
                </div>
                <ul class="adm-sortable adm-list" data-sortable data-sort-url="<?= url('/crm/settings/lists/order') ?>" data-sort-extra="<?= e(json_encode(['list' => $type])) ?>">
                    <?php foreach ($items as $item): $lid = (int) $item['id']; $uses = $listUsage[$lid] ?? 0; ?>
                        <li data-sort-id="<?= $lid ?>">
                            <span class="adm-handle" data-drag-handle title="Σύρετε"><?= icon('drag', 15) ?></span>
                            <form class="adm-inline" method="post" action="<?= url("/crm/settings/lists/{$lid}") ?>" data-inline-save>
                                <?= csrf_field() ?>
                                <input type="color" class="adm-color" name="color" value="<?= e($item['color']) ?>" aria-label="Χρώμα">
                                <input class="input input-sm" name="label" value="<?= e($item['label']) ?>" maxlength="100" required aria-label="Ετικέτα">
                            </form>
                            <span class="count" title="Χρήσεις"><?= $uses ?></span>
                            <form method="post" action="<?= url("/crm/settings/lists/{$lid}/delete") ?>">
                                <?= csrf_field() ?>
                                <button class="btn-icon danger" title="Διαγραφή" data-confirm="Να διαγραφεί η τιμή «<?= e($item['label']) ?>»;<?= $uses ? " Θα αφαιρεθεί από {$uses} εγγραφές." : '' ?>"><?= icon('trash', 14) ?></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (!$items): ?><div class="empty small"><p>Καμία τιμή ακόμη.</p></div><?php endif; ?>
                <form class="adm-add-row" method="post" action="<?= url('/crm/settings/lists') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="list" value="<?= e($type) ?>">
                    <input type="color" class="adm-color" name="color" value="#64748b" aria-label="Χρώμα">
                    <input class="input input-sm" name="label" placeholder="Νέα τιμή…" maxlength="100" required>
                    <button class="btn btn-ghost btn-sm" title="Προσθήκη"><?= icon('plus', 14) ?></button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>

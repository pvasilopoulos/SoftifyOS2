<?php
/** @var string $folder, array $unread */
$unread ??= [];
?>
<nav class="ms-folders card" style="padding:8px">
    <a class="btn btn-primary" href="<?= url('/m365/mail/compose') ?>" style="justify-content:center;color:#fff;margin-bottom:6px"><?= icon('plus', 16) ?> Νέο email</a>
    <?php foreach (App\Controllers\M365Controller::FOLDERS as $key => [$label, $ic]): ?>
        <a href="<?= url('/m365/mail', ['folder' => $key]) ?>" class="<?= $folder === $key ? 'active' : '' ?>">
            <?= icon($ic, 16) ?> <span style="flex:1"><?= e($label) ?></span>
            <?php if (!empty($unread[$key]) && $key !== 'deleteditems'): ?><b class="small"><?= (int) $unread[$key] ?></b><?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

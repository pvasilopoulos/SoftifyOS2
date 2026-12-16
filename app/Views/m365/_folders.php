<?php
/** @var string $folder, array $unread */
$unread ??= [];
?>
<nav class="mx-folders" aria-label="Φάκελοι email">
    <a class="btn btn-primary mx-compose" href="<?= url('/m365/mail/compose') ?>"><?= icon('edit', 16) ?> <span>Νέο email</span></a>
    <?php foreach (App\Controllers\M365Controller::FOLDERS as $key => [$label, $ic]): ?>
        <a href="<?= url('/m365/mail', ['folder' => $key]) ?>" class="mx-folder<?= $folder === $key ? ' active' : '' ?>" <?= $folder === $key ? 'aria-current="page"' : '' ?>>
            <?= icon($ic, 16) ?> <span><?= e($label) ?></span>
            <?php if (!empty($unread[$key]) && !in_array($key, ['deleteditems', 'sentitems'], true)): ?><b class="mx-count" data-mx-count="<?= e($key) ?>"><?= (int) $unread[$key] ?></b><?php endif; ?>
        </a>
    <?php endforeach; ?>
    <a class="mx-folder mx-outlink" href="https://outlook.office.com/mail/" target="_blank" rel="noopener noreferrer"><?= icon('external', 16) ?> <span>Άνοιγμα στο Outlook</span></a>
</nav>

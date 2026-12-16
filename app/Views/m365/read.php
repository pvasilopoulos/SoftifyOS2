<?php
/** @var array $msg, array $attachments, ?array $crm, string $folder, array $unread — πλήρης σελίδα (κινητό / άμεσος σύνδεσμος) */
?>
<div class="mx mx-single has-pane" data-mx data-folder="<?= e($folder) ?>" data-action-url="<?= e(url('/m365/mail/action')) ?>">
    <?php require __DIR__ . '/_folders.php'; ?>
    <section class="mx-pane card" data-mx-pane>
        <?= partial('m365/_pane', ['msg' => $msg, 'attachments' => $attachments, 'crm' => $crm, 'folder' => $folder]) ?>
    </section>
</div>

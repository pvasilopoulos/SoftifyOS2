<?php
/** @var ?array $original, string $mode, string $to, string $subject */
$reply = $original !== null;
$from = $reply ? ($original['from']['emailAddress'] ?? []) : [];
?>
<div class="page-header">
    <div>
        <h1><?= $reply ? ($mode === 'replyAll' ? 'Απάντηση σε όλους' : 'Απάντηση') : 'Νέο email' ?></h1>
        <?php if ($reply): ?><p class="subtitle"><?= e((string) ($original['subject'] ?: '(χωρίς θέμα)')) ?></p><?php endif; ?>
    </div>
</div>

<form method="post" action="<?= url('/m365/mail/send') ?>" class="card">
    <?= csrf_field() ?>
    <?php if ($reply): ?>
        <input type="hidden" name="reply" value="<?= e($original['id']) ?>">
        <input type="hidden" name="mode" value="<?= e($mode) ?>">
    <?php endif; ?>
    <div class="card-body stack">
        <?php if ($reply): ?>
            <div class="alert alert-info"><?= icon('info', 16) ?>
                <span>Η απάντηση πηγαίνει σε <strong><?= e((string) (($from['name'] ?? '') ?: ($from['address'] ?? ''))) ?></strong><?= $mode === 'replyAll' ? ' και σε όλους τους παραλήπτες' : '' ?>, με το αρχικό μήνυμα από κάτω. Συμπληρώστε «Προς» μόνο για να το αλλάξετε.</span>
            </div>
        <?php endif; ?>
        <div class="field">
            <label for="to">Προς</label>
            <input class="input<?= invalid('to') ?>" id="to" name="to" value="<?= e(old('to', $to)) ?>" placeholder="email@example.com, …" <?= $reply ? '' : 'required' ?> autocomplete="email">
            <?= field_error('to') ?>
        </div>
        <div class="field">
            <label for="cc">Κοιν.</label>
            <input class="input<?= invalid('cc') ?>" id="cc" name="cc" value="<?= e(old('cc')) ?>" placeholder="προαιρετικό">
            <?= field_error('cc') ?>
        </div>
        <?php if (!$reply): ?>
            <div class="field">
                <label for="subject">Θέμα</label>
                <input class="input<?= invalid('subject') ?>" id="subject" name="subject" value="<?= e(old('subject', $subject)) ?>" required maxlength="255">
                <?= field_error('subject') ?>
            </div>
        <?php endif; ?>
        <div class="field">
            <label for="body">Μήνυμα</label>
            <textarea class="input<?= invalid('body') ?>" id="body" name="body" rows="12" required><?= e(old('body')) ?></textarea>
            <?= field_error('body') ?>
        </div>
        <?php if ($reply && !empty($original['bodyPreview'])): ?>
            <blockquote class="muted small" style="border-left:3px solid var(--border);margin:0;padding:6px 12px"><?= e(mb_substr((string) $original['bodyPreview'], 0, 400)) ?>…</blockquote>
        <?php endif; ?>
        <div style="display:flex;gap:8px;justify-content:flex-end">
            <a class="btn btn-ghost" href="<?= url($reply ? '/m365/mail/read' : '/m365/mail', $reply ? ['id' => $original['id']] : []) ?>">Ακύρωση</a>
            <button class="btn btn-primary" type="submit"><?= icon('send', 16) ?> Αποστολή</button>
        </div>
    </div>
</form>

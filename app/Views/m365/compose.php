<?php
/** @var ?array $original, string $mode, string $to, string $subject */
require_once __DIR__ . '/_mailhelpers.php';
$reply = $original !== null;
$from = $reply ? ($original['from']['emailAddress'] ?? []) : [];
$fromName = (string) (($from['name'] ?? '') ?: ($from['address'] ?? ''));
$titles = ['forward' => 'Προώθηση', 'reply' => 'Απάντηση', 'replyAll' => 'Απάντηση σε όλους', 'new' => 'Νέο email'];
$back = $reply ? url('/m365/mail', ['id' => $original['id']]) : url('/m365/mail');
?>
<div class="mx-compose-page">
    <form method="post" action="<?= url('/m365/mail/send') ?>" class="card mx-composer" data-mx-composer>
        <?= csrf_field() ?>
        <?php if ($reply): ?>
            <input type="hidden" name="reply" value="<?= e($original['id']) ?>">
            <input type="hidden" name="mode" value="<?= e($mode) ?>">
        <?php endif; ?>
        <header class="mx-composer-head">
            <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($back) ?>" title="Ακύρωση" aria-label="Ακύρωση"><?= icon('x', 16) ?></a>
            <h1><?= e($titles[$mode] ?? 'Νέο email') ?></h1>
            <button class="btn btn-primary" type="submit" title="Αποστολή (Ctrl+Enter)"><?= icon('send', 16) ?> Αποστολή</button>
        </header>

        <?php if ($reply && $mode !== 'forward'): ?>
            <div class="mx-composer-note">
                <?= icon($mode === 'replyAll' ? 'reply-all' : 'reply', 15) ?>
                <span>Προς <strong><?= e($fromName) ?></strong><?= $mode === 'replyAll' ? ' και όλους τους παραλήπτες' : '' ?>. Συμπληρώστε «Προς» μόνο για να το αλλάξετε.</span>
            </div>
        <?php endif; ?>

        <div class="mx-fields">
            <label class="mx-field<?= invalid('to') ? ' is-invalid' : '' ?>">
                <span>Προς</span>
                <input id="to" name="to" value="<?= e(old('to', $to)) ?>" placeholder="<?= $reply && $mode !== 'forward' ? e($fromName) : 'email@example.com, …' ?>" <?= $reply && $mode !== 'forward' ? '' : 'required' ?> autocomplete="email" <?= $reply && $mode !== 'forward' ? '' : 'autofocus' ?>>
                <button type="button" class="mx-cc-toggle" data-mx-cc>Κοιν.</button>
            </label>
            <?= field_error('to') ?>
            <label class="mx-field" data-mx-cc-row <?= old('cc') ? '' : 'hidden' ?>>
                <span>Κοιν.</span>
                <input id="cc" name="cc" value="<?= e(old('cc')) ?>" placeholder="προαιρετικό">
            </label>
            <?= field_error('cc') ?>
            <?php if (!$reply): ?>
                <label class="mx-field<?= invalid('subject') ? ' is-invalid' : '' ?>">
                    <span>Θέμα</span>
                    <input id="subject" name="subject" value="<?= e(old('subject', $subject)) ?>" required maxlength="255">
                </label>
                <?= field_error('subject') ?>
            <?php else: ?>
                <div class="mx-field is-static"><span>Θέμα</span><b><?= e(($mode === 'forward' ? 'FW: ' : 'RE: ') . ($original['subject'] ?: '(χωρίς θέμα)')) ?></b></div>
            <?php endif; ?>
        </div>

        <div class="mx-editor">
            <textarea id="body" name="body" rows="14" <?= $mode === 'forward' ? '' : 'required' ?> placeholder="<?= $mode === 'forward' ? 'Προσθέστε ένα σημείωμα (προαιρετικό)…' : 'Γράψτε το μήνυμά σας…' ?>" aria-label="Μήνυμα" <?= $reply && $mode !== 'forward' ? 'autofocus' : '' ?> data-mx-body><?= e(old('body')) ?></textarea>
            <?= field_error('body') ?>
            <?php if ($reply && $mode !== 'forward' && App\Integrations\Claude::available()): ?>
                <div class="mx-editor-tools ai-compose" data-ai-compose data-ai-mail="<?= e(url('/ai/mail')) ?>" data-ai-id="<?= e($original['id']) ?>">
                    <?= icon('sparkles', 15) ?>
                    <input class="input" data-ai-hint maxlength="500" placeholder="Οδηγία για το AI (προαιρετικό), π.χ. «ευγενική άρνηση, προτείνω συνάντηση την Τρίτη»" aria-label="Οδηγία για το AI">
                    <button type="button" class="btn btn-ghost btn-sm" data-ai-draft><span class="ai-btn-label">Γράψε απάντηση</span></button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($reply): ?>
            <details class="mx-original" <?= $mode === 'forward' ? 'open' : '' ?>>
                <summary><?= icon('mail', 14) ?> Αρχικό μήνυμα από <?= e($fromName) ?> · <?= e(date('d/m/Y H:i', strtotime((string) ($original['receivedDateTime'] ?? 'now')))) ?><?= !empty($original['hasAttachments']) && $mode === 'forward' ? ' · τα συνημμένα προωθούνται' : '' ?></summary>
                <blockquote><?= nl2br(e(mb_substr((string) ($original['bodyPreview'] ?? ''), 0, 600))) ?>…</blockquote>
            </details>
        <?php endif; ?>
    </form>
</div>

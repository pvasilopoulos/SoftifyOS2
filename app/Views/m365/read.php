<?php
/** @var array $msg, array $attachments, string $back */
$folder = isset(App\Controllers\M365Controller::FOLDERS[$back]) ? $back : 'inbox';
$addr = static fn (array $list) => implode(', ', array_map(
    static fn ($r) => trim(($r['emailAddress']['name'] ?? '') . ' <' . ($r['emailAddress']['address'] ?? '') . '>'), $list
));
$isHtml = strtolower((string) ($msg['body']['contentType'] ?? 'text')) === 'html';
$content = (string) ($msg['body']['content'] ?? '');
// Το σώμα του email εμφανίζεται απομονωμένο: sandbox χωρίς scripts / same-origin και CSP μόνο για εικόνες & στυλ
$doc = '<!DOCTYPE html><html><head><meta charset="utf-8">'
    . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https: data:; style-src \'unsafe-inline\'; font-src https: data:">'
    . '<base target="_blank"><style>body{font:14px/1.55 system-ui,-apple-system,Segoe UI,sans-serif;color:#0f172a;margin:16px;word-wrap:break-word}img{max-width:100%;height:auto}pre{white-space:pre-wrap}</style></head><body>'
    . ($isHtml ? $content : '<pre>' . e($content) . '</pre>') . '</body></html>';
$size = static fn (int $b) => $b > 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
?>
<div class="page-header">
    <div>
        <h1><?= e((string) ($msg['subject'] ?: '(χωρίς θέμα)')) ?></h1>
    </div>
    <div class="actions">
        <?php if (empty($msg['isDraft'])): ?>
            <a class="btn btn-primary" href="<?= url('/m365/mail/compose', ['reply' => $msg['id']]) ?>"><?= icon('send', 16) ?> Απάντηση</a>
            <a class="btn btn-ghost" href="<?= url('/m365/mail/compose', ['reply' => $msg['id'], 'all' => 1]) ?>">Απάντηση σε όλους</a>
        <?php endif; ?>
        <?php if (!empty($msg['webLink'])): ?>
            <a class="btn btn-ghost" href="<?= e($msg['webLink']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external', 16) ?> Outlook</a>
        <?php endif; ?>
    </div>
</div>

<div class="ms-mail">
    <?php $unread = []; require __DIR__ . '/_folders.php'; ?>
    <div class="card">
        <div class="card-body">
            <dl class="ms-meta">
                <dt>Από</dt><dd><?= e($addr([$msg['from'] ?? ['emailAddress' => []]])) ?></dd>
                <dt>Προς</dt><dd><?= e($addr($msg['toRecipients'] ?? [])) ?></dd>
                <?php if (!empty($msg['ccRecipients'])): ?><dt>Κοιν.</dt><dd><?= e($addr($msg['ccRecipients'])) ?></dd><?php endif; ?>
                <dt>Ημ/νία</dt><dd><?= e(date('d/m/Y H:i', strtotime((string) ($msg['receivedDateTime'] ?? $msg['sentDateTime'] ?? 'now')))) ?></dd>
                <?php if ($attachments): ?>
                    <dt>Συνημμένα</dt>
                    <dd><?php foreach ($attachments as $a): ?><span class="badge badge-muted"><?= icon('file', 12) ?> <?= e((string) $a['name']) ?> · <?= e($size((int) ($a['size'] ?? 0))) ?></span> <?php endforeach; ?>
                        <span class="help">Άνοιγμα από το Outlook.</span></dd>
                <?php endif; ?>
            </dl>
        </div>
        <iframe class="ms-body" title="Περιεχόμενο email" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" srcdoc="<?= e($doc) ?>" data-ms-body></iframe>
    </div>
</div>

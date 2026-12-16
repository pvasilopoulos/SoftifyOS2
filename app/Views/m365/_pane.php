<?php
/** @var array $msg, array $attachments, ?array $crm, string $folder */
require_once __DIR__ . '/_mailhelpers.php';
$f = $msg['from']['emailAddress'] ?? ['name' => '', 'address' => ''];
$fromName = (string) (($f['name'] ?? '') ?: ($f['address'] ?? ''));
$fromAddr = (string) ($f['address'] ?? '');
$names = static fn (array $list) => implode(', ', array_map(static fn ($r) => (string) (($r['emailAddress']['name'] ?? '') ?: ($r['emailAddress']['address'] ?? '')), $list));
$when = (string) ($msg['receivedDateTime'] ?? $msg['sentDateTime'] ?? '');
$isHtml = strtolower((string) ($msg['body']['contentType'] ?? 'text')) === 'html';
$content = (string) ($msg['body']['content'] ?? '');
$flagged = ($msg['flag']['flagStatus'] ?? '') === 'flagged';
$draft = !empty($msg['isDraft']);
$id = (string) $msg['id'];
// Το σώμα εμφανίζεται απομονωμένο: sandbox χωρίς scripts / same-origin και CSP μόνο για εικόνες & στυλ
$doc = '<!DOCTYPE html><html><head><meta charset="utf-8">'
    . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https: data:; style-src \'unsafe-inline\'; font-src https: data:">'
    . '<base target="_blank"><style>html{background:#fff}body{font:14px/1.6 system-ui,-apple-system,Segoe UI,sans-serif;color:#0f172a;margin:0;padding:4px 2px 24px;word-wrap:break-word}img{max-width:100%;height:auto}pre{white-space:pre-wrap;font:inherit}a{color:#4f46e5}blockquote{border-left:3px solid #e2e8f0;margin:8px 0;padding-left:12px;color:#475569}</style></head><body>'
    . ($isHtml ? $content : '<pre>' . e($content) . '</pre>') . '</body></html>';
$act = static fn (string $do, string $ic, string $label, string $extra = '') => '<form method="post" action="' . e(url('/m365/mail/action')) . '" data-mx-act="' . e($do) . '">'
    . csrf_field() . '<input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="folder" value="' . e($folder) . '"><input type="hidden" name="do" value="' . e($do) . '">'
    . '<button class="btn btn-ghost btn-sm btn-icon-only ' . $extra . '" type="submit" title="' . e($label) . '" aria-label="' . e($label) . '">' . icon($ic, 16) . '</button></form>';
?>
<?php $ai = !$draft && App\Integrations\Claude::available(); ?>
<article class="mx-read" data-mx-read="<?= e($id) ?>"<?= $ai ? ' data-ai-mail="' . e(url('/ai/mail')) . '"' : '' ?>>
    <header class="mx-read-bar">
        <a class="btn btn-ghost btn-sm mx-back" href="<?= e(url('/m365/mail', ['folder' => $folder])) ?>" data-mx-close aria-label="Πίσω στη λίστα"><?= icon('back', 18) ?></a>
        <div class="mx-read-actions">
            <?php if (!$draft): ?>
                <a class="btn btn-ghost btn-sm mx-desk" href="<?= e(url('/m365/mail/compose', ['reply' => $id])) ?>" title="Απάντηση"><?= icon('reply', 16) ?><span class="mx-lbl"> Απάντηση</span></a>
                <a class="btn btn-ghost btn-sm btn-icon-only mx-desk" href="<?= e(url('/m365/mail/compose', ['reply' => $id, 'all' => 1])) ?>" title="Απάντηση σε όλους" aria-label="Απάντηση σε όλους"><?= icon('reply-all', 16) ?></a>
                <a class="btn btn-ghost btn-sm btn-icon-only mx-desk" href="<?= e(url('/m365/mail/compose', ['forward' => $id])) ?>" title="Προώθηση" aria-label="Προώθηση"><?= icon('forward', 16) ?></a>
                <?php if ($ai): ?>
                    <button type="button" class="btn btn-ghost btn-sm ai-btn" data-ai-mail-summary title="Σύνοψη με AI"><?= icon('sparkles', 16) ?><span class="mx-lbl"> Σύνοψη</span></button>
                <?php endif; ?>
                <span class="mx-sep"></span>
            <?php endif; ?>
            <?php if ($folder !== 'archive'): ?><?= $act('archive', 'archive', 'Αρχειοθέτηση') ?><?php endif; ?>
            <?php if ($folder !== 'deleteditems'): ?><?= $act('delete', 'trash', 'Διαγραφή') ?><?php endif; ?>
            <span class="mx-desk"><?= $act('unread', 'mail', 'Σήμανση ως μη αναγνωσμένο') ?></span>
            <?= $act($flagged ? 'unflag' : 'flag', 'flag', $flagged ? 'Αφαίρεση σημαίας' : 'Σημαία', $flagged ? 'is-flagged' : '') ?>
            <?php if (!empty($msg['webLink'])): ?>
                <a class="btn btn-ghost btn-sm btn-icon-only mx-desk" href="<?= e((string) $msg['webLink']) ?>" target="_blank" rel="noopener noreferrer" title="Άνοιγμα στο Outlook" aria-label="Άνοιγμα στο Outlook"><?= icon('external', 16) ?></a>
            <?php endif; ?>
            <div class="dropdown mx-mob" data-dropdown>
                <button type="button" class="btn btn-ghost btn-sm btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 18) ?></button>
                <div class="dropdown-menu">
                    <?php if (!$draft): ?>
                        <a href="<?= e(url('/m365/mail/compose', ['reply' => $id])) ?>"><?= icon('reply', 16) ?> Απάντηση</a>
                        <a href="<?= e(url('/m365/mail/compose', ['reply' => $id, 'all' => 1])) ?>"><?= icon('reply-all', 16) ?> Απάντηση σε όλους</a>
                        <a href="<?= e(url('/m365/mail/compose', ['forward' => $id])) ?>"><?= icon('forward', 16) ?> Προώθηση</a>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('/m365/mail/action')) ?>" data-mx-act="unread"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($id) ?>"><input type="hidden" name="folder" value="<?= e($folder) ?>"><input type="hidden" name="do" value="unread"><button type="submit"><?= icon('mail', 16) ?> Σήμανση ως μη αναγνωσμένο</button></form>
                    <?php if (!empty($msg['webLink'])): ?><a href="<?= e((string) $msg['webLink']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external', 16) ?> Άνοιγμα στο Outlook</a><?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <div class="mx-read-scroll">
        <h2 class="mx-read-subj">
            <?php if (($msg['importance'] ?? '') === 'high'): ?><span class="mx-imp" title="Υψηλή σημασία">!</span><?php endif; ?>
            <?= e((string) ($msg['subject'] ?: '(χωρίς θέμα)')) ?>
        </h2>

        <div class="mx-sender">
            <?= ms_avatar((string) ($f['name'] ?? ''), $fromAddr, 'lg') ?>
            <div class="mx-sender-info">
                <div class="mx-sender-name"><strong><?= e($fromName) ?></strong><?php if ($fromAddr !== '' && $fromAddr !== $fromName): ?> <a class="muted small" href="mailto:<?= e($fromAddr) ?>" data-no-tab><?= e($fromAddr) ?></a><?php endif; ?></div>
                <div class="muted small">Προς: <?= e($names($msg['toRecipients'] ?? []) ?: '—') ?><?php if (!empty($msg['ccRecipients'])): ?> · Κοιν.: <?= e($names($msg['ccRecipients'])) ?><?php endif; ?></div>
            </div>
            <time class="muted small" datetime="<?= e($when) ?>" title="<?= e($when ? date('d/m/Y H:i', strtotime($when)) : '') ?>"><?= e($when ? date('d/m/Y H:i', strtotime($when)) : '') ?></time>
        </div>
        <?php if ($ai): ?><div class="ai-mail-out" data-ai-out hidden aria-live="polite"></div><?php endif; ?>

        <?php if ($crm): ?>
            <div class="mx-crm-card">
                <?= icon($crm['type'] === 'contact' ? 'user' : 'building', 15) ?>
                <span><?= $crm['type'] === 'contact' ? 'Επαφή CRM' : 'Πελάτης CRM' ?>:
                    <a href="<?= e($crm['url']) ?>"><?= e($crm['name']) ?></a>
                    <?php if (!empty($crm['company'])): ?> · <a href="<?= e($crm['company_url']) ?>"><?= e($crm['company']) ?></a><?php endif; ?>
                </span>
            </div>
        <?php elseif ($fromAddr !== '' && !$draft && $folder === 'inbox' && can('crm.contacts.create')):
            $parts = preg_split('/\s+/u', trim((string) ($f['name'] ?? '')), 2) ?: [];
            ?>
            <div class="mx-crm-card is-new">
                <?= icon('user-plus', 15) ?>
                <span>Ο αποστολέας δεν είναι στο CRM.
                    <a href="<?= e(url('/crm/contacts/create', ['email' => $fromAddr, 'first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? ''])) ?>">Νέα επαφή</a>
                </span>
            </div>
        <?php endif; ?>

        <?php if ($attachments): ?>
            <div class="mx-atts" aria-label="Συνημμένα">
                <?php foreach ($attachments as $a): ?>
                    <a class="mx-att" href="<?= e(url('/m365/mail/attachment', ['id' => $id, 'att' => (string) $a['id']])) ?>" download title="Λήψη <?= e((string) $a['name']) ?>">
                        <span class="mx-att-ic"><?= e(ms_file_icon((string) $a['name'])) ?></span>
                        <span class="mx-att-name"><?= e((string) $a['name']) ?><small><?= e(ms_size((int) ($a['size'] ?? 0))) ?></small></span>
                        <?= icon('download', 14) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <iframe class="mx-body" title="Περιεχόμενο email" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" srcdoc="<?= e($doc) ?>"></iframe>
    </div>

    <?php if (!$draft): ?>
        <form class="mx-quick" method="post" action="<?= e(url('/m365/mail/send')) ?>" data-mx-quick>
            <?= csrf_field() ?>
            <input type="hidden" name="reply" value="<?= e($id) ?>">
            <input type="hidden" name="mode" value="reply">
            <input type="hidden" name="folder" value="<?= e($folder) ?>">
            <input type="hidden" name="pane" value="1">
            <?= ms_avatar((string) (App\Core\Auth::user()['name'] ?? ''), 'me', 'sm') ?>
            <textarea name="body" rows="1" class="input" placeholder="Γρήγορη απάντηση…" title="Απάντηση σε <?= e($fromName) ?>" aria-label="Γρήγορη απάντηση" required data-mx-autogrow></textarea>
            <?php if ($ai): ?>
                <button type="button" class="btn btn-ghost btn-sm btn-icon-only ai-btn" data-ai-draft title="Πρόταση απάντησης με AI (ό,τι γράψετε γίνεται οδηγία)" aria-label="Πρόταση απάντησης με AI"><?= icon('sparkles', 16) ?></button>
            <?php endif; ?>
            <button class="btn btn-primary btn-sm" type="submit" title="Αποστολή (Ctrl+Enter)"><?= icon('send', 15) ?><span class="mx-lbl"> Αποστολή</span></button>
        </form>
    <?php endif; ?>
</article>

<?php
/** @var string $folder, string $q, int $page, bool $more, array $messages, array $unread */
$sent = in_array($folder, ['sentitems', 'drafts'], true);
$when = static function (?string $dt): string {
    if (!$dt) { return ''; }
    $t = strtotime($dt);
    return date('Y-m-d', $t) === date('Y-m-d') ? date('H:i', $t) : (date('Y', $t) === date('Y') ? date('d/m', $t) : date('d/m/Y', $t));
};
$who = static function (array $m) use ($sent): string {
    if ($sent) {
        $names = array_map(static fn ($r) => $r['emailAddress']['name'] ?: $r['emailAddress']['address'], $m['toRecipients'] ?? []);
        return $names ? 'Προς: ' . implode(', ', $names) : '(χωρίς παραλήπτη)';
    }
    return (string) ($m['from']['emailAddress']['name'] ?? '') ?: (string) ($m['from']['emailAddress']['address'] ?? '');
};
?>
<div class="page-header">
    <div>
        <h1>Email</h1>
        <p class="subtitle"><?= e(App\Controllers\M365Controller::FOLDERS[$folder][0]) ?> · Microsoft 365</p>
    </div>
    <form class="actions" method="get" action="<?= url('/m365/mail') ?>">
        <input type="hidden" name="folder" value="<?= e($folder) ?>">
        <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Αναζήτηση στο email…" aria-label="Αναζήτηση στο email">
    </form>
</div>

<div class="ms-mail">
    <?php require __DIR__ . '/_folders.php'; ?>
    <div class="card">
        <?php if (!$messages): ?>
            <div class="empty"><?= icon('mail', 28) ?><h3><?= $q !== '' ? 'Δεν βρέθηκαν μηνύματα' : 'Κανένα μήνυμα' ?></h3></div>
        <?php else: ?>
            <ul class="ms-list">
                <?php foreach ($messages as $m): ?>
                    <li><a href="<?= url('/m365/mail/read', ['id' => $m['id'], 'folder' => $folder]) ?>" class="<?= empty($m['isRead']) && !$sent ? 'unread' : '' ?>">
                        <span class="ms-from"><?= e($who($m)) ?></span>
                        <span class="ms-subj">
                            <?php if (!empty($m['hasAttachments'])): ?><?= icon('link', 12) ?> <?php endif; ?>
                            <?php if (($m['importance'] ?? '') === 'high'): ?><span style="color:#ef4444">!</span> <?php endif; ?>
                            <?= e((string) ($m['subject'] ?: '(χωρίς θέμα)')) ?>
                            <span class="ms-prev"> — <?= e(mb_substr((string) $m['bodyPreview'], 0, 140)) ?></span>
                        </span>
                        <time><?= e($when($sent ? ($m['sentDateTime'] ?? null) : ($m['receivedDateTime'] ?? null))) ?></time>
                    </a></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($page > 1 || $more): ?>
                <div class="card-body" style="display:flex;justify-content:space-between;border-top:1px solid var(--border)">
                    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= url('/m365/mail', ['folder' => $folder, 'page' => $page - 1]) ?>"><?= icon('back', 14) ?> Νεότερα</a><?php else: ?><span></span><?php endif; ?>
                    <?php if ($more): ?><a class="btn btn-ghost btn-sm" href="<?= url('/m365/mail', ['folder' => $folder, 'page' => $page + 1]) ?>">Παλαιότερα →</a><?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

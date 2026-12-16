<?php
/** @var string $folder, $q, $filter, $selected; int $page; bool $more; array $messages, $unread, $crm; ?array $pane */
use App\Controllers\M365Controller;

require_once __DIR__ . '/_mailhelpers.php';
$sent = in_array($folder, ['sentitems', 'drafts'], true);
$base = ['folder' => $folder] + ($q !== '' ? ['q' => $q] : []) + ($filter !== '' ? ['filter' => $filter] : []);
$who = static function (array $m) use ($sent): array {
    if ($sent) {
        $r = $m['toRecipients'][0]['emailAddress'] ?? ['name' => '', 'address' => ''];
        $names = array_map(static fn ($x) => $x['emailAddress']['name'] ?: $x['emailAddress']['address'], $m['toRecipients'] ?? []);
        return [$names ? implode(', ', $names) : '(χωρίς παραλήπτη)', (string) ($r['address'] ?? ''), (string) ($r['name'] ?? '')];
    }
    $f = $m['from']['emailAddress'] ?? [];
    return [(string) (($f['name'] ?? '') ?: ($f['address'] ?? '')), (string) ($f['address'] ?? ''), (string) ($f['name'] ?? '')];
};
$folderLabel = M365Controller::FOLDERS[$folder][0];
$groups = [];
foreach ($messages as $m) {
    $groups[$q !== '' ? 'Αποτελέσματα αναζήτησης' : ms_group($sent ? ($m['sentDateTime'] ?? null) : ($m['receivedDateTime'] ?? null))][] = $m;
}
?>
<div class="mx<?= $pane ? ' has-pane' : '' ?>" data-mx data-folder="<?= e($folder) ?>" data-pane-url="<?= e(url('/m365/mail/read')) ?>" data-action-url="<?= e(url('/m365/mail/action')) ?>"
     data-swipe-left="<?= $folder === 'archive' ? '' : 'archive' ?>" data-swipe-right="<?= $folder === 'deleteditems' ? '' : 'delete' ?>">
    <?php require __DIR__ . '/_folders.php'; ?>

    <section class="mx-list card" aria-label="<?= e($folderLabel) ?>">
        <header class="mx-list-head">
            <div class="mx-list-title">
                <h1><?= e($folderLabel) ?></h1>
                <?php if (!empty($unread[$folder]) && !$sent): ?><span class="muted small"><?= (int) $unread[$folder] ?> μη αναγνωσμένα</span><?php endif; ?>
                <a class="btn btn-ghost btn-sm btn-icon-only mx-refresh" href="<?= e(url('/m365/mail', $base)) ?>" title="Ανανέωση" aria-label="Ανανέωση"><?= icon('refresh', 15) ?></a>
            </div>
            <form class="mx-search" method="get" action="<?= url('/m365/mail') ?>" role="search">
                <input type="hidden" name="folder" value="<?= e($folder) ?>">
                <?= icon('search', 15) ?>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Αναζήτηση σε <?= e(mb_strtolower($folderLabel)) ?>…" aria-label="Αναζήτηση στο email" data-mx-search>
                <?php if ($q !== ''): ?><a href="<?= e(url('/m365/mail', ['folder' => $folder])) ?>" class="mx-search-clear" aria-label="Καθαρισμός αναζήτησης"><?= icon('x', 14) ?></a><?php endif; ?>
            </form>
            <?php if ($q === ''): ?>
                <div class="mx-filters" role="tablist" aria-label="Φίλτρο">
                    <a href="<?= e(url('/m365/mail', ['folder' => $folder])) ?>" class="<?= $filter === '' ? 'active' : '' ?>" role="tab" aria-selected="<?= $filter === '' ? 'true' : 'false' ?>">Όλα</a>
                    <?php foreach (M365Controller::FILTERS as $fk => [$fl]): ?>
                        <a href="<?= e(url('/m365/mail', ['folder' => $folder, 'filter' => $fk])) ?>" class="<?= $filter === $fk ? 'active' : '' ?>" role="tab" aria-selected="<?= $filter === $fk ? 'true' : 'false' ?>"><?= e($fl) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </header>

        <?php if (!$messages): ?>
            <div class="mx-empty">
                <?= icon($q !== '' ? 'search' : 'inbox', 32) ?>
                <h3><?= $q !== '' ? 'Δεν βρέθηκαν μηνύματα' : ($filter !== '' ? 'Κανένα μήνυμα με αυτό το φίλτρο' : 'Ο φάκελος είναι άδειος') ?></h3>
                <?php if ($q !== '' || $filter !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/m365/mail', ['folder' => $folder])) ?>">Εμφάνιση όλων</a><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="mx-items" data-mx-items>
                <?php foreach ($groups as $gl => $list): ?>
                    <div class="mx-group"><?= e($gl) ?></div>
                    <ul>
                        <?php foreach ($list as $m):
                            [$label, $addr, $name] = $who($m);
                            $isUnread = empty($m['isRead']) && !$sent;
                            $flagged = ($m['flag']['flagStatus'] ?? '') === 'flagged';
                            $match = $crm[mb_strtolower((string) ($m['from']['emailAddress']['address'] ?? ''))] ?? null;
                            $href = url('/m365/mail/read', ['id' => $m['id'], 'folder' => $folder]);
                            ?>
                            <li>
                                <a href="<?= e($href) ?>" class="mx-item<?= $isUnread ? ' unread' : '' ?><?= $selected === $m['id'] ? ' active' : '' ?>" data-mx-item="<?= e($m['id']) ?>" data-deep="<?= e(url('/m365/mail', $base + ['id' => $m['id']])) ?>">
                                    <?= ms_avatar($name, $addr) ?>
                                    <span class="mx-item-main">
                                        <span class="mx-item-top">
                                            <span class="mx-from"><?= $m['isDraft'] ?? false ? '<em class="mx-draft">Πρόχειρο</em> ' : '' ?><?= e($label) ?></span>
                                            <time datetime="<?= e((string) ($sent ? ($m['sentDateTime'] ?? '') : ($m['receivedDateTime'] ?? ''))) ?>"><?= e(ms_when($sent ? ($m['sentDateTime'] ?? null) : ($m['receivedDateTime'] ?? null))) ?></time>
                                        </span>
                                        <span class="mx-subj">
                                            <?php if (($m['importance'] ?? '') === 'high'): ?><span class="mx-imp" title="Υψηλή σημασία">!</span><?php endif; ?>
                                            <?= e((string) ($m['subject'] ?: '(χωρίς θέμα)')) ?>
                                        </span>
                                        <span class="mx-prev"><?= e(mb_substr((string) $m['bodyPreview'], 0, 160)) ?></span>
                                        <?php if ($match || !empty($m['hasAttachments']) || $flagged): ?>
                                            <span class="mx-tags">
                                                <?php if ($match): ?><span class="mx-crm" title="<?= $match['type'] === 'contact' ? 'Επαφή CRM' : 'Πελάτης CRM' ?>"><?= icon($match['type'] === 'contact' ? 'user' : 'building', 11) ?> <?= e($match['company'] ?? $match['name']) ?></span><?php endif; ?>
                                                <?php if (!empty($m['hasAttachments'])): ?><span class="mx-ic" title="Συνημμένα"><?= icon('paperclip', 13) ?></span><?php endif; ?>
                                                <?php if ($flagged): ?><span class="mx-ic mx-flag" title="Με σημαία"><?= icon('flag', 13) ?></span><?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($isUnread): ?><span class="mx-dot" aria-label="Μη αναγνωσμένο"></span><?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </div>
            <?php if ($page > 1 || $more): ?>
                <footer class="mx-pager">
                    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/m365/mail', $base + ['page' => $page - 1])) ?>"><?= icon('back', 14) ?> Νεότερα</a><?php else: ?><span></span><?php endif; ?>
                    <span class="muted small">Σελίδα <?= $page ?></span>
                    <?php if ($more): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/m365/mail', $base + ['page' => $page + 1])) ?>">Παλαιότερα →</a><?php else: ?><span></span><?php endif; ?>
                </footer>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <a class="mx-fab" href="<?= url('/m365/mail/compose') ?>" aria-label="Νέο email"><?= icon('edit', 20) ?><span>Νέο</span></a>

    <section class="mx-pane card" data-mx-pane aria-live="polite">
        <?php if ($pane): ?>
            <?= partial('m365/_pane', $pane + ['folder' => $folder]) ?>
        <?php else: ?>
            <div class="mx-pane-empty">
                <?= icon('mail-open', 40) ?>
                <h3>Επιλέξτε ένα μήνυμα</h3>
                <p class="muted small">Με <kbd>J</kbd> / <kbd>K</kbd> μετακινείστε στη λίστα.</p>
            </div>
        <?php endif; ?>
    </section>
</div>

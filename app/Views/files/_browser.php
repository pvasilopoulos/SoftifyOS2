<?php
/**
 * Διαχείριση αρχείων (κοινό component).
 * @var string $type  τύπος εγγραφής (company, contact, deal, branch, quote, invoice, org) ή '' για όλα
 * @var int    $id    id εγγραφής
 * @var bool   $all   κεντρική σελίδα (όλες οι εγγραφές)
 */
$type ??= '';
$id ??= 0;
$all ??= false;
$kinds = App\Files\Files::KINDS;
$entityTypes = array_map(static fn ($d) => $d[4], App\Files\Files::ENTITIES);
$icons = ['folder', 'folder-plus', 'file', 'image', 'download', 'upload', 'eye', 'edit', 'trash', 'star', 'more', 'refresh', 'clock', 'x', 'check',
    'chevron', 'tag', 'swap', 'archive', 'grid', 'list', 'search', 'paperclip', 'mail', 'package', 'video', 'columns', 'link', 'building', 'user', 'target', 'layers', 'receipt', 'briefcase'];
?>
<div class="fb<?= $all ? ' fb-all' : '' ?>" data-fb
     data-type="<?= e($type) ?>" data-id="<?= (int) $id ?>" data-all="<?= $all ? '1' : '0' ?>"
     data-base="<?= e(url('/files')) ?>" data-max="<?= App\Files\Files::maxBytes('files') ?>" data-accept="<?= e(App\Files\UploadPolicy::effective('files')['accept']) ?>">

    <div class="fb-drop" data-fb-drop hidden>
        <div><?= icon('upload', 32) ?><strong>Αφήστε τα αρχεία εδώ</strong><span data-fb-drop-where></span></div>
    </div>

    <div class="fb-toolbar">
        <div class="fb-search">
            <?= icon('search', 15) ?>
            <input type="search" class="input input-sm" placeholder="Αναζήτηση σε όνομα, ετικέτες, περιγραφή…" data-fb-q>
        </div>
        <select class="input input-sm" data-fb-kind aria-label="Τύπος αρχείου">
            <option value="">Όλοι οι τύποι</option>
            <?php foreach ($kinds as $k => [$label]): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach ?>
            <option value="other">Άλλα</option>
        </select>
        <?php if ($all): ?>
            <select class="input input-sm" data-fb-entity aria-label="Εγγραφή">
                <option value="">Όλες οι εγγραφές</option>
                <?php foreach ($entityTypes as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach ?>
            </select>
            <select class="input input-sm" data-fb-user aria-label="Ανέβηκε από">
                <option value="">Όλοι οι χρήστες</option>
                <?php foreach ($users ?? [] as $u): ?><option value="<?= e($u['name']) ?>"><?= e($u['name']) ?></option><?php endforeach ?>
            </select>
        <?php endif ?>
        <select class="input input-sm" data-fb-period aria-label="Περίοδος">
            <option value="">Οποτεδήποτε</option>
            <option value="7">Τελευταίες 7 ημέρες</option>
            <option value="30">Τελευταίες 30 ημέρες</option>
            <option value="365">Τελευταίος χρόνος</option>
        </select>
        <select class="input input-sm" data-fb-sort aria-label="Ταξινόμηση">
            <option value="date">Νεότερα πρώτα</option>
            <option value="date_asc">Παλαιότερα πρώτα</option>
            <option value="name">Όνομα (Α-Ω)</option>
            <option value="size">Μεγαλύτερα πρώτα</option>
            <option value="type">Τύπος</option>
        </select>
        <button type="button" class="chip-btn" data-fb-starred title="Μόνο με αστέρι" aria-pressed="false"><?= icon('star', 14) ?></button>
        <div class="fb-view" role="group" aria-label="Προβολή">
            <button type="button" data-fb-view="list" title="Λίστα" class="active"><?= icon('list', 15) ?></button>
            <button type="button" data-fb-view="grid" title="Πλέγμα"><?= icon('grid', 15) ?></button>
        </div>
        <div class="fb-actions">
            <button type="button" class="btn btn-ghost btn-sm" data-fb-trash hidden title="Κάδος"><?= icon('trash', 15) ?> <span>Κάδος</span></button>
            <button type="button" class="btn btn-ghost btn-sm" data-fb-newfolder hidden title="Νέος φάκελος"><?= icon('folder-plus', 15) ?> <span>Φάκελος</span></button>
            <label class="btn btn-primary btn-sm" data-fb-upload hidden>
                <?= icon('upload', 15) ?> <span>Ανέβασμα</span>
                <input type="file" multiple hidden data-fb-input>
            </label>
        </div>
    </div>

    <div class="fb-path" data-fb-path></div>

    <div class="fb-progress" data-fb-progress hidden>
        <div class="fb-progress-text" data-fb-progress-text></div>
        <div class="fb-progress-bar"><i data-fb-progress-bar></i></div>
    </div>

    <div class="fb-bulk" data-fb-bulk hidden>
        <strong data-fb-selcount></strong>
        <button type="button" class="btn btn-ghost btn-sm" data-fb-bulk-do="zip"><?= icon('download', 14) ?> Λήψη (zip)</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fb-bulk-do="star"><?= icon('star', 14) ?> Αστέρι</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fb-bulk-do="move" data-need="edit"><?= icon('folder', 14) ?> Μετακίνηση</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fb-bulk-do="tag" data-need="edit"><?= icon('tag', 14) ?> Ετικέτα</button>
        <button type="button" class="btn btn-ghost btn-sm danger" data-fb-bulk-do="delete" data-need="delete"><?= icon('trash', 14) ?> Διαγραφή</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fb-bulk-do="restore" data-need="delete"><?= icon('refresh', 14) ?> Επαναφορά</button>
        <button type="button" class="btn btn-ghost btn-sm danger" data-fb-bulk-do="purge" data-need="delete"><?= icon('trash', 14) ?> Οριστική διαγραφή</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fb-bulk-clear><?= icon('x', 14) ?></button>
    </div>

    <div class="fb-summary muted small" data-fb-summary></div>

    <div class="fb-body" data-fb-body>
        <div class="fb-loading muted"><span class="spinner"></span> Φόρτωση αρχείων…</div>
    </div>

    <div hidden data-fb-icons>
        <?php foreach ($icons as $i): ?><span data-i="<?= e($i) ?>"><?= icon($i, 16) ?></span><?php endforeach ?>
    </div>
</div>

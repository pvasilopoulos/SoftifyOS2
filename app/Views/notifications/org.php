<?php
/** @var array $defaults, array $roles, array $teams, array $users, array $recent, ?array $stats, int $cron */
use App\Notifications\Announcements;
use App\Notifications\Notifier;

$cronOk = $cron > time() - 1800;
?>
<div class="page-header">
    <div>
        <h1><?= icon('megaphone', 22) ?> Ειδοποιήσεις οργανισμού</h1>
        <p class="subtitle">Προεπιλογές για τα μέλη, κατηγορίες που δεν μπορούν να απενεργοποιηθούν και ανακοινώσεις προς όλους ή σε ρόλους, ομάδες και μέλη.</p>
    </div>
</div>

<div class="ms-grid up-summary">
    <div class="ms-tile"><?= icon('bell', 18) ?><div><strong><?= number_format((int) ($stats['total'] ?? 0), 0, ',', '.') ?> ειδοποιήσεις</strong><small>τις τελευταίες 30 ημέρες σε <?= $pp = (int) ($stats['people'] ?? 0) ?> <?= $pp === 1 ? 'μέλος' : 'μέλη' ?> · <?= (int) ($stats['unread'] ?? 0) ?> αδιάβαστες</small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $cronOk ? 'on' : '' ?>" style="margin-top:7px"></span><div><strong>Υπενθυμίσεις: <?= $cronOk ? 'με προγραμματισμένη εργασία' : 'χωρίς προγραμματισμένη εργασία' ?></strong>
        <small><?= $cronOk ? 'Τελευταία εκτέλεση ' . e(date('d/m H:i', $cron)) . '.' : 'Δημιουργούνται όσο κάποιος έχει ανοιχτή την εφαρμογή. Για ακρίβεια, ορίστε στο Plesk → Scheduled Tasks: php scripts/cron.php κάθε 5 λεπτά.' ?></small></div></div>
</div>

<div class="tabs" data-tabs>
    <button type="button" data-tab="defaults"><?= icon('settings', 16) ?> Προεπιλογές</button>
    <button type="button" data-tab="announce"><?= icon('megaphone', 16) ?> Ανακοινώσεις</button>
</div>

<div data-panel="defaults" hidden>
    <form method="post" action="<?= url('/settings/notifications') ?>" class="stack">
        <?= csrf_field() ?>
        <div class="alert alert-info" style="display:block">
            Οι προεπιλογές ισχύουν για όσα μέλη δεν έχουν αλλάξει τις δικές τους ρυθμίσεις. Μια <strong>υποχρεωτική</strong> κατηγορία εμφανίζεται πάντα στο κουδούνι·
            ο χρήστης επιλέγει μόνο αν θα βλέπει και ειδοποίηση browser.
        </div>
        <div class="card">
            <div class="ntfs-table ntfs-table-4" role="table">
                <div class="ntfs-row ntfs-headrow" role="row">
                    <span role="columnheader">Κατηγορία</span>
                    <span role="columnheader" class="ntfs-c">Στην εφαρμογή</span>
                    <span role="columnheader" class="ntfs-c">Στον browser</span>
                    <span role="columnheader" class="ntfs-c">Υποχρεωτική</span>
                </div>
                <?php foreach (Notifier::CATEGORIES as $k => [$label, $desc, $ic, $inApp, $browser, $always]):
                    $d = $defaults[$k] ?? ['in_app' => (bool) $inApp, 'browser' => (bool) $browser, 'locked' => $always]; ?>
                    <div class="ntfs-row" role="row">
                        <span class="ntfs-cat" role="cell">
                            <span class="ntfp-cat-ic ntf-c-<?= e($k) ?>"><?= icon($ic, 16) ?></span>
                            <span><strong><?= e($label) ?></strong><small class="muted"><?= e($desc) ?></small></span>
                        </span>
                        <span class="ntfs-c" role="cell"><label class="switch"><input type="checkbox" name="d[<?= e($k) ?>][in_app]" value="1" <?= ($d['in_app'] || $always) ? 'checked' : '' ?> <?= $always ? 'disabled' : '' ?> aria-label="<?= e($label) ?>: στην εφαρμογή"><i></i></label></span>
                        <span class="ntfs-c" role="cell"><label class="switch"><input type="checkbox" name="d[<?= e($k) ?>][browser]" value="1" <?= $d['browser'] ? 'checked' : '' ?> aria-label="<?= e($label) ?>: στον browser"><i></i></label></span>
                        <span class="ntfs-c" role="cell"><label class="switch" title="<?= $always ? 'Πάντα υποχρεωτική' : 'Τα μέλη δεν μπορούν να την απενεργοποιήσουν' ?>"><input type="checkbox" name="d[<?= e($k) ?>][locked]" value="1" <?= ($d['locked'] || $always) ? 'checked' : '' ?> <?= $always ? 'disabled' : '' ?> aria-label="<?= e($label) ?>: υποχρεωτική"><i></i></label></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση προεπιλογών</button></div>
        </div>
    </form>
</div>

<div data-panel="announce" hidden>
    <div class="grid grid-3-1">
        <form method="post" action="<?= url('/settings/notifications/announce') ?>" class="card" data-ann-form>
            <?= csrf_field() ?>
            <div class="card-header"><h3><?= icon('megaphone', 16) ?> Νέα ανακοίνωση</h3></div>
            <div class="card-body stack">
                <div class="field">
                    <label for="ann_title">Τίτλος</label>
                    <input class="input" id="ann_title" name="title" maxlength="200" required value="<?= e(old('title')) ?>" placeholder="π.χ. Νέος τιμοκατάλογος από 1/1" data-ann-title>
                </div>
                <div class="field">
                    <label for="ann_body">Κείμενο</label>
                    <textarea class="input" id="ann_body" name="body" rows="4" maxlength="600" placeholder="Λίγες γραμμές· εμφανίζεται στο κουδούνι και στη σελίδα ειδοποιήσεων." data-ann-body><?= e(old('body')) ?></textarea>
                    <div class="help"><span data-ann-count>0</span>/600</div>
                </div>
                <div class="field">
                    <label for="ann_url">Σύνδεσμος (προαιρετικά)</label>
                    <input class="input mono" id="ann_url" name="url" maxlength="300" value="<?= e(old('url')) ?>" placeholder="/crm/deals ή /files?scope=org">
                    <div class="help">Σελίδα της εφαρμογής που ανοίγει με κλικ στην ανακοίνωση.</div>
                </div>

                <fieldset class="ann-aud">
                    <legend>Παραλήπτες</legend>
                    <div class="up-mode">
                        <label class="up-mode-opt"><input type="radio" name="audience" value="all" checked data-ann-aud><span><strong>Όλα τα μέλη</strong><small><?= count($users) ?> ενεργά μέλη</small></span></label>
                        <label class="up-mode-opt"><input type="radio" name="audience" value="some" data-ann-aud><span><strong>Επιλεγμένοι</strong><small>Ρόλοι, ομάδες ή μέλη</small></span></label>
                    </div>
                    <div class="ann-pick" data-ann-pick hidden>
                        <?php foreach (['roles' => ['Ρόλοι', $roles, 'shield'], 'teams' => ['Ομάδες', $teams, 'users'], 'users' => ['Μέλη', $users, 'user']] as $key => [$lbl, $list, $ic]): ?>
                            <?php if ($list): ?>
                                <div class="ann-pick-group">
                                    <span class="ann-pick-label"><?= icon($ic, 14) ?> <?= e($lbl) ?></span>
                                    <div class="ann-chips">
                                        <?php foreach ($list as $id => $name): ?>
                                            <label class="ann-chip"><input type="checkbox" name="<?= $key ?>[]" value="<?= (int) $id ?>"><span><?= e($name) ?></span></label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <label class="setting-row" for="ann_high" style="display:flex;gap:12px;align-items:flex-start">
                    <span class="switch"><input type="checkbox" id="ann_high" name="high" value="1"><i></i></span>
                    <span><strong>Σημαντική</strong><span class="help" style="display:block">Επισημαίνεται στη λίστα και εμφανίζεται ως ειδοποίηση browser σε όσους την έχουν ενεργή.</span></span>
                </label>

                <div class="ann-preview" aria-hidden="true">
                    <span class="ann-preview-label">Προεπισκόπηση</span>
                    <div class="ntf-item unread">
                        <span class="ntf-ic ntf-c-announcements"><?= icon('megaphone', 16) ?></span>
                        <div class="ntf-main"><span class="ntf-title" data-ann-ptitle>Τίτλος ανακοίνωσης</span><p class="ntf-body" data-ann-pbody></p><small class="ntf-meta">Ανακοινώσεις · τώρα</small></div>
                    </div>
                </div>
            </div>
            <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('megaphone', 16) ?> Αποστολή ανακοίνωσης</button></div>
        </form>

        <div class="card">
            <div class="card-header"><h3><?= icon('activity', 16) ?> Πρόσφατες</h3></div>
            <div class="ann-list">
                <?php if (!$recent): ?>
                    <div class="empty small"><p>Δεν έχουν σταλεί ανακοινώσεις.</p></div>
                <?php endif; ?>
                <?php foreach ($recent as $a): $aud = json_decode((string) $a['audience'], true) ?: []; ?>
                    <div class="ann-row">
                        <div class="ann-row-main">
                            <strong><?= (int) $a['priority'] ? '<span class="ann-high" title="Σημαντική">!</span> ' : '' ?><?= e($a['title']) ?></strong>
                            <small class="muted"><?= e(date('d/m/Y H:i', strtotime($a['created_at']))) ?> · <?= e($a['author'] ?? '—') ?> · <?= e(Announcements::describe($aud, $roles, $teams, $users)) ?></small>
                            <?php $rc = (int) $a['recipients']; $read = (int) $a['read_count']; ?>
                            <span class="up-bar" title="Διαβάστηκε από <?= $read ?> από <?= $rc ?>"><i style="width:<?= $rc ? (int) round($read * 100 / $rc) : 0 ?>%"></i></span>
                            <small class="muted">Διαβάστηκε από <?= $read ?>/<?= $rc ?></small>
                        </div>
                        <form method="post" action="<?= url('/settings/notifications/announce/' . (int) $a['id'] . '/revoke') ?>" data-confirm="Να ανακληθεί η ανακοίνωση «<?= e($a['title']) ?>»; Θα αφαιρεθεί από όσους δεν την έχουν αρχειοθετήσει.">
                            <?= csrf_field() ?>
                            <button class="btn-icon" type="submit" title="Ανάκληση" aria-label="Ανάκληση ανακοίνωσης"><?= icon('trash', 16) ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

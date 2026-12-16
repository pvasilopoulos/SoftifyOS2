<?php
/** @var int $monday, array $days */
$dayNames = ['Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο', 'Κυριακή'];
$sunday = strtotime('+6 days', $monday);
$fmtTime = static fn (string $dt) => date('H:i', strtotime($dt));
?>
<div class="page-header">
    <div>
        <h1>Ημερολόγιο Outlook</h1>
        <p class="subtitle"><?= e(date('d/m', $monday)) ?> – <?= e(date('d/m/Y', $sunday)) ?> · Microsoft 365</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/m365/calendar', ['week' => date('Y-m-d', strtotime('-7 days', $monday))]) ?>" aria-label="Προηγούμενη εβδομάδα"><?= icon('back', 16) ?></a>
        <a class="btn btn-ghost" href="<?= url('/m365/calendar') ?>">Σήμερα</a>
        <a class="btn btn-ghost" href="<?= url('/m365/calendar', ['week' => date('Y-m-d', strtotime('+7 days', $monday))]) ?>" aria-label="Επόμενη εβδομάδα">→</a>
        <button class="btn btn-primary" type="button" data-ms-new-event><?= icon('plus', 16) ?> Νέα συνάντηση</button>
    </div>
</div>

<div class="ms-week">
    <?php $i = 0; foreach ($days as $date => $events): ?>
        <div class="ms-day<?= $date === date('Y-m-d') ? ' today' : '' ?>">
            <h4><?= e($dayNames[$i++]) ?> <?= e(date('d/m', strtotime($date))) ?></h4>
            <?php foreach ($events as $ev): ?>
                <a class="ms-event" href="<?= e((string) ($ev['webLink'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer"<?= !empty($ev['isCancelled']) ? ' style="opacity:.5;text-decoration:line-through"' : '' ?>>
                    <b><?= e((string) ($ev['subject'] ?: '(χωρίς τίτλο)')) ?></b>
                    <span><?= !empty($ev['isAllDay']) ? 'Όλη μέρα' : e($fmtTime((string) $ev['start']['dateTime']) . '–' . $fmtTime((string) $ev['end']['dateTime'])) ?></span>
                    <?php if (!empty($ev['location']['displayName'])): ?><span> · <?= e($ev['location']['displayName']) ?></span><?php endif; ?>
                    <?php if (!empty($ev['onlineMeeting']['joinUrl'])): ?><span> · Teams</span><?php endif; ?>
                </a>
            <?php endforeach; ?>
            <button type="button" class="btn btn-ghost btn-sm" data-ms-new-event="<?= e($date) ?>" style="width:100%;justify-content:center;opacity:.7" aria-label="Νέα συνάντηση <?= e($date) ?>"><?= icon('plus', 14) ?></button>
        </div>
    <?php endforeach; ?>
</div>

<dialog class="ms-dialog" id="ms-event-dialog">
    <form method="post" action="<?= url('/m365/calendar') ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header"><h3><?= icon('calendar', 16) ?> Νέα συνάντηση</h3></div>
        <div class="card-body stack">
            <div class="field"><label for="ev-subject">Τίτλος</label><input class="input<?= invalid('subject') ?>" id="ev-subject" name="subject" value="<?= e(old('subject')) ?>" required maxlength="255"><?= field_error('subject') ?></div>
            <div class="form-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));display:grid;gap:12px">
                <div class="field"><label for="ev-date">Ημερομηνία</label><input class="input" type="date" id="ev-date" name="date" value="<?= e(old('date', date('Y-m-d'))) ?>" required></div>
                <div class="field"><label for="ev-from">Από</label><input class="input" type="time" id="ev-from" name="from" value="<?= e(old('from', '09:00')) ?>"></div>
                <div class="field"><label for="ev-to">Έως</label><input class="input<?= invalid('to') ?>" type="time" id="ev-to" name="to" value="<?= e(old('to', '10:00')) ?>"><?= field_error('to') ?></div>
            </div>
            <label class="check"><input type="checkbox" name="all_day" value="1" <?= old('all_day') ? 'checked' : '' ?>><span>Όλη μέρα</span></label>
            <div class="field"><label for="ev-location">Τοποθεσία</label><input class="input" id="ev-location" name="location" value="<?= e(old('location')) ?>" maxlength="255"></div>
            <div class="field"><label for="ev-attendees">Συμμετέχοντες</label><input class="input<?= invalid('attendees') ?>" id="ev-attendees" name="attendees" value="<?= e(old('attendees')) ?>" placeholder="email@example.com, …"><?= field_error('attendees') ?><div class="help">Θα λάβουν πρόσκληση από τον λογαριασμό σας.</div></div>
            <label class="check"><input type="checkbox" name="teams" value="1" <?= old('teams') ? 'checked' : '' ?>><span>Σύσκεψη Microsoft Teams</span></label>
            <div class="field"><label for="ev-body">Περιγραφή</label><textarea class="input" id="ev-body" name="body" rows="3" maxlength="5000"><?= e(old('body')) ?></textarea></div>
            <div style="display:flex;gap:8px;justify-content:flex-end">
                <button class="btn btn-ghost" type="button" data-ms-close>Ακύρωση</button>
                <button class="btn btn-primary" type="submit">Δημιουργία</button>
            </div>
        </div>
    </form>
</dialog>
<script>
(function () {
    var dlg = document.getElementById('ms-event-dialog');
    if (!dlg || !dlg.showModal) return;
    document.querySelectorAll('[data-ms-new-event]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.dataset.msNewEvent) dlg.querySelector('[name=date]').value = b.dataset.msNewEvent;
            dlg.showModal();
            dlg.querySelector('[name=subject]').focus();
        });
    });
    dlg.querySelector('[data-ms-close]').addEventListener('click', function () { dlg.close(); });
    <?php if (App\Core\Session::getFlash('_errors', [])): ?>dlg.showModal();<?php endif; ?>
})();
</script>

<?php
/** @var string $view; int $date, $from, $to; array $events, $agenda */
$MON = [1 => 'Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'];
$GEN = [1 => 'Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου'];
$DAYS = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];
$m = static fn (int $t) => (int) date('n', $t);
$title = match ($view) {
    'day'   => $DAYS[(int) date('w', $date)] . ' ' . date('j', $date) . ' ' . $GEN[$m($date)] . ' ' . date('Y', $date),
    'month' => $MON[$m($date)] . ' ' . date('Y', $date),
    default => (function () use ($from, $GEN, $m) {
        $end = strtotime('+6 days', $from);
        return $m($from) === $m($end)
            ? date('j', $from) . ' – ' . date('j', $end) . ' ' . $GEN[$m($end)] . ' ' . date('Y', $end)
            : date('j', $from) . ' ' . $GEN[$m($from)] . ' – ' . date('j', $end) . ' ' . $GEN[$m($end)] . ' ' . date('Y', $end);
    })(),
};
$step = ['day' => '1 day', 'week' => '7 days', 'month' => '1 month'][$view];
$anchor = $view === 'month' ? strtotime(date('Y-m-01', $date)) : $date;
$link = static fn (array $q) => url('/m365/calendar', $q);
$prev = date('Y-m-d', strtotime('-' . $step, $anchor));
$next = date('Y-m-d', strtotime('+' . $step, $anchor));
$today = date('Y-m-d');
$canCrm = can('crm.activities.view');

// Μικρό ημερολόγιο μήνα
$mini = strtotime(date('Y-m-01', $date));
$miniStart = strtotime('monday this week', $mini);
$busy = [];
foreach ($events as $ev) {
    if (!$ev['cancelled']) {
        $busy[substr($ev['start'], 0, 10)] = true;
    }
}
$rangeEnd = strtotime('-1 day', $to);
$fmtTime = static fn (string $dt) => substr($dt, 11, 5);
?>
<div class="cx" data-cx
     data-view="<?= e($view) ?>" data-from="<?= e(date('Y-m-d', $from)) ?>" data-to="<?= e(date('Y-m-d', $to)) ?>" data-date="<?= e(date('Y-m-d', $date)) ?>"
     data-today="<?= e($today) ?>" data-feed="<?= $canCrm ? e(url('/crm/calendar/feed')) : '' ?>"
     data-action="<?= e(url('/m365/calendar/event')) ?>" data-base="<?= e(url('/m365/calendar')) ?>">
    <aside class="cx-side">
        <button type="button" class="btn btn-primary cx-new" data-cx-new><?= icon('plus', 16) ?> Νέα συνάντηση</button>

        <div class="cx-mini card" aria-label="Μήνας">
            <div class="cx-mini-head">
                <a href="<?= e($link(['view' => $view, 'date' => date('Y-m-d', strtotime('-1 month', $mini))])) ?>" class="btn btn-ghost btn-sm btn-icon-only" aria-label="Προηγούμενος μήνας">‹</a>
                <strong><?= e($MON[$m($mini)] . ' ' . date('Y', $mini)) ?></strong>
                <a href="<?= e($link(['view' => $view, 'date' => date('Y-m-d', strtotime('+1 month', $mini))])) ?>" class="btn btn-ghost btn-sm btn-icon-only" aria-label="Επόμενος μήνας">›</a>
            </div>
            <div class="cx-mini-grid">
                <?php foreach (['Δ', 'Τ', 'Τ', 'Π', 'Π', 'Σ', 'Κ'] as $d): ?><span class="cx-mini-dow"><?= $d ?></span><?php endforeach; ?>
                <?php for ($i = 0; $i < 42; $i++):
                    $t = strtotime("+{$i} days", $miniStart);
                    $k = date('Y-m-d', $t);
                    $cls = [];
                    if ($m($t) !== $m($mini)) $cls[] = 'out';
                    if ($k === $today) $cls[] = 'today';
                    if ($t >= $from && $t <= $rangeEnd && $view !== 'month') $cls[] = 'in';
                    if ($k === date('Y-m-d', $date) && $view === 'day') $cls[] = 'sel';
                    if (isset($busy[$k])) $cls[] = 'busy';
                    ?>
                    <a href="<?= e($link(['view' => $view === 'month' ? 'day' : $view, 'date' => $k])) ?>" class="<?= implode(' ', $cls) ?>" aria-label="<?= e(date('j', $t) . ' ' . $GEN[$m($t)]) ?>"><?= date('j', $t) ?></a>
                <?php endfor; ?>
            </div>
        </div>

        <div class="cx-agenda card">
            <h3>Επόμενα</h3>
            <?php if (!$agenda): ?>
                <p class="muted small">Καμία συνάντηση τις επόμενες ημέρες.</p>
            <?php endif; ?>
            <?php $lastDay = ''; foreach ($agenda as $ev):
                $d = substr($ev['start'], 0, 10);
                if ($d !== $lastDay): $lastDay = $d; ?>
                    <div class="cx-agenda-day"><?= $d === $today ? 'Σήμερα' : ($d === date('Y-m-d', strtotime('+1 day')) ? 'Αύριο' : e($DAYS[(int) date('w', strtotime($d))] . ' ' . date('j/n', strtotime($d)))) ?></div>
                <?php endif; ?>
                <button type="button" class="cx-agenda-item" data-cx-open="<?= e($ev['id']) ?>">
                    <span class="cx-agenda-time"><?= $ev['allDay'] ? 'Όλη μέρα' : e($fmtTime($ev['start'])) ?></span>
                    <span class="cx-agenda-title"><?= e($ev['subject']) ?><?php if ($ev['location'] !== '' || $ev['join'] !== ''): ?><small><?= $ev['join'] !== '' ? icon('video', 11) . ' Teams' : icon('map-pin', 11) . ' ' . e($ev['location']) ?></small><?php endif; ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="cx-layers card">
            <h3>Ημερολόγια</h3>
            <label class="check"><input type="checkbox" checked disabled><span><i class="cx-sw" style="--c:var(--primary)"></i> Outlook</span></label>
            <?php if ($canCrm): ?>
                <label class="check"><input type="checkbox" data-cx-layer="crm"><span><i class="cx-sw" style="--c:#10b981"></i> Δραστηριότητές μου (CRM)</span></label>
            <?php endif; ?>
        </div>
    </aside>

    <section class="cx-main card">
        <header class="cx-bar">
            <div class="cx-nav">
                <a class="btn btn-ghost btn-sm" href="<?= e($link(['view' => $view, 'date' => $today])) ?>">Σήμερα</a>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($link(['view' => $view, 'date' => $prev])) ?>" aria-label="Προηγούμενο" data-cx-prev>‹</a>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($link(['view' => $view, 'date' => $next])) ?>" aria-label="Επόμενο" data-cx-next>›</a>
                <h1 class="cx-title"><span class="cx-t-long"><?= e($title) ?></span><span class="cx-t-short"><?= e($MON[$m($date)] . " " . date("Y", $date)) ?></span></h1>
            </div>
            <div class="seg-btns cx-views" role="group" aria-label="Προβολή">
                <?php foreach (['day' => 'Ημέρα', 'week' => 'Εβδομάδα', 'month' => 'Μήνας'] as $k => $l): ?>
                    <a href="<?= e($link(['view' => $k, 'date' => date('Y-m-d', $date)])) ?>" class="<?= $view === $k ? 'active' : '' ?>" <?= $view === $k ? 'aria-current="page"' : '' ?>><?= $l ?></a>
                <?php endforeach; ?>
            </div>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="https://outlook.office.com/calendar/" target="_blank" rel="noopener noreferrer" title="Άνοιγμα στο Outlook" aria-label="Άνοιγμα στο Outlook"><?= icon('external', 15) ?></a>
        </header>
        <?php if ($view === 'day'):
            $wk = strtotime('monday this week', $date); ?>
            <nav class="cx-strip" aria-label="Ημέρες εβδομάδας">
                <a class="cx-strip-nav" href="<?= e($link(['view' => 'day', 'date' => date('Y-m-d', strtotime('-7 days', $date))])) ?>" aria-label="Προηγούμενη εβδομάδα">‹</a>
                <?php for ($i = 0; $i < 7; $i++):
                    $t = strtotime("+{$i} days", $wk);
                    $k = date('Y-m-d', $t); ?>
                    <a href="<?= e($link(['view' => 'day', 'date' => $k])) ?>" class="<?= $k === date('Y-m-d', $date) ? 'sel' : '' ?><?= $k === $today ? ' today' : '' ?>"<?= $k === date('Y-m-d', $date) ? ' aria-current="date"' : '' ?>>
                        <span><?= ['Κ', 'Δ', 'Τ', 'Τ', 'Π', 'Π', 'Σ'][(int) date('w', $t)] ?></span><b><?= date('j', $t) ?></b><i<?= isset($busy[$k]) ? ' class="on"' : '' ?>></i>
                    </a>
                <?php endfor; ?>
                <a class="cx-strip-nav" href="<?= e($link(['view' => 'day', 'date' => date('Y-m-d', strtotime('+7 days', $date))])) ?>" aria-label="Επόμενη εβδομάδα">›</a>
            </nav>
        <?php endif; ?>
        <div class="cx-body" data-cx-body>
            <noscript><p class="muted" style="padding:20px">Το ημερολόγιο χρειάζεται JavaScript.</p></noscript>
        </div>
    </section>
</div>

<script type="application/json" id="cx-events"><?= json_encode(['events' => $events, 'agenda' => $agenda], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

<button type="button" class="cx-fab" data-cx-new aria-label="Νέα συνάντηση"><?= icon('plus', 22) ?></button>

<div class="cx-pop card" data-cx-pop hidden role="dialog" aria-modal="false" aria-label="Λεπτομέρειες συνάντησης"></div>

<dialog class="ms-dialog cx-dialog" id="ms-event-dialog">
    <form method="post" action="<?= url('/m365/calendar') ?>" class="card" data-cx-form>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= e(old('id')) ?>">
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <div class="cx-dialog-head">
            <input class="cx-subject<?= invalid('subject') ?>" id="ev-subject" name="subject" value="<?= e(old('subject')) ?>" required maxlength="255" placeholder="Προσθέστε τίτλο" aria-label="Τίτλος">
            <button class="btn btn-ghost btn-sm btn-icon-only" type="button" data-ms-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
        </div>
        <?= field_error('subject') ?>
        <div class="card-body cx-form">
            <div class="cx-row">
                <?= icon('clock', 16) ?>
                <div class="cx-when">
                    <input class="input input-sm" type="date" id="ev-date" name="date" value="<?= e(old('date', date('Y-m-d', $date))) ?>" required aria-label="Ημερομηνία">
                    <span class="cx-times" data-cx-times>
                        <input class="input input-sm" type="time" id="ev-from" name="from" value="<?= e(old('from', '09:00')) ?>" step="900" aria-label="Από">
                        <span class="muted">–</span>
                        <input class="input input-sm<?= invalid('to') ?>" type="time" id="ev-to" name="to" value="<?= e(old('to', '10:00')) ?>" step="900" aria-label="Έως">
                    </span>
                    <span class="cx-enddate" data-cx-enddate hidden><span class="muted">έως</span> <input class="input input-sm" type="date" name="end_date" value="<?= e(old('end_date')) ?>" aria-label="Λήξη"></span>
                    <label class="check cx-allday"><input type="checkbox" name="all_day" value="1" <?= old('all_day') ? 'checked' : '' ?> data-cx-allday><span>Όλη μέρα</span></label>
                </div>
            </div>
            <?= field_error('to') ?>
            <div class="cx-quick-dur" data-cx-dur>
                <?php foreach ([15 => '15′', 30 => '30′', 60 => '1 ώρα', 90 => '1½ ώρα', 120 => '2 ώρες'] as $min => $l): ?>
                    <button type="button" class="chip" data-min="<?= $min ?>"><?= $l ?></button>
                <?php endforeach; ?>
            </div>
            <div class="cx-row"><?= icon('users', 16) ?><input class="input<?= invalid('attendees') ?>" id="ev-attendees" name="attendees" value="<?= e(old('attendees')) ?>" placeholder="Προσκεκλημένοι: email, χωρισμένα με κόμμα" aria-label="Συμμετέχοντες"></div>
            <?= field_error('attendees') ?>
            <label class="cx-row cx-teams"><?= icon('video', 16) ?><span class="check"><input type="checkbox" name="teams" value="1" <?= old('teams') ? 'checked' : '' ?>><span>Σύσκεψη Microsoft Teams</span></span></label>
            <div class="cx-row"><?= icon('map-pin', 16) ?><input class="input" id="ev-location" name="location" value="<?= e(old('location')) ?>" maxlength="255" placeholder="Τοποθεσία" aria-label="Τοποθεσία"></div>
            <div class="cx-row cx-row-top"><?= icon('note', 16) ?><textarea class="input" id="ev-body" name="body" rows="3" maxlength="5000" placeholder="Περιγραφή" aria-label="Περιγραφή"><?= e(old('body')) ?></textarea></div>
            <p class="help" data-cx-edit-note hidden>Αφήστε την περιγραφή κενή για να μείνει όπως είναι στο Outlook.</p>
        </div>
        <div class="cx-dialog-foot">
            <span class="muted small"><?= icon('info', 13) ?> Οι προσκεκλημένοι λαμβάνουν πρόσκληση από τον λογαριασμό σας.</span>
            <button class="btn btn-ghost" type="button" data-ms-close>Ακύρωση</button>
            <button class="btn btn-primary" type="submit" data-cx-submit>Αποθήκευση</button>
        </div>
    </form>
</dialog>
<?php if (App\Core\Session::getFlash('_errors', [])): ?><span data-cx-reopen hidden></span><?php endif; ?>

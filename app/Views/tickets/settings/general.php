<?php
/** @var array $values  @var string $section */
use App\Tickets\Lists;
use App\Tickets\Setup;
use App\Tickets\Tickets;

$v = static fn (string $k) => (string) old($k, $values[$k] ?? '');
$sw = static fn (string $k, string $label, string $help = '') => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b>' . ($help ? '<small>' . e($help) . '</small>' : '') . '</span>'
    . '<span class="switch"><input type="checkbox" name="' . e($k) . '" value="1" ' . ($v($k) === '1' ? 'checked' : '') . '><i></i></span></label>';
$num = static fn (string $k, string $label, string $help, string $unit, int $max) => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b><small>' . e($help) . '</small></span>'
    . '<span class="st-num"><input class="input' . invalid($k) . '" type="number" name="' . e($k) . '" value="' . e($v($k)) . '" min="0" max="' . $max . '"><span class="st-unit">' . e($unit) . '</span></span></label>' . field_error($k);
$sel = static function (string $k, string $label, string $help, array $opts) use ($v): string {
    $o = '';
    foreach ($opts as $val => $l) {
        $o .= '<option value="' . e((string) $val) . '"' . ($v($k) === (string) $val ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b><small>' . e($help) . '</small></span><select class="input" name="' . e($k) . '">' . $o . '</select></label>';
};
$sample = Tickets::formatNumber($v('number_format') ?: 'T-{0000}', 42);
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <form method="post" action="<?= url('/settings/tickets') ?>" class="tks-main stack">
        <?= csrf_field() ?>
        <section class="card">
            <div class="card-header"><h3>Αρίθμηση</h3></div>
            <div class="card-body tks-rows">
                <label class="tks-row">
                    <span class="tks-row-text"><b>Μορφή αριθμού</b><small>{0000} αύξων αριθμός με μηδενικά, {Y} έτος, {y} έτος 2 ψηφίων, {M} μήνας. Παράδειγμα: <code data-tk-num-sample><?= e($sample) ?></code></small></span>
                    <input class="input<?= invalid('number_format') ?>" name="number_format" value="<?= e($v('number_format')) ?>" maxlength="40" required>
                </label>
                <?= field_error('number_format') ?>
                <?= $sel('number_reset', 'Μηδενισμός αρίθμησης', 'Ξεκινά από 1 κάθε χρόνο (χρησιμοποιήστε και {Y} στη μορφή).', ['never' => 'Ποτέ', 'yearly' => 'Κάθε έτος']) ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Νέα tickets</h3></div>
            <div class="card-body tks-rows">
                <label class="tks-row">
                    <span class="tks-row-text"><b>Προεπιλεγμένο τμήμα</b><small>Για tickets χωρίς τμήμα (π.χ. από τη γενική διεύθυνση email).</small></span>
                    <select class="input" name="default_department"><?= Lists::options('departments', $v('default_department'), true, '— Το πρώτο ενεργό —') ?></select>
                </label>
                <?= $sw('require_customer', 'Υποχρεωτικός πελάτης', 'Κάθε ticket πρέπει να έχει πελάτη, επαφή ή email.') ?>
                <?= $sw('require_category', 'Υποχρεωτική κατηγορία', 'Ζητείται κατηγορία κατά τη δημιουργία από την ομάδα.') ?>
                <?= $sw('assign_on_reply', 'Ανάθεση σε όποιον απαντά πρώτος', 'Ticket χωρίς υπεύθυνο ανατίθεται στον πρώτο που απαντά στον πελάτη.') ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Ροή καταστάσεων</h3></div>
            <div class="card-body tks-rows">
                <?= $sel('status_after_reply', 'Μετά από απάντηση στον πελάτη', 'Η κατάσταση που παίρνει το ticket όταν απαντά η ομάδα.', ['pending' => 'Σε αναμονή πελάτη', 'open' => 'Ανοιχτό', 'keep' => 'Χωρίς αλλαγή']) ?>
                <?= $sel('status_after_customer', 'Μετά από απάντηση του πελάτη', 'Ένα ticket σε αναμονή ή επιλυμένο ανοίγει ξανά όταν απαντά ο πελάτης.', ['open' => 'Ανοιχτό', 'keep' => 'Χωρίς αλλαγή']) ?>
                <?= $num('pending_autoclose_days', 'Επίλυση αν ο πελάτης δεν απαντά', 'Ticket σε αναμονή πελάτη επιλύεται αυτόματα μετά από τόσες ημέρες (0 = ποτέ).', 'ημέρες', 365) ?>
                <?= $num('autoclose_days', 'Κλείσιμο επιλυμένων', 'Επιλυμένο ticket κλείνει οριστικά μετά από τόσες ημέρες (0 = ποτέ).', 'ημέρες', 365) ?>
                <?= $num('reopen_days', 'Απάντηση σε κλειστό ticket', 'Μετά από τόσες ημέρες από το κλείσιμο, μια απάντηση ανοίγει νέο, σχετικό ticket (0 = ανοίγει πάντα το ίδιο).', 'ημέρες', 3650) ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Επίλυση & κλείσιμο</h3></div>
            <div class="card-body tks-rows">
                <?= $sw('require_resolution', 'Υποχρεωτική αιτία επίλυσης', 'Δεν επιλύεται χωρίς αιτία (π.χ. «Λύθηκε από υποστήριξη»).') ?>
                <?= $sw('require_time_on_close', 'Υποχρεωτικός χρόνος εργασίας', 'Δεν επιλύεται αν δεν έχει καταγραφεί χρόνος.') ?>
                <?= $sw('block_close_children', 'Όχι κλείσιμο με ανοιχτά θυγατρικά', 'Το γονικό ticket ή το πρόβλημα κλείνει μόνο όταν κλείσουν όλα τα θυγατρικά / οι βλάβες.') ?>
                <?= $sw('block_close_checklist', 'Όχι κλείσιμο με ανοιχτό checklist', 'Όλα τα βήματα του checklist πρέπει να έχουν ολοκληρωθεί.') ?>
                <?= $sw('block_close_blocked', 'Όχι κλείσιμο όταν μπλοκάρεται', 'Ένα ticket που «μπλοκάρεται από» άλλο ανοιχτό ticket δεν επιλύεται πριν κλείσει εκείνο.') ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Χρόνος εργασίας</h3></div>
            <div class="card-body tks-rows">
                <?= $sel('time_tracking', 'Καταγραφή χρόνου στις απαντήσεις', 'Πεδίο λεπτών δίπλα στο κουμπί αποστολής.', ['optional' => 'Προαιρετική', 'required' => 'Υποχρεωτική στις απαντήσεις', 'off' => 'Απενεργοποιημένη']) ?>
                <?= $num('time_unit', 'Ελάχιστη μονάδα', 'Βήμα του πεδίου λεπτών (π.χ. 15 για τέταρτα).', 'λεπτά', 60) ?>
                <?= $sw('billable_default', 'Χρεώσιμος χρόνος από προεπιλογή', 'Ο χρόνος σημειώνεται ως χρεώσιμος, εκτός αν αλλάξει.') ?>
                <label class="tks-row">
                    <span class="tks-row-text"><b>Τιμή ώρας</b><small>Προεπιλογή για χρεώσεις χωρίς συμβόλαιο.</small></span>
                    <span class="st-num"><input class="input<?= invalid('hourly_rate') ?>" name="hourly_rate" value="<?= e($v('hourly_rate')) ?>" inputmode="decimal"><span class="st-unit">€</span></span>
                </label>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Διατήρηση δεδομένων</h3></div>
            <div class="card-body tks-rows">
                <?= $num('retention_months', 'Διαγραφή κλειστών tickets', 'Κλειστά tickets (με μηνύματα και συνημμένα) διαγράφονται μετά από τόσους μήνες (0 = ποτέ).', 'μήνες', 600) ?>
            </div>
        </section>

        <div class="tks-savebar">
            <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
            <a class="btn btn-ghost" href="<?= url('/settings/history?scope=org') ?>"><?= icon('clock', 15) ?> Ιστορικό αλλαγών</a>
        </div>
    </form>
</div>

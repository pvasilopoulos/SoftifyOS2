<?php
/**
 * SoftiAI στα tickets: ταξινόμηση, διάθεση, προτεινόμενες απαντήσεις, γνώση.
 * @var array $values  @var array $usage  @var bool $global  @var bool $fake  @var string $section
 */
use App\Tickets\Ai;

$v = static fn (string $k) => (string) old($k, $values[$k] ?? '');
$sw = static fn (string $k, string $label, string $help = '') => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b>' . ($help ? '<small>' . e($help) . '</small>' : '') . '</span>'
    . '<span class="switch"><input type="checkbox" name="' . e($k) . '" value="1" ' . ($v($k) === '1' ? 'checked' : '') . '><i></i></span></label>';
$sel = static function (string $k, string $label, string $help, array $opts) use ($v): string {
    $o = '';
    foreach ($opts as $val => $l) {
        $o .= '<option value="' . e((string) $val) . '"' . ($v($k) === (string) $val ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b><small>' . e($help) . '</small></span><select class="input" name="' . e($k) . '">' . $o . '</select></label>';
};
$features = ['ticket_summary' => 'Σύνοψη', 'ticket_reply' => 'Πρόταση απάντησης', 'ticket_classify' => 'Ταξινόμηση', 'ticket_ask' => 'Ερωτήσεις στη γνώση', 'ticket_sentiment' => 'Διάθεση μηνυμάτων'];
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <form method="post" action="<?= url('/settings/tickets/ai') ?>" class="tks-main stack">
        <?= csrf_field() ?>
        <?php if (!$global): ?>
            <div class="alert alert-warning"><?= icon('alert', 16) ?> Το SoftiAI δεν είναι ενεργό για τον οργανισμό. Ενεργοποιήστε το και ορίστε κλειδί στο <a href="<?= url('/settings/ai') ?>">Ρυθμίσεις → SoftiAI</a>· οι παρακάτω ρυθμίσεις ισχύουν μετά.</div>
        <?php elseif ($fake): ?>
            <div class="alert alert-info"><?= icon('info', 16) ?> Τοπική δοκιμαστική λειτουργία: το SoftiAI δίνει ψεύτικες απαντήσεις χωρίς σύνδεση.</div>
        <?php endif; ?>

        <section class="card">
            <div class="card-header"><h3>Γενικά</h3></div>
            <div class="card-body tks-rows">
                <?= $sw('ai_enabled', 'SoftiAI στα tickets', 'Κάρτα SoftiAI (σύνοψη, ταξινόμηση, ερωτήσεις) και πρόταση απάντησης στη σελίδα του ticket, για όσους έχουν το δικαίωμα SoftiAI.') ?>
                <?= $sw('ai_notes', 'Εσωτερικές σημειώσεις στο πλαίσιο', 'Το AI διαβάζει και τις σημειώσεις για σύνοψη / απαντήσεις (δεν τις αναφέρει ποτέ στον πελάτη).') ?>
                <?= $sw('ai_kb', 'Γνώση από λυμένα tickets και macros', 'Οι προτάσεις απάντησης αξιοποιούν παρόμοια λυμένα tickets και macros (μόνο όσα βλέπει ο χρήστης, όχι εμπιστευτικά).') ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Ταξινόμηση & διάθεση</h3></div>
            <div class="card-body tks-rows">
                <?= $sel('ai_classify', 'Ταξινόμηση νέων tickets', 'Τμήμα, τύπος, κατηγορία, προτεραιότητα, διάθεση και γλώσσα από το πρώτο μήνυμα. Η αυτόματη εφαρμογή συμπληρώνει μόνο κενά πεδία και μόνο ανεβάζει την προτεραιότητα· οι κανόνες δρομολόγησης έχουν προτεραιότητα.', Ai::CLASSIFY) ?>
                <?= $sw('ai_sentiment', 'Διάθεση σε κάθε νέο μήνυμα πελάτη', 'Ενημερώνει την ένδειξη διάθεσης (θετική / ουδέτερη / αρνητική / θυμωμένος) με κάθε απάντηση του πελάτη. Μία μικρή κλήση AI ανά μήνυμα.') ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Προτεινόμενες απαντήσεις</h3></div>
            <div class="card-body tks-rows">
                <?= $sel('ai_reply_tone', 'Προεπιλεγμένο ύφος', 'Μπορεί να αλλάξει σε κάθε πρόταση.', Ai::TONES) ?>
                <label class="tks-row tks-row-top">
                    <span class="tks-row-text"><b>Οδηγίες του οργανισμού</b><small>Πολιτικές που ακολουθεί κάθε πρόταση: π.χ. χρόνοι απόκρισης, τι δεν υποσχόμαστε, πώς αναφέρουμε χρεώσεις.</small></span>
                    <textarea class="input<?= invalid('ai_instructions') ?>" name="ai_instructions" rows="5" maxlength="3000" placeholder="π.χ. Μην υπόσχεσαι επίσκεψη την ίδια ημέρα. Για εργασίες εκτός συμβολαίου ανέφερε ότι χρεώνονται με την ώρα."><?= e($v('ai_instructions')) ?></textarea>
                </label>
                <?= field_error('ai_instructions') ?>
                <p class="muted small">Οι προτάσεις μπαίνουν μόνο ως πρόχειρο στον συνθέτη· δεν στέλνεται τίποτα χωρίς έλεγχο.</p>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Χρήση τελευταίων 30 ημερών</h3></div>
            <div class="card-body">
                <?php if ($usage): ?>
                    <table class="table table-compact">
                        <thead><tr><th>Λειτουργία</th><th class="num">Κλήσεις</th><th class="num">Σφάλματα</th><th class="num">Tokens (είσοδος / έξοδος)</th></tr></thead>
                        <tbody>
                            <?php foreach ($usage as $u): ?>
                                <tr><td><?= e($features[$u['feature']] ?? $u['feature']) ?></td><td class="num tabular"><?= (int) $u['n'] ?></td><td class="num tabular"><?= (int) $u['errors'] ?></td>
                                    <td class="num tabular"><?= number_format((int) $u['tin'], 0, ',', '.') ?> / <?= number_format((int) $u['tout'], 0, ',', '.') ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="muted small">Δεν έχει χρησιμοποιηθεί ακόμη το SoftiAI στα tickets.</p>
                <?php endif; ?>
            </div>
        </section>

        <div class="tks-savebar">
            <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
        </div>
    </form>
</div>

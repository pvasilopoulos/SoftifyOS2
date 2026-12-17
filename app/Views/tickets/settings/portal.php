<?php
/**
 * Πύλη πελατών, γνωσιακή βάση, φόρμες ιστοσελίδας και αξιολογήσεις (CSAT).
 * @var array $values  @var array $forms  @var string $helpPath  @var ?string $helpAbs  @var string $appUrl  @var int $edit  @var array $stats  @var array $recent
 * @var int $portalCats  @var int $portalFields  @var int $kbCount  @var string $section
 */
use App\Tickets\Csat;
use App\Tickets\Lists;
use App\Tickets\Portal;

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
$num = static fn (string $k, string $label, string $help, int $min, int $max) => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b><small>' . e($help) . '</small></span>'
    . '<input class="input tks-num' . invalid($k) . '" type="number" name="' . e($k) . '" value="' . e($v($k)) . '" min="' . $min . '" max="' . $max . '"></label>';
$base = $helpAbs ?? url($helpPath);
$editing = null;
if ($edit > 0) {
    foreach ($forms as $f) {
        if ((int) $f['id'] === $edit) {
            $editing = $f;
        }
    }
}
$showForm = $edit === -1 || $editing;
$fv = static fn (string $k, mixed $def = '') => $editing[$k] ?? $def;
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<a class="btn btn-ghost" href="' . url($helpPath) . '" target="_blank" rel="noopener">' . icon('external', 15) . ' Κέντρο υποστήριξης</a>']) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <form method="post" action="<?= url('/settings/tickets/portal') ?>" class="stack">
            <?= csrf_field() ?>
            <section class="card">
                <div class="card-header"><h3>Κέντρο υποστήριξης</h3></div>
                <div class="card-body tks-rows">
                    <div class="tks-row"><span class="tks-row-text"><b>Διεύθυνση</b><small>Μοιραστείτε τη με τους πελάτες ή βάλτε τη στην ιστοσελίδα σας.</small></span>
                        <span class="tk-copy"><code><?= e($base) ?></code></span></div>
                    <?php if ($appUrl === ''): ?>
                        <div class="alert alert-warning small"><?= icon('alert', 15) ?> Δεν έχει οριστεί η διεύθυνση της εφαρμογής (Ρυθμίσεις → Γενικά → URL εφαρμογής). Χωρίς αυτή, οι σύνδεσμοι σύνδεσης και αξιολόγησης στα email στέλνονται μόνο όταν το αίτημα έρχεται στη διεύθυνση του server και όχι από τις προγραμματισμένες εργασίες (cron).</div>
                    <?php endif; ?>
                    <label class="tks-row"><span class="tks-row-text"><b>Τίτλος</b><small>Εμφανίζεται στην κορυφή του κέντρου υποστήριξης.</small></span>
                        <input class="input<?= invalid('portal_title') ?>" name="portal_title" value="<?= e($v('portal_title')) ?>" maxlength="120" required></label>
                    <label class="tks-row tks-row-top"><span class="tks-row-text"><b>Κείμενο καλωσορίσματος</b><small>Προαιρετικό· π.χ. ωράριο, τηλέφωνο έκτακτης ανάγκης.</small></span>
                        <textarea class="input<?= invalid('portal_intro') ?>" name="portal_intro" rows="3" maxlength="1000"><?= e($v('portal_intro')) ?></textarea></label>
                    <?= $sw('kb_public', 'Δημόσια γνωσιακή βάση', 'Τα δημόσια άρθρα φαίνονται χωρίς σύνδεση. Αλλιώς μόνο οι συνδεδεμένοι πελάτες βλέπουν άρθρα. Δημοσιευμένα άρθρα: ' . $kbCount . '.') ?>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h3>Πύλη πελατών</h3></div>
                <div class="card-body tks-rows">
                    <?= $sw('portal_enabled', 'Πύλη πελατών', 'Οι πελάτες συνδέονται με σύνδεσμο μιας χρήσης στο email τους (χωρίς κωδικό), βλέπουν τα αιτήματά τους, απαντούν και ανοίγουν νέα.') ?>
                    <?= $sel('portal_access', 'Ποιοι συνδέονται', 'Επαφές του CRM με αυτό το email, ή και όποιος έχει στείλει αίτημα στο παρελθόν.', ['contacts' => 'Μόνο επαφές του CRM', 'requesters' => 'Επαφές και αιτούντες προηγούμενων αιτημάτων']) ?>
                    <?= $sw('portal_new_tickets', 'Νέα αιτήματα από την πύλη', 'Κατηγορίες στην πύλη: ' . $portalCats . ' · πρόσθετα πεδία στην πύλη: ' . $portalFields . ' (σημαία «Στην πύλη» στις λίστες και στα πεδία).') ?>
                    <?= $sw('portal_company', 'Αιτήματα όλης της εταιρείας', 'Κάθε επαφή βλέπει και τα αιτήματα των συναδέλφων της στην ίδια εταιρεία πελάτη.') ?>
                    <?= $sw('portal_attachments', 'Συνημμένα από πελάτες', 'Έως 5 αρχεία ανά μήνυμα, με τα όρια μεγέθους και τύπων των αρχείων της εφαρμογής.') ?>
                    <?= $sw('portal_close', 'Κλείσιμο από τον πελάτη', 'Κουμπί «Το θέμα λύθηκε» που επιλύει το αίτημα.') ?>
                    <?= $sel('portal_assignees', 'Υπεύθυνοι στο αίτημα', 'Τι βλέπει ο πελάτης για το ποιος χειρίζεται το αίτημά του (μόνο το όνομα).', ['none' => 'Τίποτα', 'primary' => 'Τον κύριο υπεύθυνο', 'all' => 'Όλους τους υπευθύνους']) ?>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h3>Αξιολόγηση εξυπηρέτησης (CSAT)</h3></div>
                <div class="card-body tks-rows">
                    <?= $sw('csat_enabled', 'Αξιολόγηση μετά την επίλυση', 'Στέλνει το πρότυπο «Ερωτηματολόγιο ικανοποίησης» (Πρότυπα email) με σύνδεσμο αξιολόγησης, μία φορά ανά ticket.') ?>
                    <?= $num('csat_delay_hours', 'Αποστολή μετά από (ώρες)', '0 = αμέσως με την επίλυση· αλλιώς από τις προγραμματισμένες εργασίες, αν το ticket δεν έχει ανοίξει ξανά.', 0, 168) ?>
                    <?= $sel('csat_scale', 'Κλίμακα', 'Πέντε βαθμίδες ή απλά «ικανοποιημένος / όχι».', ['5' => '1 έως 5', '2' => 'Ναι / Όχι']) ?>
                    <?= $sw('csat_comment', 'Σχόλιο με την αξιολόγηση', 'Προαιρετικό πεδίο κειμένου για τον πελάτη.') ?>
                    <?= $num('csat_expire_days', 'Ισχύς συνδέσμου (ημέρες)', 'Μέχρι τότε ο πελάτης μπορεί και να αλλάξει την αξιολόγησή του.', 1, 365) ?>
                </div>
            </section>
            <div class="tks-savebar"><button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button></div>
        </form>

        <section class="card">
            <div class="card-header"><h3>Αξιολογήσεις τελευταίων 30 ημερών</h3></div>
            <div class="card-body">
                <div class="tk-csat-stats">
                    <div><b><?= $stats['csat'] !== null ? $stats['csat'] . '%' : '—' ?></b><span>Ικανοποιημένοι (4–5)</span></div>
                    <div><b><?= $stats['avg'] !== null ? number_format((float) $stats['avg'], 1, ',', '') : '—' ?></b><span>Μέσος όρος</span></div>
                    <div><b><?= (int) $stats['answered'] ?> / <?= (int) $stats['sent'] ?></b><span>Απαντήσεις / αποστολές</span></div>
                    <div><b><?= $stats['rate'] !== null ? $stats['rate'] . '%' : '—' ?></b><span>Ποσοστό απάντησης</span></div>
                </div>
                <?php if ($recent): ?>
                    <table class="table table-compact">
                        <thead><tr><th>Ticket</th><th>Βαθμός</th><th>Σχόλιο</th><th>Υπεύθυνος</th><th>Πότε</th></tr></thead>
                        <tbody>
                            <?php foreach ($recent as $r): ?>
                                <tr>
                                    <td><a href="<?= url('/tickets/' . (int) $r['ticket_id']) ?>"><?= e($r['number']) ?></a> <span class="muted small"><?= e(mb_strimwidth((string) $r['subject'], 0, 40, '…')) ?></span></td>
                                    <td><span class="tk-csat is-<?= (int) $r['score'] >= 4 ? 'good' : ((int) $r['score'] === 3 ? 'mid' : 'bad') ?>"><?= (int) $r['score'] ?>/5</span></td>
                                    <td class="small"><?= e(mb_strimwidth((string) $r['comment'], 0, 90, '…')) ?: '<span class="muted">—</span>' ?></td>
                                    <td class="small"><?= e($r['agent_name'] ?: '—') ?></td>
                                    <td class="small"><?= e(time_ago((string) $r['answered_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="muted small">Δεν υπάρχουν ακόμη αξιολογήσεις.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="card" id="forms">
            <div class="card-header">
                <h3>Φόρμες ιστοσελίδας</h3>
                <?php if (!$showForm): ?><a class="btn btn-ghost btn-sm" href="<?= url('/settings/tickets/portal?form=-1#forms') ?>"><?= icon('plus', 14) ?> Νέα φόρμα</a><?php endif; ?>
            </div>
            <div class="card-body stack">
                <p class="muted small">Φόρμα επικοινωνίας που ανοίγει ticket. Μπαίνει στην ιστοσελίδα σας με σύνδεσμο ή μέσα σε iframe (μόνο στους ιστότοπους που ορίζετε). Προστασία από spam: κρυφό πεδίο, ελάχιστος χρόνος συμπλήρωσης, όριο υποβολών ανά IP.</p>
                <?php if ($forms): ?>
                    <table class="table table-compact">
                        <thead><tr><th>Φόρμα</th><th>Τμήμα</th><th class="num">Υποβολές</th><th>Κατάσταση</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($forms as $f): $link = $base . '/form/' . $f['public_key']; ?>
                                <tr>
                                    <td><b><?= e($f['name']) ?></b><div class="muted small"><a href="<?= e($link) ?>" target="_blank" rel="noopener"><?= e($link) ?></a></div></td>
                                    <td class="small"><?= e($f['department_id'] ? Lists::name('departments', $f['department_id']) : 'Προεπιλογή') ?></td>
                                    <td class="num tabular"><?= (int) $f['submissions'] ?></td>
                                    <td class="small"><?= (int) $f['active'] ? 'Ενεργή' : '<span class="muted">Ανενεργή</span>' ?></td>
                                    <td class="text-right"><a class="btn btn-ghost btn-sm" href="<?= url('/settings/tickets/portal?form=' . (int) $f['id'] . '#forms') ?>"><?= icon('edit', 13) ?> Επεξεργασία</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php elseif (!$showForm): ?>
                    <p class="muted small">Δεν υπάρχουν φόρμες.</p>
                <?php endif; ?>

                <?php if ($showForm): ?>
                    <form method="post" action="<?= url('/settings/tickets/forms') ?>" class="tk-form-edit stack">
                        <?= csrf_field() ?>
                        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                        <h4><?= $editing ? 'Φόρμα «' . e($editing['name']) . '»' : 'Νέα φόρμα' ?></h4>
                        <div class="form-grid">
                            <div class="field"><label for="tf-name">Όνομα (εσωτερικό) <span class="req">*</span></label><input class="input<?= invalid('form_name') ?>" id="tf-name" name="name" value="<?= e((string) $fv('name')) ?>" maxlength="120" required><?= field_error('form_name') ?></div>
                            <div class="field"><label for="tf-title">Τίτλος φόρμας</label><input class="input" id="tf-title" name="title" value="<?= e((string) $fv('title')) ?>" maxlength="160" placeholder="π.χ. Επικοινωνήστε μαζί μας"></div>
                            <div class="field span-2"><label for="tf-intro">Εισαγωγικό κείμενο</label><textarea class="input" id="tf-intro" name="intro" rows="2" maxlength="1000"><?= e((string) $fv('intro')) ?></textarea></div>
                            <div class="field"><label for="tf-dept">Τμήμα</label><select class="input" id="tf-dept" name="department_id"><?= Lists::options('departments', $fv('department_id'), true, 'Προεπιλεγμένο τμήμα') ?></select></div>
                            <div class="field"><label for="tf-type">Τύπος</label><select class="input" id="tf-type" name="type_id"><?= Lists::options('types', $fv('type_id'), true, 'Προεπιλογή') ?></select></div>
                            <div class="field"><label for="tf-prio">Προτεραιότητα</label><select class="input" id="tf-prio" name="priority_id"><?= Lists::options('priorities', $fv('priority_id'), true, 'Προεπιλογή') ?></select></div>
                            <div class="field"><label>Πεδία</label>
                                <div class="tk-checks">
                                    <?php foreach (['ask_phone' => 'Τηλέφωνο', 'ask_company' => 'Εταιρεία', 'ask_category' => 'Κατηγορία (όσες είναι «Στην πύλη»)', 'custom_fields' => 'Πρόσθετα πεδία «Στην πύλη»'] as $k => $l): ?>
                                        <label class="check"><input type="checkbox" name="<?= $k ?>" value="1" <?= (int) $fv($k, $k === 'ask_category' || $k === 'custom_fields' ? 1 : 0) ? 'checked' : '' ?>> <?= e($l) ?></label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="field span-2"><label for="tf-ok">Μήνυμα επιτυχίας</label><textarea class="input" id="tf-ok" name="success_message" rows="2" maxlength="1000" placeholder="Λάβαμε το μήνυμά σας και θα επικοινωνήσουμε μαζί σας σύντομα."><?= e((string) $fv('success_message')) ?></textarea></div>
                            <div class="field span-2"><label for="tf-dom">Ιστότοποι για ενσωμάτωση (iframe)</label><textarea class="input" id="tf-dom" name="allowed_domains" rows="2" maxlength="1000" placeholder="https://www.example.gr"><?= e((string) $fv('allowed_domains')) ?></textarea>
                                <small class="muted">Ένας ανά γραμμή. Κενό: η φόρμα ανοίγει μόνο ως σύνδεσμος (δεν μπαίνει σε iframe άλλου ιστότοπου).</small></div>
                        </div>
                        <label class="check"><input type="checkbox" name="active" value="1" <?= (int) $fv('active', 1) ? 'checked' : '' ?>> Ενεργή</label>
                        <?php if ($editing): $src = $base . '/form/' . $editing['public_key'] . '?embed=1'; ?>
                            <div class="field"><label>Κώδικας ενσωμάτωσης</label>
                                <textarea class="input tk-code" rows="2" readonly><?= e('<iframe src="' . $src . '" title="' . ($editing['title'] ?: $editing['name']) . '" style="width:100%;min-height:680px;border:0" loading="lazy"></iframe>') ?></textarea>
                                <?php if (!Portal::frameOrigins($editing)): ?><small class="muted">Προσθέστε τον ιστότοπό σας παραπάνω για να λειτουργεί η ενσωμάτωση.</small><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="hc-row-actions">
                            <button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση φόρμας</button>
                            <a class="btn btn-ghost" href="<?= url('/settings/tickets/portal#forms') ?>">Κλείσιμο</a>
                        </div>
                    </form>
                    <?php if ($editing): ?>
                        <form method="post" action="<?= url('/settings/tickets/forms/' . (int) $editing['id'] . '/delete') ?>" data-confirm="Διαγραφή της φόρμας «<?= e($editing['name']) ?>»; Όσες ιστοσελίδες τη χρησιμοποιούν θα δείχνουν «δεν βρέθηκε».">
                            <?= csrf_field() ?>
                            <button class="btn btn-ghost btn-sm danger"><?= icon('trash', 14) ?> Διαγραφή φόρμας</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

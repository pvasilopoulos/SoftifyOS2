<?php
/**
 * Ρυθμίσεις → Κουμπιά ενεργειών → νέο / επεξεργασία.
 *
 * @var array $b, $roles, $fields, $vars, $updatable, $automations, $php, $runs
 */
use App\Crm\ActionButtons;
use App\Crm\RecordLayouts;

$isEdit = !empty($b['id']);
$errors = App\Core\Session::getFlash('_errors', []);
$c = $b['config'];
$cv = static fn (string $k, $def = '') => $c[$k] ?? $def;
$err = static fn (string $k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$meta = ['fields' => $fields, 'vars' => $vars, 'updatable' => $updatable, 'php' => $php, 'ops' => RecordLayouts::OPS, 'conditions' => $b['conditions'] ?: ['match' => 'all', 'conditions' => []]];
$actionIcons = ['open_url' => 'external', 'copy' => 'copy', 'create_activity' => 'check-square', 'add_note' => 'note', 'update_field' => 'edit', 'add_tag' => 'tag', 'automation' => 'zap', 'webhook' => 'webhook', 'php' => 'code'];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/action-buttons', ['entity' => $b['entity']]) ?>"><?= icon('back', 14) ?> Κουμπιά ενεργειών</a>
        <h1><?= e($title) ?></h1>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?= icon('alert', 16) ?>
        <div><strong>Το κουμπί δεν αποθηκεύτηκε:</strong>
            <ul class="adm-error-list"><?php foreach ($errors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="<?= url($isEdit ? "/crm/action-buttons/{$b['id']}" : '/crm/action-buttons') ?>" class="grid grid-3-1" data-ab-form>
    <?= csrf_field() ?>
    <input type="hidden" name="conditions_json" data-ab-conds-json>
    <script type="application/json" data-ab-meta><?= json_encode($meta, $jsonFlags) ?></script>

    <div class="stack">
        <div class="card">
            <div class="card-header"><h3><span class="adm-step-no">1</span> Το κουμπί</h3><span class="muted small">Πώς φαίνεται και πού</span></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="ab-entity">Τύπος εγγραφής</label>
                    <select class="input" id="ab-entity" name="entity" data-ab-entity>
                        <?php foreach (RecordLayouts::ENTITIES as $ek => $en): ?>
                            <option value="<?= e($ek) ?>" <?= $b['entity'] === $ek ? 'selected' : '' ?>><?= e($en[0]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="ab-name">Κείμενο κουμπιού <span class="req">*</span></label>
                    <input class="input<?= isset($errors['name']) ? ' is-invalid' : '' ?>" id="ab-name" name="name" value="<?= e($b['name']) ?>" maxlength="80" required placeholder="π.χ. Αναζήτηση ΑΦΜ" data-ab-name>
                </div>
                <div class="field span-2">
                    <label for="ab-desc">Περιγραφή <small class="muted">(εμφανίζεται όταν περνά το ποντίκι)</small></label>
                    <input class="input" id="ab-desc" name="description" value="<?= e($b['description']) ?>" maxlength="255">
                </div>
                <div class="field span-2">
                    <span class="label">Εικονίδιο</span>
                    <div class="ab-icons">
                        <?php foreach (RecordLayouts::TAB_ICONS as $ic): ?>
                            <label title="<?= e($ic) ?>"><input type="radio" name="icon" value="<?= e($ic) ?>" <?= ($b['icon'] ?: 'zap') === $ic ? 'checked' : '' ?>><span><?= icon($ic, 16) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="field">
                    <label for="ab-style">Εμφάνιση</label>
                    <select class="input" id="ab-style" name="style" data-ab-style>
                        <?php foreach (ActionButtons::STYLES as $k => $l): ?><option value="<?= e($k) ?>" <?= $b['style'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="ab-place">Θέση</label>
                    <select class="input" id="ab-place" name="placement">
                        <?php foreach (ActionButtons::PLACEMENTS as $k => $l): ?><option value="<?= e($k) ?>" <?= $b['placement'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                    <p class="help">Σε ενότητα διάταξης: «Προσαρμογή διάταξης» → Βιβλιοθήκη → Κουμπιά.</p>
                </div>
                <div class="field span-2">
                    <span class="label">Προεπισκόπηση</span>
                    <div class="ab-prev"><span class="btn btn-ghost" data-ab-prev></span></div>
                </div>
            </div>
        </div>

        <div class="card adm-step">
            <div class="card-header"><h3><span class="adm-step-no">2</span> Τι κάνει</h3><span class="muted small">Μία ενέργεια ανά κουμπί</span></div>
            <div class="card-body stack">
                <div class="ab-actions">
                    <?php foreach (ActionButtons::ACTIONS as $k => [$l, $d]): ?>
                        <label class="ab-action"><input type="radio" name="action" value="<?= e($k) ?>" <?= $b['action'] === $k ? 'checked' : '' ?> data-ab-action><span><?= icon($actionIcons[$k] ?? 'zap', 18) ?><strong><?= e($l) ?></strong><small><?= e($d) ?></small></span></label>
                    <?php endforeach; ?>
                </div>
                <?= $err('action') ?>

                <div class="ab-pane form-grid" data-ab-pane="open_url">
                    <div class="field span-2">
                        <label>Σύνδεσμος</label>
                        <input class="input" name="config[url]" value="<?= e($cv('url')) ?>" maxlength="1000" placeholder="https://www.google.com/search?q={{name}}" data-ab-var-target>
                        <p class="help">https://…, /crm/… (εσωτερική σελίδα), mailto:{{email}} ή tel:{{phone}}. Οι μεταβλητές κωδικοποιούνται αυτόματα για URL.</p>
                        <?= $err('config.url') ?>
                    </div>
                    <label class="check span-2"><input type="checkbox" name="config[new_tab]" value="1" <?= $cv('new_tab', $isEdit ? false : true) ? 'checked' : '' ?>> <span>Άνοιγμα σε νέα καρτέλα</span></label>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="copy">
                    <div class="field span-2">
                        <label>Κείμενο για αντιγραφή</label>
                        <textarea class="input" name="config[text]" rows="4" maxlength="2000" placeholder="{{name}} · ΑΦΜ {{vat_number}}" data-ab-var-target><?= e($cv('text')) ?></textarea>
                        <?= $err('config.text') ?>
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="create_activity">
                    <div class="field">
                        <label>Τύπος</label>
                        <select class="input" name="config[activity_type]">
                            <?php foreach (activity_types() as $k => $t): ?><option value="<?= e($k) ?>" <?= $cv('activity_type', 'task') === $k ? 'selected' : '' ?>><?= e(is_array($t) ? ($t['label'] ?? $t[0] ?? $k) : $t) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Προτεραιότητα</label>
                        <select class="input" name="config[priority]">
                            <?php foreach (['low' => 'Χαμηλή', 'normal' => 'Κανονική', 'high' => 'Υψηλή'] as $k => $l): ?><option value="<?= $k ?>" <?= $cv('priority', 'normal') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field span-2">
                        <label>Θέμα</label>
                        <input class="input" name="config[subject]" value="<?= e($cv('subject')) ?>" maxlength="190" placeholder="Follow-up με {{name}}" data-ab-var-target>
                    </div>
                    <div class="field span-2">
                        <label>Περιγραφή</label>
                        <textarea class="input" name="config[body]" rows="3" maxlength="2000" data-ab-var-target><?= e($cv('body')) ?></textarea>
                    </div>
                    <div class="field">
                        <label>Προθεσμία σε ημέρες</label>
                        <input class="input" type="number" name="config[days]" value="<?= e((string) $cv('days', 1)) ?>" min="-365" max="365">
                    </div>
                    <div class="field">
                        <label>Ώρα</label>
                        <input class="input" type="time" name="config[time]" value="<?= e($cv('time', '10:00')) ?>">
                    </div>
                    <div class="field">
                        <label>Ανάθεση σε</label>
                        <select class="input" name="config[assign]">
                            <option value="me" <?= $cv('assign', 'me') === 'me' ? 'selected' : '' ?>>Τον χρήστη που πάτησε το κουμπί</option>
                            <option value="owner" <?= $cv('assign') === 'owner' ? 'selected' : '' ?>>Τον υπεύθυνο της εγγραφής</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Να ζητά κείμενο από τον χρήστη</label>
                        <input class="input" name="config[ask]" value="<?= e($cv('ask')) ?>" maxlength="120" placeholder="π.χ. Σχόλιο (κενό = όχι)">
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="add_note">
                    <div class="field span-2">
                        <label>Θέμα</label>
                        <input class="input" name="config[subject]" value="<?= e($cv('subject')) ?>" maxlength="190" placeholder="Σημείωση" data-ab-var-target>
                    </div>
                    <div class="field span-2">
                        <label>Κείμενο</label>
                        <textarea class="input" name="config[body]" rows="4" maxlength="4000" placeholder="Επικοινωνία από {{user.name}} στις {{today}}" data-ab-var-target><?= e($cv('body')) ?></textarea>
                        <?= $err('config.body') ?>
                    </div>
                    <div class="field span-2">
                        <label>Να ζητά κείμενο από τον χρήστη</label>
                        <input class="input" name="config[ask]" value="<?= e($cv('ask')) ?>" maxlength="120" placeholder="π.χ. Τι συζητήθηκε; (κενό = όχι)">
                        <p class="help">Το κείμενο του χρήστη μπαίνει στο τέλος, ή όπου γράψετε <code>{{input}}</code>.</p>
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="update_field">
                    <div class="field">
                        <label>Πεδίο</label>
                        <select class="input" name="config[field]" data-ab-upd data-current="<?= e($cv('field')) ?>"></select>
                        <?= $err('config.field') ?>
                    </div>
                    <div class="field">
                        <label>Νέα τιμή</label>
                        <input class="input" name="config[value]" value="<?= e($cv('value')) ?>" maxlength="1000" placeholder="τιμή, {{μεταβλητή}} ή =τύπος" data-ab-var-target>
                    </div>
                    <p class="help span-2">Όλα τα πεδία, και τα δικά σας (★). Τιμή: σταθερή, με <code>{{μεταβλητές}}</code> (και <code>{{input}}</code> αν ζητάτε κείμενο) ή τύπος που ξεκινά με <code>=</code>, π.χ. <code>=add_days(today(), 30)</code>, <code>=round({{amount}} * 1.24, 2)</code>. Λίστες: κωδικός ή ετικέτα. Μόνο για όσους έχουν δικαίωμα επεξεργασίας.</p>
                    <div class="field span-2">
                        <label>Να ζητά κείμενο από τον χρήστη</label>
                        <input class="input" name="config[ask]" value="<?= e($cv('ask')) ?>" maxlength="120" placeholder="κενό = όχι (π.χ. «Νέο τηλέφωνο;» και τιμή {{input}})">
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="add_tag">
                    <div class="field span-2">
                        <label>Ετικέτα</label>
                        <input class="input" name="config[tag]" value="<?= e($cv('tag')) ?>" maxlength="60" placeholder="π.χ. VIP">
                        <?= $err('config.tag') ?>
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="automation">
                    <div class="field span-2">
                        <label>Αυτοματισμός</label>
                        <select class="input" name="config[automation_id]">
                            <option value="">Διαλέξτε…</option>
                            <?php foreach ($automations as $au): ?><option value="<?= (int) $au['id'] ?>" <?= (int) $cv('automation_id', 0) === (int) $au['id'] ? 'selected' : '' ?>><?= e($au['name']) ?><?= $au['active'] ? '' : ' (ανενεργός)' ?></option><?php endforeach; ?>
                        </select>
                        <p class="help">Οι συνθήκες και οι ενέργειές του εκτελούνται για αυτή την εγγραφή, όποτε πατηθεί το κουμπί. <a href="<?= url('/crm/automations') ?>">Αυτοματισμοί</a></p>
                        <?= $err('config.automation_id') ?>
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="webhook">
                    <div class="field span-2">
                        <label>URL</label>
                        <input class="input" name="config[url]" value="<?= e($cv('url')) ?>" maxlength="1000" placeholder="https://hooks.zapier.com/…">
                        <p class="help">Στέλνεται POST με JSON: κουμπί, τύπος/κωδικός εγγραφής, χρήστης, κείμενο χρήστη και τα στοιχεία της εγγραφής. Εσωτερικές διευθύνσεις δικτύου δεν επιτρέπονται.</p>
                        <?= $err('config.url') ?>
                    </div>
                    <div class="field span-2">
                        <label>Να ζητά κείμενο από τον χρήστη</label>
                        <input class="input" name="config[ask]" value="<?= e($cv('ask')) ?>" maxlength="120" placeholder="κενό = όχι">
                    </div>
                </div>

                <div class="ab-pane form-grid" data-ab-pane="php">
                    <div class="field span-2">
                        <label>Ενέργεια προγραμματιστή</label>
                        <select class="input" name="config[key]" data-ab-php data-current="<?= e($cv('key')) ?>"></select>
                        <p class="help" data-ab-php-desc></p>
                        <?= $err('config.key') ?>
                    </div>
                    <div class="field span-2" data-ab-php-map data-current="<?= e(json_encode((object) ($cv('map', []) ?: []), JSON_UNESCAPED_UNICODE)) ?>"></div>
                    <div class="field span-2">
                        <label>Να ζητά κείμενο από τον χρήστη</label>
                        <input class="input" name="config[ask]" value="<?= e($cv('ask')) ?>" maxlength="120" placeholder="κενό = όχι">
                    </div>
                    <div class="span-2 ab-dev-help small">
                        <strong><?= icon('code', 14) ?> Νέα ενέργεια PHP</strong>
                        <p>Ο κώδικας δεν γράφεται εδώ: ο προγραμματιστής προσθέτει αρχείο <code>app/Actions/ΌνομαAction.php</code> με κλάση που υλοποιεί το <code>RecordAction</code> (παράδειγμα: <code>CompanySummaryAction.php</code>) και το ανεβάζει με Git. Μετά εμφανίζεται σε αυτή τη λίστα.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card adm-step">
            <div class="card-header"><h3><span class="adm-step-no">3</span> Ποιοι το βλέπουν</h3><span class="muted small">Ρόλοι και συνθήκες εγγραφής</span></div>
            <div class="card-body stack">
                <div>
                    <span class="label">Ρόλοι <small class="muted">(κανένας επιλεγμένος = όλοι)</small></span>
                    <div class="ab-roles">
                        <?php foreach ($roles as $rid => $rl): ?>
                            <label class="check"><input type="checkbox" name="roles[]" value="<?= (int) $rid ?>" <?= in_array($rid, $b['roles'], true) ? 'checked' : '' ?>> <span><?= e($rl) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div data-ab-conds-box>
                    <span class="label">Μόνο σε εγγραφές όπου</span>
                    <div class="ab-conds-match">
                        <select class="input input-sm" data-ab-match><option value="all">ισχύουν όλες</option><option value="any">ισχύει μία</option></select>
                    </div>
                    <div class="adm-rows" data-ab-conds></div>
                    <p class="muted small" data-ab-conds-empty>Χωρίς συνθήκες: εμφανίζεται σε όλες τις εγγραφές.</p>
                    <button type="button" class="btn btn-ghost btn-sm" data-ab-cond-add><?= icon('plus', 14) ?> Συνθήκη</button>
                </div>
                <p class="muted small" data-ab-conds-na hidden>Οι συνθήκες δεν υπάρχουν για προσφορές και τιμολόγια.</p>
                <p class="help">Εκτός από αυτά, ο χρήστης πρέπει να έχει και το δικαίωμα της ενέργειας (π.χ. δημιουργία δραστηριοτήτων, επεξεργασία εγγραφής).</p>
            </div>
        </div>

        <div class="card adm-step">
            <div class="card-header"><h3><span class="adm-step-no">4</span> Επιβεβαίωση</h3></div>
            <div class="card-body">
                <div class="field">
                    <label for="ab-confirm">Ερώτηση πριν την εκτέλεση <small class="muted">(κενό = χωρίς ερώτηση)</small></label>
                    <input class="input" id="ab-confirm" name="confirm_text" value="<?= e($b['confirm_text']) ?>" maxlength="255" placeholder="π.χ. Να σταλεί ο πελάτης στο λογιστήριο;">
                </div>
            </div>
        </div>

        <?php if ($isEdit): ?>
            <div class="card">
                <div class="card-header"><h3><?= icon('clock', 16) ?> Τελευταίες εκτελέσεις</h3></div>
                <?php if (!$runs): ?>
                    <div class="card-body muted small">Δεν έχει εκτελεστεί ακόμη<?= in_array($b['action'], ['open_url', 'copy'], true) ? ' (οι σύνδεσμοι και η αντιγραφή γίνονται στη σελίδα και δεν καταγράφονται)' : '' ?>.</div>
                <?php else: ?>
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th>Πότε</th><th>Χρήστης</th><th>Εγγραφή</th><th>Αποτέλεσμα</th></tr></thead>
                        <tbody>
                        <?php foreach ($runs as $r): ?>
                            <tr>
                                <td class="nowrap"><?= e(format_date($r['created_at'])) ?></td>
                                <td><?= e($r['user_name'] ?? '—') ?></td>
                                <td><a href="<?= url('/crm/' . ['company' => 'companies', 'branch' => 'branches', 'contact' => 'contacts', 'deal' => 'deals', 'quote' => 'quotes', 'invoice' => 'invoices'][$r['entity']] . '/' . (int) $r['record_id']) ?>">#<?= (int) $r['record_id'] ?></a></td>
                                <td><span class="badge <?= $r['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= $r['status'] === 'success' ? 'OK' : 'Σφάλμα' ?></span> <span class="small"><?= e($r['message']) ?></span> <span class="muted small"><?= (int) $r['ms'] ?>ms</span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="stack">
        <div class="card sticky-footer">
            <div class="card-body stack">
                <label class="switch-row">
                    <span><strong>Ενεργό</strong><small>Εμφανίζεται στις εγγραφές</small></span>
                    <span class="switch"><input type="checkbox" name="active" value="1" <?= !empty($b['active']) ? 'checked' : '' ?>><i></i></span>
                </label>
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> <?= $isEdit ? 'Αποθήκευση' : 'Δημιουργία' ?></button>
                <a class="btn btn-ghost btn-block" href="<?= url('/crm/action-buttons', ['entity' => $b['entity']]) ?>">Άκυρο</a>
                <?php if ($isEdit): ?>
                    <dl class="kv adm-kv">
                        <dt>Εκτελέσεις</dt><dd><?= number_el($b['run_count'] ?? 0) ?></dd>
                        <dt>Τελευταία</dt><dd><?= e(time_ago($b['last_run_at'] ?? null)) ?></dd>
                        <dt>Δημιουργία</dt><dd><?= e(format_date($b['created_at'] ?? null)) ?></dd>
                    </dl>
                <?php endif; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('code', 16) ?> Μεταβλητές</h3></div>
            <div class="card-body small">
                <p class="muted">Κλικ για προσθήκη στο πεδίο που επεξεργάζεστε. Υπάρχουν και όλες οι στήλες της εγγραφής, π.χ. <code>{{vat_number}}</code>, <code>{{email}}</code>.</p>
                <ul class="ab-vars" data-ab-vars></ul>
            </div>
        </div>
    </div>
</form>

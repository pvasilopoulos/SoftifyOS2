<?php
/**
 * Ρυθμίσεις → Αναζήτηση πελάτη.
 * @var array $cfg, $defaults, $options, $counts
 */
use App\Crm\CustomerSearch;

$levelIcons = ['company' => 'building', 'branch' => 'layers', 'space' => 'grid', 'contact' => 'users'];
$levelHelp = [
    'company' => 'Βρίσκει τον πελάτη απευθείας.',
    'branch'  => 'Επιλέγοντας υποκατάστημα συμπληρώνεται ο πελάτης του.',
    'space'   => 'Επιλέγοντας χώρο συμπληρώνεται ο πελάτης του (με τη διαδρομή υποκατάστημα › χώρος).',
    'contact' => 'Βρίσκει τον πελάτη μέσα από μια επαφή του.',
];
$posOf = array_flip($cfg['order']);
$isDefault = $cfg == $defaults;
?>
<div class="page-header">
    <div>
        <h1>Αναζήτηση πελάτη</h1>
        <p class="subtitle">Πώς ψάχνει το πεδίο «Πελάτης» σε όλες τις φόρμες (δραστηριότητες, ευκαιρίες, επαφές, προσφορές, τιμολόγια) · <?= e(App\Core\Tenant::current()['name'] ?? '') ?></p>
    </div>
    <div class="actions">
        <?php if (!$isDefault): ?>
            <form method="post" action="<?= url('/crm/search-settings') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" name="reset" value="1" data-confirm="Επαναφορά της αναζήτησης πελάτη στις προεπιλογές;"><?= icon('refresh', 16) ?> Προεπιλογές</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="ss-layout">
<form method="post" action="<?= url('/crm/search-settings') ?>" class="ss-form" data-dirty-guard>
    <?= csrf_field() ?>

    <div class="card">
        <div class="card-header"><h3><?= icon('layers', 18) ?> Πού ψάχνει</h3></div>
        <div class="card-body">
            <p class="muted ss-lead">Τα αποτελέσματα εμφανίζονται σε ομάδες, με τη σειρά που ορίζετε. Για κάθε επίπεδο επιλέξτε σε ποια πεδία ψάχνει και τι δείχνει κάτω από το όνομα.</p>
            <div class="ss-levels">
                <?php foreach (CustomerSearch::LEVELS as $lv => $label): ?>
                    <section class="ss-level<?= $cfg['levels'][$lv] ? '' : ' is-off' ?>" data-ss-level>
                        <header>
                            <label class="switch-row">
                                <input type="checkbox" name="levels[<?= $lv ?>]" value="1" <?= $cfg['levels'][$lv] ? 'checked' : '' ?> data-ss-toggle>
                                <span class="ss-level-title"><?= icon($levelIcons[$lv], 16) ?> <?= e($label) ?></span>
                                <span class="badge badge-muted"><?= number_format((int) ($counts[$lv] ?? 0), 0, ',', '.') ?></span>
                            </label>
                            <label class="ss-pos" title="Σειρά εμφάνισης">
                                <span>Σειρά</span>
                                <select class="input input-sm" name="position[<?= $lv ?>]">
                                    <?php for ($i = 1; $i <= count(CustomerSearch::LEVELS); $i++): ?>
                                        <option value="<?= $i ?>" <?= ($posOf[$lv] ?? 9) + 1 === $i ? 'selected' : '' ?>><?= $i ?></option>
                                    <?php endfor; ?>
                                </select>
                            </label>
                        </header>
                        <p class="muted ss-help"><?= e($levelHelp[$lv]) ?></p>
                        <div class="ss-cols">
                            <div>
                                <h4>Ψάχνει σε</h4>
                                <div class="ss-chips">
                                    <?php foreach ($options[$lv] as $key => $fl): ?>
                                        <label class="ss-chip<?= in_array($key, ['trade_name'], true) ? ' ss-new' : '' ?>">
                                            <input type="checkbox" name="fields[<?= $lv ?>][]" value="<?= e($key) ?>" <?= in_array($key, $cfg['fields'][$lv], true) ? 'checked' : '' ?>>
                                            <span><?= e($fl) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div>
                                <h4>Δείχνει κάτω από το όνομα <small class="muted">(έως 4)</small></h4>
                                <div class="ss-chips" data-ss-max="4">
                                    <?php foreach (CustomerSearch::SUBTITLES[$lv] as $key => $sl): ?>
                                        <label class="ss-chip">
                                            <input type="checkbox" name="subtitle[<?= $lv ?>][]" value="<?= e($key) ?>" <?= in_array($key, $cfg['subtitle'][$lv], true) ? 'checked' : '' ?>>
                                            <span><?= e($sl) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('search', 18) ?> Πώς ψάχνει</h3></div>
        <div class="card-body form-grid">
            <div class="field span-2">
                <label>Ταίριασμα</label>
                <div class="segmented">
                    <label class="<?= $cfg['match'] === 'contains' ? 'active' : '' ?>"><input type="radio" name="match" value="contains" <?= $cfg['match'] === 'contains' ? 'checked' : '' ?> hidden> Περιέχει</label>
                    <label class="<?= $cfg['match'] === 'starts' ? 'active' : '' ?>"><input type="radio" name="match" value="starts" <?= $cfg['match'] === 'starts' ? 'checked' : '' ?> hidden> Αρχίζει με</label>
                </div>
                <small class="muted">«Περιέχει»: το «ενέργ» βρίσκει το «Αστέρας Ενέργεια». «Αρχίζει με»: λιγότερα, πιο στοχευμένα αποτελέσματα. Οι αριθμοί (ΑΦΜ, κωδικοί) ταιριάζουν πρώτα ακριβώς.</small>
            </div>
            <label class="check span-2"><input type="checkbox" name="greeklish" value="1" <?= $cfg['greeklish'] ? 'checked' : '' ?>> <span><strong>Greeklish</strong> — το «asteras» βρίσκει τον «Αστέρας», το «kozani» την «Κοζάνη»</span></label>
            <label class="check span-2"><input type="checkbox" name="parents" value="1" <?= $cfg['parents'] ? 'checked' : '' ?>> <span><strong>Αναζήτηση με όνομα γονέα</strong> — το «αστερας ηρακλειο» βρίσκει το υποκατάστημα Ηρακλείου του Αστέρα και τους χώρους του</span></label>
            <label class="check span-2"><input type="checkbox" name="active" value="1" <?= $cfg['active'] ? 'checked' : '' ?>> <span><strong>Μόνο ενεργά</strong> υποκαταστήματα και χώροι</span></label>
            <label class="check span-2"><input type="checkbox" name="mine" value="1" <?= $cfg['mine'] ? 'checked' : '' ?>> <span><strong>Μόνο οι πελάτες μου</strong> — όπου ο χρήστης είναι υπεύθυνος (πέρα από ό,τι ήδη ορίζει η ορατότητα εγγραφών)</span></label>
            <label class="check span-2"><input type="checkbox" name="create" value="1" <?= $cfg['create'] ? 'checked' : '' ?>> <span><strong>«Νέος πελάτης»</strong> στο τέλος των αποτελεσμάτων, με προσυμπληρωμένο ό,τι γράφτηκε</span></label>
            <div class="field">
                <label for="ss-min">Ελάχιστοι χαρακτήρες</label>
                <input class="input" type="number" id="ss-min" name="min_chars" min="1" max="5" value="<?= (int) $cfg['min_chars'] ?>">
            </div>
            <div class="field">
                <label for="ss-per">Αποτελέσματα ανά ομάδα</label>
                <input class="input" type="number" id="ss-per" name="per_group" min="1" max="20" value="<?= (int) $cfg['per_group'] ?>">
            </div>
        </div>
    </div>

    <div class="form-actions sticky-actions">
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button>
    </div>
</form>

<aside class="ss-side">
    <div class="card ss-try">
        <div class="card-header"><h3><?= icon('search', 18) ?> Δοκιμή</h3></div>
        <div class="card-body">
            <p class="muted">Δοκιμάστε την αναζήτηση όπως θα τη δουν οι χρήστες (με τις αποθηκευμένες ρυθμίσεις).</p>
            <?= lookup_field('ss_try_company', 'companies', null, null, ['placeholder' => 'π.χ. επωνυμία, ΑΦΜ, υποκατάστημα, χώρος…']) ?>
            <div class="ss-picked muted" data-ss-picked></div>
            <ul class="ss-tips">
                <li>Χωρίς τόνους και κεφαλαία: «αθηνα» = «ΑΘΗΝΑ» = «Αθήνα».</li>
                <li>9 ψηφία → ΑΦΜ. Τηλέφωνα χωρίς κενά ή παύλες.</li>
                <li>Πολλές λέξεις: κάθε λέξη ταιριάζει κάπου («ερμης κεντρικο αιθουσα»).</li>
                <li>Με άδειο πεδίο εμφανίζονται οι πρόσφατες επιλογές σας.</li>
            </ul>
        </div>
    </div>
</aside>
</div>

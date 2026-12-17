<?php
/**
 * Νέο ticket: αιτών & πελάτης, αίτημα (πλήρης editor, SoftiAI, διπλότυπα, άρθρα), δρομολόγηση, χρόνοι, ειδοποίηση πελάτη.
 * @var ?array $company  @var ?array $contact  @var ?array $parent  @var ?array $asset
 */
use App\Tickets\Lists;
use App\Tickets\Setup;

$tid = (int) App\Core\Tenant::id();
$uid = (int) App\Core\Auth::id();
$reqCat = Setup::get('require_category', $tid) === '1';
$reqCustomer = Setup::get('require_customer', $tid) === '1';
$defDept = old('department_id', (int) Setup::get('default_department', $tid) ?: Lists::defaultId('departments'));
// Πρόσθετα πεδία: όλα αποδίδονται, η εμβέλεια / οι συνθήκες εφαρμόζονται ζωντανά
$cfOld = (array) old('cf', []);
$cfVals = array_map(static fn ($v) => is_array($v) ? json_encode(array_values($v), JSON_UNESCAPED_UNICODE) : (string) $v, $cfOld);
$cfTicket = ['id' => 0, 'tenant_id' => $tid, 'department_id' => $defDept, 'type_id' => old('type_id', Lists::defaultId('types')), 'priority_id' => old('priority_id', Lists::defaultId('priorities')),
    'category_id' => old('category_id'), 'status_id' => Lists::defaultId('statuses'), 'channel' => old('channel', 'phone')];
// Εξοπλισμός και συμβόλαια του πελάτη (οι λίστες ανανεώνονται όταν αλλάζει ο πελάτης)
$assetCompany = (int) old('company_id', $company['id'] ?? 0);
$assetList = App\Tickets\Assets::forCompany($tid, $assetCompany ?: null);
$assetSel = (string) old('asset_id', $asset['id'] ?? '');
$contracts = $assetCompany ? App\Tickets\Contracts::forCompany($tid, $assetCompany, true) : [];
$cfRows = array_map(static fn ($f) => ['f' => $f, 'v' => $cfVals[$f['key']] ?? null, 'visible' => App\Tickets\Fields::visible($f, $cfTicket, $cfVals)], array_values(App\Tickets\Fields::defs($tid)));
$aiOn = App\Tickets\Ai::available();
$members = tenant_members();
$macros = array_values(array_filter(App\Tickets\Macros::forTicket(['tenant_id' => $tid, 'department_id' => $defDept], $uid), static fn ($m) => trim(strip_tags((string) $m['body'])) !== ''));
$tagPool = [];
foreach (db()->all("SELECT tags FROM tickets WHERE tenant_id = ? AND tags IS NOT NULL AND tags <> '' ORDER BY id DESC LIMIT 400", [$tid]) as $r) {
    foreach (explode(',', (string) $r['tags']) as $tg) {
        $tg = trim($tg);
        if ($tg !== '') {
            $tagPool[$tg] = ($tagPool[$tg] ?? 0) + 1;
        }
    }
}
arsort($tagPool);
$tagPool = array_slice(array_keys($tagPool), 0, 60);
$channel = (string) old('channel', 'phone');
$followers = array_map('intval', (array) old('follower_ids', []));
$hasOld = (bool) old('subject', '');
$draftKey = 'tk-new:' . $tid . ':' . $uid;
?>
<div class="page-header tkc-head">
    <div>
        <a class="back-link" href="<?= url('/tickets') ?>"><?= icon('back', 14) ?> Tickets</a>
        <h1>Νέο ticket</h1>
        <?php if ($parent): ?><p class="subtitle">Θυγατρικό του <a href="<?= url('/tickets/' . (int) $parent['id']) ?>"><?= e($parent['number'] . ' · ' . $parent['subject']) ?></a></p><?php endif; ?>
    </div>
    <div class="actions">
        <span class="tkc-draft-state muted small" data-tkc-draft-state aria-live="polite"></span>
        <button type="button" class="btn btn-ghost btn-sm" data-tkc-draft-clear hidden><?= icon('trash', 14) ?> Καθαρισμός φόρμας</button>
    </div>
</div>

<div class="alert alert-info tkc-restore" data-tkc-restore hidden>
    <?= icon('clock', 16) ?>
    <span>Βρέθηκε πρόχειρο ticket <b data-tkc-restore-when></b>: <span data-tkc-restore-subject></span></span>
    <span class="tkc-restore-actions">
        <button type="button" class="btn btn-sm btn-primary" data-tkc-restore-yes>Επαναφορά</button>
        <button type="button" class="btn btn-sm btn-ghost" data-tkc-restore-no>Απόρριψη</button>
    </span>
</div>

<form method="post" action="<?= url('/tickets') ?>" enctype="multipart/form-data" class="tkc" data-tk-create data-tkc
      data-draft-key="<?= e($draftKey) ?>" data-has-old="<?= $hasOld ? '1' : '0' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($parent): ?><input type="hidden" name="parent_id" value="<?= (int) $parent['id'] ?>"><?php endif; ?>

    <div class="tkc-main">
        <!-- ============ Αιτών ============ -->
        <section class="card tkc-card" aria-labelledby="tkc-h-who">
            <header class="tkc-card-head">
                <span class="tkc-step" aria-hidden="true">1</span>
                <h2 id="tkc-h-who">Αιτών</h2>
                <?php if (can('crm.contacts.create')): ?>
                    <button type="button" class="btn btn-ghost btn-sm" data-tkc-new-contact aria-expanded="false" aria-controls="tkc-new-contact"><?= icon('user-plus', 14) ?> Νέα επαφή</button>
                <?php endif; ?>
            </header>
            <div class="tkc-card-body">
                <div class="tkc-fields tkc-cols-2">
                    <div class="field">
                        <label for="company_id">Πελάτης<?= $reqCustomer ? ' <span class="req">*</span>' : '' ?></label>
                        <?= lookup_field('company_id', 'companies', old('company_id', $company['id'] ?? null), $company['name'] ?? null, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                        <?= field_error('company_id') ?>
                    </div>
                    <div class="field">
                        <label for="contact_id">Επαφή</label>
                        <?= lookup_field('contact_id', 'contacts', old('contact_id', $contact['id'] ?? null), $contact['name'] ?? null, ['placeholder' => 'Αναζήτηση επαφής…', 'filter' => ['company_id' => '#company_id']]) ?>
                    </div>
                    <div class="field">
                        <label for="tk-req-email">Email αιτούντος</label>
                        <input class="input<?= invalid('requester_email') ?>" id="tk-req-email" type="email" name="requester_email" value="<?= e(old('requester_email', $contact['email'] ?? '')) ?>" maxlength="190" placeholder="Για απαντήσεις μέσω email" autocomplete="off" inputmode="email">
                        <?= field_error('requester_email') ?>
                        <div class="tkc-hint" data-tkc-match hidden></div>
                    </div>
                    <div class="field">
                        <label for="tk-req-name">Όνομα αιτούντος</label>
                        <input class="input" id="tk-req-name" name="requester_name" value="<?= e(old('requester_name', $contact['name'] ?? '')) ?>" maxlength="190" autocomplete="off">
                    </div>
                </div>

                <?php if (can('crm.contacts.create')): ?>
                    <div class="tkc-inline-form" id="tkc-new-contact" data-tkc-contact-form hidden>
                        <h3><?= icon('user-plus', 15) ?> Νέα επαφή <small class="muted">· συνδέεται με τον πελάτη που έχει επιλεγεί</small></h3>
                        <div class="tkc-fields tkc-cols-2">
                            <div class="field"><label for="tkc-nc-first">Όνομα <span class="req">*</span></label><input class="input" id="tkc-nc-first" data-nc="first_name" maxlength="100" autocomplete="off"></div>
                            <div class="field"><label for="tkc-nc-last">Επώνυμο</label><input class="input" id="tkc-nc-last" data-nc="last_name" maxlength="100" autocomplete="off"></div>
                            <div class="field"><label for="tkc-nc-email">Email</label><input class="input" id="tkc-nc-email" type="email" data-nc="email" maxlength="190" autocomplete="off" inputmode="email"></div>
                            <div class="field"><label for="tkc-nc-phone">Τηλέφωνο</label><input class="input" id="tkc-nc-phone" type="tel" data-nc="phone" maxlength="50" autocomplete="off" inputmode="tel"></div>
                        </div>
                        <div class="tkc-inline-actions">
                            <button type="button" class="btn btn-primary btn-sm" data-tkc-nc-save><?= icon('check', 14) ?> Δημιουργία επαφής</button>
                            <button type="button" class="btn btn-ghost btn-sm" data-tkc-nc-cancel>Άκυρο</button>
                        </div>
                    </div>
                <?php endif; ?>

                <details class="tkc-more" <?= old('cc_emails') || $assetSel || old('contract_id') ? 'open' : '' ?>>
                    <summary><?= icon('chevron', 14) ?> Κοινοποίηση, εξοπλισμός, συμβόλαιο</summary>
                    <div class="tkc-fields tkc-cols-2">
                        <div class="field span-2">
                            <label for="tkc-cc">Κοινοποίηση (CC)</label>
                            <input class="input<?= invalid('cc_emails') ?>" id="tkc-cc" name="cc_emails" value="<?= e(old('cc_emails', '')) ?>" maxlength="1000" placeholder="email1@…, email2@…" autocomplete="off" inputmode="email">
                            <?= field_error('cc_emails') ?>
                            <small class="muted">Λαμβάνουν αντίγραφο των απαντήσεων προς τον πελάτη.</small>
                        </div>
                        <div class="field" data-tkc-asset-field<?= $assetCompany ? '' : ' hidden' ?>>
                            <label for="tk-asset">Εξοπλισμός</label>
                            <select class="input" id="tk-asset" name="asset_id" data-tk-assets>
                                <option value="">— Κανένας —</option>
                                <?php foreach ($assetList as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $assetSel === (string) $a['id'] ? 'selected' : '' ?>><?= e(App\Tickets\Assets::label($a)) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field" data-tkc-contract-field<?= $contracts ? '' : ' hidden' ?>>
                            <label for="tkc-contract">Συμβόλαιο</label>
                            <select class="input" id="tkc-contract" name="contract_id" data-tkc-contracts>
                                <option value="">Αυτόματα (το ενεργό του πελάτη)</option>
                                <?php foreach ($contracts as $k): ?><option value="<?= (int) $k['id'] ?>" <?= (string) old('contract_id', '') === (string) $k['id'] ? 'selected' : '' ?>><?= e($k['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </details>

                <div class="tkc-customer" data-tkc-customer hidden aria-live="polite"></div>
            </div>
        </section>

        <!-- ============ Αίτημα ============ -->
        <section class="card tkc-card" aria-labelledby="tkc-h-req">
            <header class="tkc-card-head">
                <span class="tkc-step" aria-hidden="true">2</span>
                <h2 id="tkc-h-req">Αίτημα</h2>
            </header>
            <div class="tkc-card-body">
                <fieldset class="tkc-channels">
                    <legend>Κανάλι</legend>
                    <div class="tkc-chips" role="radiogroup" aria-label="Κανάλι">
                        <?php foreach (Lists::CHANNELS as $k => [$l, $ic]): ?>
                            <label class="tkc-chip"><input type="radio" name="channel" value="<?= e($k) ?>" <?= $channel === $k ? 'checked' : '' ?>><?= icon($ic, 14) ?> <?= e($l) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="field">
                    <div class="tkc-label-row">
                        <label for="tk-subject">Θέμα <span class="req">*</span></label>
                        <?php if ($aiOn): ?><button type="button" class="tkc-ai-link" data-tkc-ai-subject><?= icon('sparkles', 13) ?> Θέμα από την περιγραφή</button><?php endif; ?>
                    </div>
                    <input class="input input-lg<?= invalid('subject') ?>" id="tk-subject" name="subject" value="<?= e(old('subject', '')) ?>" required maxlength="255" autofocus placeholder="Σύντομη περιγραφή του αιτήματος" autocomplete="off">
                    <?= field_error('subject') ?>
                </div>

                <div class="field">
                    <div class="tkc-label-row">
                        <div class="tk-first-kind segmented segmented-sm" role="radiogroup" aria-label="Τύπος πρώτου μηνύματος">
                            <label><input type="radio" name="first_kind" value="customer" <?= old('first_kind', 'customer') !== 'note' ? 'checked' : '' ?>> <?= icon('user', 13) ?> Περιγραφή πελάτη</label>
                            <label><input type="radio" name="first_kind" value="note" <?= old('first_kind') === 'note' ? 'checked' : '' ?>> <?= icon('lock', 13) ?> Εσωτερική σημείωση</label>
                        </div>
                        <span class="muted small" data-tkc-note-hint hidden>Γράψτε <b>@</b> για να αναφέρετε συνάδελφο.</span>
                    </div>
                    <?php ob_start(); ?>
                        <?php if ($aiOn): ?>
                            <span class="sep"></span>
                            <div class="tkc-ai-menu" data-tkc-ai-menu>
                                <button type="button" class="tkc-ai-btn" data-rx="ai" aria-haspopup="menu" aria-expanded="false" title="SoftiAI"><?= icon('sparkles', 14) ?> <span>SoftiAI</span></button>
                                <div class="tkc-pop" role="menu" hidden>
                                    <button type="button" role="menuitem" data-ai="improve"><?= icon('check', 14) ?> Βελτίωση κειμένου</button>
                                    <button type="button" role="menuitem" data-ai="formal"><?= icon('briefcase', 14) ?> Πιο επίσημο</button>
                                    <button type="button" role="menuitem" data-ai="shorter"><?= icon('columns', 14) ?> Πιο σύντομο</button>
                                    <div class="tkc-pop-sep"></div>
                                    <span class="tkc-pop-label">Μετάφραση σε</span>
                                    <?php foreach (App\Tickets\Ai::LANGS as $lc => $ln): ?>
                                        <button type="button" role="menuitem" data-ai="translate" data-lang="<?= e($lc) ?>"><?= icon('globe', 14) ?> <?= e($ln) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($macros): ?>
                            <span class="sep"></span>
                            <select class="tkc-macro" data-tkc-macro aria-label="Εισαγωγή macro">
                                <option value="">Macro…</option>
                                <?php foreach ($macros as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    <?php $extra = (string) ob_get_clean(); ?>
                    <?= partial('tickets/_editor', ['name' => 'body', 'value' => old('body', ''), 'rich' => true, 'extra' => $extra, 'max' => 100000, 'label' => 'Περιγραφή αιτήματος',
                        'placeholder' => 'Τι ζητά ο πελάτης; Βήματα, μηνύματα σφάλματος, στιγμιότυπα… (επικολλήστε ή σύρετε εικόνες)']) ?>
                    <div class="tkc-editor-foot">
                        <label class="tk-files-pick btn btn-ghost btn-sm"><?= icon('paperclip', 14) ?> Συνημμένα <input type="file" name="files[]" multiple hidden data-tk-files></label>
                        <ul class="tk-file-list" data-tk-file-list></ul>
                        <span class="tkc-count muted small" data-tkc-count aria-live="polite"></span>
                    </div>
                </div>

                <div class="tkc-suggest" data-tkc-suggest hidden aria-live="polite">
                    <div class="tkc-suggest-col" data-tkc-dupes hidden>
                        <h3><?= icon('copy', 14) ?> Μήπως υπάρχει ήδη;</h3>
                        <ul></ul>
                    </div>
                    <div class="tkc-suggest-col" data-tkc-kb hidden>
                        <h3><?= icon('book', 14) ?> Σχετικά άρθρα</h3>
                        <ul></ul>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($cfRows): ?>
            <section class="card tkc-card">
                <header class="tkc-card-head"><span class="tkc-step" aria-hidden="true">3</span><h2>Πρόσθετα στοιχεία</h2></header>
                <div class="tkc-card-body"><?= partial('tickets/_custom_fields', ['rows' => $cfRows, 'mode' => 'create']) ?></div>
            </section>
        <?php endif; ?>
    </div>

    <aside class="tkc-side">
        <?php if ($aiOn): ?>
            <section class="card tkc-card tkc-ai-card" data-tkc-triage>
                <header class="tkc-card-head">
                    <h2><?= icon('sparkles', 15) ?> SoftiAI</h2>
                    <button type="button" class="btn btn-ghost btn-sm" data-tkc-triage-run><?= icon('zap', 14) ?> Πρόταση πεδίων</button>
                </header>
                <div class="tkc-card-body" data-tkc-triage-body>
                    <p class="muted small">Διαβάζει θέμα και περιγραφή και προτείνει τμήμα, τύπο, κατηγορία, προτεραιότητα, υπεύθυνο και ετικέτες. Τίποτα δεν αλλάζει χωρίς το κλικ σας.</p>
                </div>
            </section>
        <?php endif; ?>

        <section class="card tkc-card">
            <header class="tkc-card-head"><h2>Δρομολόγηση</h2></header>
            <div class="tkc-card-body tkc-fields">
                <div class="field">
                    <label for="tk-dept">Τμήμα</label>
                    <select class="input" id="tk-dept" name="department_id"><?= Lists::options('departments', $defDept, false) ?></select>
                </div>
                <div class="tkc-fields tkc-cols-2 tkc-tight">
                    <div class="field">
                        <label for="tk-type">Τύπος</label>
                        <select class="input" id="tk-type" name="type_id"><?= Lists::options('types', old('type_id', Lists::defaultId('types')), false) ?></select>
                    </div>
                    <div class="field">
                        <label for="tk-prio">Προτεραιότητα</label>
                        <select class="input" id="tk-prio" name="priority_id"><?= Lists::options('priorities', old('priority_id', Lists::defaultId('priorities')), false) ?></select>
                    </div>
                </div>
                <div class="field">
                    <label for="tk-cat">Κατηγορία<?= $reqCat ? ' <span class="req">*</span>' : '' ?></label>
                    <select class="input<?= invalid('category_id') ?>" id="tk-cat" name="category_id" data-tk-category><?= Lists::options('categories', old('category_id')) ?></select>
                    <?= field_error('category_id') ?>
                </div>
                <div class="field">
                    <label>Υπεύθυνοι</label>
                    <?php $oldIds = array_map('intval', (array) old('assignee_ids', array_filter([old('assignee_id')]))); ?>
                    <?= partial('tickets/_assignees', ['mode' => 'form', 'selected' => $oldIds, 'primary' => (int) old('assignee_id') ?: null, 'editable' => true, 'selfOnly' => !can('tickets.assign')]) ?>
                    <small class="muted">Κενό = αυτόματη ανάθεση του τμήματος. Ο πρώτος (★) είναι ο κύριος υπεύθυνος.</small>
                </div>
                <div class="field">
                    <label for="tkc-follow-q">Ακόλουθοι</label>
                    <div class="tkc-people" data-tkc-people>
                        <div class="tkc-people-chips" data-tkc-people-chips></div>
                        <input class="input" id="tkc-follow-q" placeholder="Προσθήκη συναδέλφου…" autocomplete="off" data-tkc-people-q role="combobox" aria-expanded="false" aria-controls="tkc-people-list">
                        <ul class="tkc-pop tkc-people-list" id="tkc-people-list" role="listbox" hidden></ul>
                        <?php foreach ($followers as $fid): ?><input type="hidden" name="follower_ids[]" value="<?= (int) $fid ?>"><?php endforeach; ?>
                    </div>
                    <small class="muted">Ενημερώνονται για κάθε κίνηση του ticket.</small>
                </div>
                <div class="field">
                    <label for="tkc-tags">Ετικέτες</label>
                    <div class="tkc-tags" data-tkc-tags>
                        <div class="tkc-tag-chips" data-tkc-tag-chips></div>
                        <input class="input" id="tkc-tags-q" placeholder="Ετικέτα + Enter" autocomplete="off" list="tkc-tag-pool" data-tkc-tag-q aria-describedby="tkc-tags-help">
                        <input type="hidden" id="tkc-tags" name="tags" value="<?= e(old('tags', '')) ?>" data-tkc-tag-value>
                        <datalist id="tkc-tag-pool"><?php foreach ($tagPool as $tg): ?><option value="<?= e($tg) ?>"><?php endforeach; ?></datalist>
                    </div>
                    <small class="muted" id="tkc-tags-help">Enter ή κόμμα για προσθήκη.</small>
                </div>
            </div>
        </section>

        <section class="card tkc-card">
            <header class="tkc-card-head"><h2>Προθεσμία & ορατότητα</h2></header>
            <div class="tkc-card-body tkc-fields">
                <div class="field">
                    <label for="tkc-due-text">Προθεσμία</label>
                    <div class="tkc-date" data-tkc-date>
                        <input class="input" id="tkc-due-text" placeholder="ηη/μμ/εεεε ωω:λλ" autocomplete="off" inputmode="numeric" data-tkc-date-text aria-describedby="tkc-due-help">
                        <button type="button" class="btn-icon" data-tkc-date-pick aria-label="Επιλογή από ημερολόγιο" title="Ημερολόγιο"><?= icon('calendar', 16) ?></button>
                        <input type="datetime-local" class="tkc-date-native" tabindex="-1" aria-hidden="true" data-tkc-date-native>
                        <input type="hidden" name="due_at" value="<?= e(old('due_at', '')) ?>" data-tkc-date-value>
                    </div>
                    <div class="tkc-quick" role="group" aria-label="Γρήγορη επιλογή προθεσμίας">
                        <button type="button" data-due="4h">+4 ώρες</button>
                        <button type="button" data-due="eod">Σήμερα 17:00</button>
                        <button type="button" data-due="tomorrow">Αύριο 10:00</button>
                        <button type="button" data-due="3d">+3 ημέρες</button>
                        <button type="button" data-due="monday">Δευτέρα</button>
                        <button type="button" data-due="" class="tkc-quick-clear">Καμία</button>
                    </div>
                    <small class="muted" id="tkc-due-help" data-tkc-date-help>Κενό = προθεσμία από το SLA.</small>
                </div>
                <?php if (can('tickets.confidential')): ?>
                    <label class="check"><input type="checkbox" name="confidential" value="1" <?= old('confidential') ? 'checked' : '' ?>> <?= icon('lock', 13) ?> Εμπιστευτικό <small class="muted">· μόνο υπεύθυνοι και διαχειριστές</small></label>
                <?php endif; ?>
            </div>
        </section>

        <section class="card tkc-card" data-tkc-ack>
            <header class="tkc-card-head"><h2>Ειδοποίηση πελάτη</h2></header>
            <div class="tkc-card-body tkc-fields">
                <label class="check"><input type="checkbox" name="send_ack" value="1" data-tkc-ack-on <?= old('send_ack') ? 'checked' : '' ?>> <?= icon('mail', 13) ?> Αποστολή email παραλαβής</label>
                <p class="muted small" data-tkc-ack-info>Ελέγχεται ποιο πρότυπο θα φύγει…</p>
                <button type="button" class="btn btn-ghost btn-sm" data-tkc-ack-preview hidden><?= icon('eye', 14) ?> Προεπισκόπηση email</button>
            </div>
        </section>

        <div class="tkc-submit" data-tkc-submit>
            <div class="tkc-submit-summary muted small" data-tkc-summary></div>
            <div class="tkc-submit-btns">
                <button class="btn btn-primary" name="after" value="open" data-tkc-go><?= icon('check', 16) ?> Δημιουργία ticket</button>
                <button class="btn btn-ghost" name="after" value="new" title="Δημιουργία και νέα κενή φόρμα"><?= icon('plus', 15) ?> <span>Και νέο</span></button>
            </div>
            <small class="muted tkc-kbd">Ctrl+Enter για δημιουργία</small>
        </div>
    </aside>
</form>

<dialog class="tkc-dialog" data-tkc-ack-dialog aria-labelledby="tkc-ack-title">
    <header>
        <h2 id="tkc-ack-title">Email παραλαβής</h2>
        <button type="button" class="btn-icon" data-tkc-dialog-close aria-label="Κλείσιμο"><?= icon('x', 16) ?></button>
    </header>
    <div class="tkc-dialog-meta" data-tkc-ack-meta></div>
    <iframe title="Προεπισκόπηση email παραλαβής" sandbox="" data-tkc-ack-frame></iframe>
</dialog>

<script type="application/json" data-tk-members><?= json_encode(array_map(static fn ($m) => ['id' => (int) $m['id'], 'name' => $m['name']], $members), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

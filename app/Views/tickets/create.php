<?php
/**
 * @var ?array $company  @var ?array $contact  @var ?array $parent  @var ?array $asset
 */
use App\Tickets\Lists;
use App\Tickets\Setup;

$tid = (int) App\Core\Tenant::id();
$reqCat = Setup::get('require_category', $tid) === '1';
$reqCustomer = Setup::get('require_customer', $tid) === '1';
$defDept = old('department_id', (int) Setup::get('default_department', $tid) ?: Lists::defaultId('departments'));
// Πρόσθετα πεδία: όλα αποδίδονται, η εμβέλεια / οι συνθήκες εφαρμόζονται ζωντανά
$cfOld = (array) old('cf', []);
$cfVals = array_map(static fn ($v) => is_array($v) ? json_encode(array_values($v), JSON_UNESCAPED_UNICODE) : (string) $v, $cfOld);
$cfTicket = ['id' => 0, 'tenant_id' => $tid, 'department_id' => $defDept, 'type_id' => old('type_id', Lists::defaultId('types')), 'priority_id' => old('priority_id', Lists::defaultId('priorities')),
    'category_id' => old('category_id'), 'status_id' => Lists::defaultId('statuses'), 'channel' => old('channel', 'phone')];
// Εξοπλισμός του πελάτη (η λίστα ανανεώνεται όταν αλλάζει ο πελάτης)
$assetCompany = (int) old('company_id', $company['id'] ?? 0);
$assetList = App\Tickets\Assets::forCompany($tid, $assetCompany ?: null);
$assetSel = (string) old('asset_id', $asset['id'] ?? '');
$cfRows = array_map(static fn ($f) => ['f' => $f, 'v' => $cfVals[$f['key']] ?? null, 'visible' => App\Tickets\Fields::visible($f, $cfTicket, $cfVals)], array_values(App\Tickets\Fields::defs($tid)));
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/tickets') ?>"><?= icon('back', 14) ?> Tickets</a>
        <h1>Νέο ticket</h1>
        <?php if ($parent): ?><p class="subtitle">Θυγατρικό του <a href="<?= url('/tickets/' . (int) $parent['id']) ?>"><?= e($parent['number'] . ' · ' . $parent['subject']) ?></a></p><?php endif; ?>
    </div>
</div>

<form method="post" action="<?= url('/tickets') ?>" enctype="multipart/form-data" class="grid grid-3-1" data-tk-create>
    <?= csrf_field() ?>
    <?php if ($parent): ?><input type="hidden" name="parent_id" value="<?= (int) $parent['id'] ?>"><?php endif; ?>
    <div class="stack">
        <div class="card">
            <div class="card-body form-grid">
                <div class="field span-2">
                    <label for="tk-subject">Θέμα <span class="req">*</span></label>
                    <input class="input<?= invalid('subject') ?>" id="tk-subject" name="subject" value="<?= e(old('subject', '')) ?>" required maxlength="255" autofocus placeholder="Σύντομη περιγραφή του αιτήματος">
                    <?= field_error('subject') ?>
                </div>
                <div class="field">
                    <label for="company_id">Πελάτης<?= $reqCustomer ? ' <span class="req">*</span>' : '' ?></label>
                    <?= lookup_field('company_id', 'companies', old('company_id', $company['id'] ?? null), $company['name'] ?? null, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    <?= field_error('company_id') ?>
                </div>
                <div class="field">
                    <label for="contact_id">Επαφή</label>
                    <?= lookup_field('contact_id', 'contacts', old('contact_id', $contact['id'] ?? null), $contact['name'] ?? null, ['placeholder' => 'Αναζήτηση επαφής…', 'filter' => ['company_id' => '#company_id']]) ?>
                </div>
                <div class="field"<?= $assetCompany ? '' : ' hidden' ?>>
                    <label for="tk-asset">Εξοπλισμός</label>
                    <select class="input" id="tk-asset" name="asset_id" data-tk-assets>
                        <option value="">— Κανένας —</option>
                        <?php foreach ($assetList as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $assetSel === (string) $a['id'] ? 'selected' : '' ?>><?= e(App\Tickets\Assets::label($a)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="tk-req-email">Email αιτούντος</label>
                    <input class="input<?= invalid('requester_email') ?>" id="tk-req-email" type="email" name="requester_email" value="<?= e(old('requester_email', $contact['email'] ?? '')) ?>" maxlength="190" placeholder="Για απαντήσεις μέσω email">
                    <?= field_error('requester_email') ?>
                </div>
                <div class="field">
                    <label for="tk-req-name">Όνομα αιτούντος</label>
                    <input class="input" id="tk-req-name" name="requester_name" value="<?= e(old('requester_name', $contact['name'] ?? '')) ?>" maxlength="190">
                </div>
                <div class="field span-2">
                    <div class="tk-first-kind segmented segmented-sm" role="radiogroup" aria-label="Τύπος πρώτου μηνύματος">
                        <label><input type="radio" name="first_kind" value="customer" <?= old('first_kind', 'customer') !== 'note' ? 'checked' : '' ?>> Περιγραφή πελάτη</label>
                        <label><input type="radio" name="first_kind" value="note" <?= old('first_kind') === 'note' ? 'checked' : '' ?>> Εσωτερική σημείωση</label>
                    </div>
                    <?= partial('tickets/_editor', ['name' => 'body', 'value' => old('body', ''), 'placeholder' => 'Τι ζητά ο πελάτης; Βήματα, μηνύματα σφάλματος, στιγμιότυπα…']) ?>
                    <label class="tk-files-pick btn btn-ghost btn-sm"><?= icon('paperclip', 14) ?> Συνημμένα <input type="file" name="files[]" multiple hidden data-tk-files></label>
                    <ul class="tk-file-list" data-tk-file-list></ul>
                </div>
            </div>
        </div>
        <?php if ($cfRows): ?>
            <div class="card">
                <div class="card-header"><h3>Πρόσθετα στοιχεία</h3></div>
                <div class="card-body"><?= partial('tickets/_custom_fields', ['rows' => $cfRows, 'mode' => 'create']) ?></div>
            </div>
        <?php endif; ?>
    </div>
    <div class="stack">
        <div class="card">
            <div class="card-body form-grid form-grid-1">
                <div class="field">
                    <label for="tk-dept">Τμήμα</label>
                    <select class="input" id="tk-dept" name="department_id"><?= Lists::options('departments', $defDept, false) ?></select>
                </div>
                <div class="field">
                    <label for="tk-type">Τύπος</label>
                    <select class="input" id="tk-type" name="type_id"><?= Lists::options('types', old('type_id', Lists::defaultId('types')), false) ?></select>
                </div>
                <div class="field">
                    <label for="tk-prio">Προτεραιότητα</label>
                    <select class="input" id="tk-prio" name="priority_id"><?= Lists::options('priorities', old('priority_id', Lists::defaultId('priorities')), false) ?></select>
                </div>
                <div class="field">
                    <label for="tk-cat">Κατηγορία<?= $reqCat ? ' <span class="req">*</span>' : '' ?></label>
                    <select class="input<?= invalid('category_id') ?>" id="tk-cat" name="category_id" data-tk-category><?= Lists::options('categories', old('category_id')) ?></select>
                    <?= field_error('category_id') ?>
                </div>
                <div class="field">
                    <label for="tk-assignee">Υπεύθυνος</label>
                    <select class="input" id="tk-assignee" name="assignee_id">
                        <option value="">Αυτόματα / κανένας</option>
                        <?php foreach (tenant_members() as $m): ?>
                            <?php if (can('tickets.assign') || (int) $m['id'] === (int) App\Core\Auth::id()): ?>
                                <option value="<?= (int) $m['id'] ?>" <?= (string) old('assignee_id') === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="tk-channel">Κανάλι</label>
                    <select class="input" id="tk-channel" name="channel">
                        <?php foreach (App\Tickets\Lists::CHANNELS as $k => [$l]): ?>
                            <option value="<?= e($k) ?>" <?= old('channel', 'phone') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="tk-due">Προθεσμία</label>
                    <input class="input" id="tk-due" type="datetime-local" name="due_at" value="<?= e(old('due_at', '')) ?>">
                </div>
                <?php if (can('tickets.confidential')): ?>
                    <label class="check"><input type="checkbox" name="confidential" value="1" <?= old('confidential') ? 'checked' : '' ?>> <?= icon('lock', 13) ?> Εμπιστευτικό</label>
                <?php endif; ?>
            </div>
            <div class="card-footer">
                <button class="btn btn-primary btn-block"><?= icon('check', 16) ?> Δημιουργία ticket</button>
            </div>
        </div>
    </div>
</form>

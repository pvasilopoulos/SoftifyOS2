<?php
/**
 * Ρυθμίσεις τιμολόγησης ανά οργανισμό (προσφορές & τιμολόγια).
 *
 * @var array $s  @var array $vatRates  @var array $units  @var array $methods  @var array $next
 * @var array $usage  @var array $cf  @var array $matrix  @var string $currency
 */
use App\Crm\BillingSettings;

$v = static fn (string $k) => (string) old($k, $s[$k] ?? '');
$chk = static fn (string $k) => (old($k, null) !== null ? old($k) : $s[$k]) === '1' ? 'checked' : '';
$lines = static fn (string $k, array $list) => (string) old($k, implode("\n", $list));
$switchRow = static fn (string $k, string $title, string $help) =>
    '<label class="switch-row"><span><strong>' . e($title) . '</strong><small>' . $help . '</small></span>'
    . '<span class="switch"><input type="checkbox" name="' . e($k) . '" value="1" ' . $chk($k) . '><i></i></span></label>';
$cfCount = count($cf['quote']) + count($cf['invoice']);
?>
<div class="page-header">
    <div>
        <h1>Ρυθμίσεις τιμολόγησης</h1>
        <p class="subtitle">Προσφορές & τιμολόγια: αρίθμηση, προεπιλογές, ΦΠΑ, πληρωμές, κανόνες και δικαιώματα · <span class="scope-pill"><?= icon('building', 12) ?> <?= e(tenant()['name'] ?? '') ?></span></p>
    </div>
    <div class="actions">
        <?php if (can('crm.quotes.view')): ?><a class="btn btn-ghost" href="<?= url('/crm/quotes') ?>"><?= icon('file', 16) ?> Προσφορές</a><?php endif; ?>
        <?php if (can('crm.invoices.view')): ?><a class="btn btn-ghost" href="<?= url('/crm/invoices') ?>"><?= icon('receipt', 16) ?> Τιμολόγια</a><?php endif; ?>
        <?php if (can('org.settings')): ?><a class="btn btn-ghost" href="<?= url('/organization#settings') ?>"><?= icon('briefcase', 16) ?> Στοιχεία εταιρείας</a><?php endif; ?>
    </div>
</div>

<div class="tabs" data-tabs>
    <button data-tab="numbering"><?= icon('list', 15) ?> Αρίθμηση</button>
    <button data-tab="defaults"><?= icon('settings', 15) ?> Προεπιλογές</button>
    <button data-tab="texts"><?= icon('file', 15) ?> Κείμενα</button>
    <button data-tab="vat"><?= icon('filter', 15) ?> ΦΠΑ & μονάδες</button>
    <button data-tab="payments"><?= icon('dollar', 15) ?> Πληρωμές</button>
    <button data-tab="rules"><?= icon('shield', 15) ?> Κανόνες</button>
    <button data-tab="fields"><?= icon('columns', 15) ?> Πεδία <span class="count"><?= $cfCount ?></span></button>
    <button data-tab="permissions"><?= icon('key', 15) ?> Δικαιώματα</button>
</div>

<form method="post" action="<?= url('/crm/billing/settings') ?>" class="bs-form" data-bs-form>
    <?= csrf_field() ?>
    <input type="hidden" name="_tab" value="numbering" data-bs-tab>

    <!-- Αρίθμηση -->
    <div data-panel="numbering" class="grid grid-2">
        <div class="card">
            <div class="card-header"><div><h3>Σειρές αρίθμησης</h3><p class="muted small">Ο αριθμός δίνεται αυτόματα στη δημιουργία και μηδενίζεται κάθε νέο έτος.</p></div></div>
            <div class="card-body form-grid">
                <div class="field"><label for="quote_prefix">Πρόθεμα προσφορών</label><input class="input mono<?= invalid('quote_prefix') ?>" id="quote_prefix" name="quote_prefix" value="<?= e($v('quote_prefix')) ?>" maxlength="20" data-bs-prefix="quote"><?= field_error('quote_prefix') ?></div>
                <div class="field"><label for="invoice_prefix">Πρόθεμα τιμολογίων</label><input class="input mono<?= invalid('invoice_prefix') ?>" id="invoice_prefix" name="invoice_prefix" value="<?= e($v('invoice_prefix')) ?>" maxlength="20" data-bs-prefix="invoice"><?= field_error('invoice_prefix') ?></div>
                <div class="field"><label for="number_padding">Ψηφία αριθμού</label><input class="input<?= invalid('number_padding') ?>" type="number" min="1" max="8" id="number_padding" name="number_padding" value="<?= e($v('number_padding')) ?>" data-bs-pad><?= field_error('number_padding') ?></div>
                <div class="field"><label>Μεταβλητές</label>
                    <div class="bs-tokens">
                        <?php foreach (['{Y}' => 'έτος', '{y}' => 'έτος (2 ψηφία)', '{M}' => 'μήνας'] as $tk => $tl): ?>
                            <button type="button" class="chip-btn" data-bs-token="<?= e($tk) ?>" title="Προσθήκη στο πρόθεμα που επεξεργάζεστε"><code><?= e($tk) ?></code> <?= e($tl) ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Προεπισκόπηση</h3></div>
            <div class="card-body">
                <div class="bs-preview">
                    <div><span class="muted small">Επόμενη προσφορά</span><strong class="mono" data-bs-preview="quote" data-seq="<?= (int) $seq['quote'] ?>"><?= e($next['quote']) ?></strong></div>
                    <div><span class="muted small">Επόμενο τιμολόγιο</span><strong class="mono" data-bs-preview="invoice" data-seq="<?= (int) $seq['invoice'] ?>"><?= e($next['invoice']) ?></strong></div>
                </div>
                <p class="muted small mt-sm">Οι αλλαγές ισχύουν για νέα έγγραφα· οι υπάρχοντες αριθμοί δεν αλλάζουν. Μέχρι τώρα: <?= number_format((int) ($usage['quotes'] ?? 0)) ?> προσφορές, <?= number_format((int) ($usage['invoices'] ?? 0)) ?> τιμολόγια.</p>
            </div>
        </div>
    </div>

    <!-- Προεπιλογές -->
    <div data-panel="defaults" class="grid grid-2" hidden>
        <div class="card">
            <div class="card-header"><h3>Νέα έγγραφα</h3></div>
            <div class="card-body form-grid">
                <div class="field"><label for="default_vat">Προεπιλεγμένος ΦΠΑ</label>
                    <select class="input<?= invalid('default_vat') ?>" id="default_vat" name="default_vat">
                        <?php foreach ($vatRates as $r): ?><option value="<?= e($r) ?>" <?= (float) $v('default_vat') === (float) $r ? 'selected' : '' ?>><?= e(App\Crm\Billing::rateLabel($r)) ?>%</option><?php endforeach; ?>
                    </select>
                    <div class="help">Οι συντελεστές ορίζονται στην καρτέλα «ΦΠΑ & μονάδες».</div>
                </div>
                <div class="field"><label for="default_unit">Προεπιλεγμένη μονάδα</label><input class="input" id="default_unit" name="default_unit" value="<?= e($v('default_unit')) ?>" maxlength="20" list="bs-units"></div>
                <div class="field"><label for="quote_validity_days">Ισχύς προσφοράς</label><div class="input-affix"><input class="input<?= invalid('quote_validity_days') ?>" type="number" min="1" max="365" id="quote_validity_days" name="quote_validity_days" value="<?= e($v('quote_validity_days')) ?>"><span>ημέρες</span></div><?= field_error('quote_validity_days') ?></div>
                <div class="field"><label for="invoice_due_days">Προθεσμία πληρωμής</label><div class="input-affix"><input class="input<?= invalid('invoice_due_days') ?>" type="number" min="0" max="365" id="invoice_due_days" name="invoice_due_days" value="<?= e($v('invoice_due_days')) ?>"><span>ημέρες</span></div><?= field_error('invoice_due_days') ?></div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Εκτύπωση</h3></div>
            <div class="card-body stack">
                <?= $switchRow('print_show_iban', 'IBAN στα έγγραφα', 'Εμφανίζει τον IBAN του οργανισμού στις εκτυπώσιμες προσφορές και τιμολόγια.') ?>
                <p class="muted small">Νόμισμα: <strong><?= e($currency) ?></strong> · τα στοιχεία της εταιρείας (επωνυμία, ΑΦΜ, IBAN) ορίζονται στα <?= can('org.settings') ? '<a href="' . url('/organization#settings') . '">στοιχεία του οργανισμού</a>' : 'στοιχεία του οργανισμού' ?>.</p>
            </div>
        </div>
    </div>

    <!-- Κείμενα -->
    <div data-panel="texts" class="grid grid-2" hidden>
        <div class="card">
            <div class="card-header"><h3><?= icon('file', 16) ?> Προσφορές</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2"><label for="quote_notes">Σημειώσεις προς τον πελάτη</label><textarea class="input" id="quote_notes" name="quote_notes" rows="3" maxlength="3000" placeholder="π.χ. Ευχαριστούμε για το ενδιαφέρον σας…"><?= e($v('quote_notes')) ?></textarea></div>
                <div class="field span-2"><label for="quote_terms">Όροι προσφοράς</label><textarea class="input" id="quote_terms" name="quote_terms" rows="4" maxlength="3000" placeholder="Κενό = κοινοί όροι"><?= e($v('quote_terms')) ?></textarea></div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3><?= icon('receipt', 16) ?> Τιμολόγια</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2"><label for="invoice_notes">Σημειώσεις προς τον πελάτη</label><textarea class="input" id="invoice_notes" name="invoice_notes" rows="3" maxlength="3000" placeholder="π.χ. Παρακαλούμε αναφέρετε τον αριθμό τιμολογίου στην κατάθεση."><?= e($v('invoice_notes')) ?></textarea></div>
                <div class="field span-2"><label for="invoice_terms">Όροι τιμολογίου</label><textarea class="input" id="invoice_terms" name="invoice_terms" rows="4" maxlength="3000" placeholder="Κενό = κοινοί όροι"><?= e($v('invoice_terms')) ?></textarea></div>
            </div>
        </div>
        <div class="card span-2">
            <div class="card-header"><h3>Κοινά</h3></div>
            <div class="card-body form-grid">
                <div class="field span-2"><label for="document_terms">Κοινοί όροι</label><textarea class="input" id="document_terms" name="document_terms" rows="3" maxlength="3000"><?= e($v('document_terms')) ?></textarea><div class="help">Χρησιμοποιούνται όταν ο τύπος εγγράφου δεν έχει δικούς του όρους.</div></div>
                <div class="field span-2"><label for="document_footer">Υποσέλιδο</label><input class="input" id="document_footer" name="document_footer" value="<?= e($v('document_footer')) ?>" maxlength="500"><div class="help">Στο κάτω μέρος κάθε εκτυπώσιμου εγγράφου.</div></div>
            </div>
        </div>
    </div>

    <!-- ΦΠΑ & μονάδες -->
    <div data-panel="vat" class="grid grid-2" hidden>
        <div class="card">
            <div class="card-header"><div><h3>Συντελεστές ΦΠΑ</h3><p class="muted small">Ένας ανά γραμμή (π.χ. 24, 13, 6, 0). Εμφανίζονται στις γραμμές των εγγράφων.</p></div></div>
            <div class="card-body"><textarea class="input mono" name="vat_rates_text" rows="6" data-bs-lines><?= e($lines('vat_rates_text', $vatRates)) ?></textarea></div>
        </div>
        <div class="card">
            <div class="card-header"><div><h3>Μονάδες μέτρησης</h3><p class="muted small">Μία ανά γραμμή· προτείνονται στις γραμμές (επιτρέπεται και ελεύθερο κείμενο).</p></div></div>
            <div class="card-body"><textarea class="input" name="units_text" rows="8" data-bs-lines><?= e($lines('units_text', $units)) ?></textarea></div>
        </div>
        <datalist id="bs-units"><?php foreach ($units as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?></datalist>
    </div>

    <!-- Πληρωμές -->
    <div data-panel="payments" class="grid grid-2" hidden>
        <div class="card">
            <div class="card-header"><div><h3>Τρόποι πληρωμής</h3><p class="muted small">Ένας ανά γραμμή· ο πρώτος είναι η προεπιλογή στην καταχώριση πληρωμής.</p></div></div>
            <div class="card-body"><textarea class="input" name="methods_text" rows="7" data-bs-lines><?= e($lines('methods_text', $methods)) ?></textarea></div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Είσπραξη</h3></div>
            <div class="card-body stack">
                <p class="muted small">Οι πληρωμές καταχωρούνται από όσους έχουν το δικαίωμα <strong>«Καταχώριση πληρωμών»</strong>. Μερική πληρωμή αλλάζει την κατάσταση σε «Μερικώς εξοφλημένο», η πλήρης σε «Εξοφλημένο». Τιμολόγια μετά τη λήξη γίνονται αυτόματα «Εκπρόθεσμα».</p>
            </div>
        </div>
    </div>

    <!-- Κανόνες -->
    <div data-panel="rules" class="grid grid-2" hidden>
        <div class="card">
            <div class="card-header"><h3>Κανόνες εγγράφων</h3></div>
            <div class="card-body stack">
                <?= $switchRow('require_company', 'Υποχρεωτικός πελάτης', 'Δεν αποθηκεύεται προσφορά ή τιμολόγιο χωρίς πελάτη.') ?>
                <?= $switchRow('invoice_issue_requires_items', 'Έκδοση μόνο με θετικό σύνολο', 'Τιμολόγιο με μηδενικό σύνολο δεν εκδίδεται.') ?>
                <div class="field">
                    <label for="max_discount_pct">Μέγιστη έκπτωση γραμμής</label>
                    <div class="input-affix"><input class="input<?= invalid('max_discount_pct') ?>" id="max_discount_pct" name="max_discount_pct" inputmode="decimal" value="<?= e($v('max_discount_pct')) ?>"><span>%</span></div>
                    <div class="help">0 = χωρίς όριο. Όσοι έχουν το δικαίωμα «Έκπτωση πάνω από το όριο» εξαιρούνται.</div>
                    <?= field_error('max_discount_pct') ?>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Προσφορές</h3></div>
            <div class="card-body stack">
                <?= $switchRow('quote_auto_expire', 'Αυτόματη λήξη', 'Απεσταλμένες προσφορές μετά την ημερομηνία ισχύος γίνονται «Ληγμένες».') ?>
                <?= $switchRow('quote_edit_sent', 'Επεξεργασία απεσταλμένων', 'Επιτρέπει αλλαγές σε απεσταλμένη προσφορά (επιστρέφει σε «Πρόχειρη»).') ?>
                <?= $switchRow('quote_win_deal_default', 'Κέρδος ευκαιρίας με την αποδοχή', 'Προεπιλογή: η αποδοχή προσφοράς σημειώνει τη συνδεδεμένη ευκαιρία ως κερδισμένη.') ?>
            </div>
        </div>
    </div>

    <!-- Πεδία -->
    <div data-panel="fields" class="grid grid-2" hidden>
        <?php foreach (['quote' => ['file', 'Προσφορές'], 'invoice' => ['receipt', 'Τιμολόγια']] as $ent => [$ic, $lbl]): ?>
            <div class="card">
                <div class="card-header"><h3><?= icon($ic, 16) ?> Δικά σας πεδία · <?= e($lbl) ?></h3><span class="count"><?= count($cf[$ent]) ?></span></div>
                <?php if ($cf[$ent]): ?>
                    <ul class="bs-fields">
                        <?php foreach ($cf[$ent] as $f): ?>
                            <li class="<?= $f['active'] ? '' : 'is-muted' ?>"><strong><?= e($f['label']) ?></strong> <code class="small"><?= e($f['field_key']) ?></code> <span class="badge badge-muted"><?= e(App\Crm\CustomFields::TYPES[$f['type']] ?? $f['type']) ?></span><?= (int) $f['required'] ? ' <span class="badge badge-warning">υποχρεωτικό</span>' : '' ?><?= $f['active'] ? '' : ' <span class="badge badge-muted">ανενεργό</span>' ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="card-body"><p class="muted small">Δεν υπάρχουν πεδία. Προσθέστε π.χ. «Αριθμός παραγγελίας πελάτη», «Τόπος παράδοσης».</p></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <div class="card span-2"><div class="card-body bs-note">
            <?= icon('info', 16) ?>
            <span>Τα πεδία εμφανίζονται στη φόρμα και στη σελίδα κάθε εγγράφου και μπορούν να γίνουν στήλες στις λίστες. Η διαχείρισή τους γίνεται μαζί με τα υπόλοιπα πεδία του CRM.</span>
            <?php if (can('crm.customize')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/settings#fields') ?>"><?= icon('plus', 14) ?> Διαχείριση πεδίων</a><?php endif; ?>
        </div></div>
    </div>

    <!-- Δικαιώματα -->
    <div data-panel="permissions" hidden>
        <div class="card">
            <div class="card-header">
                <div><h3>Δικαιώματα ανά ρόλο οργανισμού</h3><p class="muted small">Τι μπορεί να κάνει κάθε ρόλος σε προσφορές και τιμολόγια (με κληρονομιά ρόλων και wildcards). Οι ρόλοι είναι κοινοί για όλη την πλατφόρμα.</p></div>
                <?php if (can('permissions.view')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/permissions') ?>"><?= icon('key', 14) ?> Πίνακας δικαιωμάτων</a><?php endif; ?>
            </div>
            <div class="table-wrap">
                <table class="table bs-matrix" data-no-cards>
                    <thead><tr><th>Δικαίωμα</th><?php foreach ($matrix['roles'] as $r): ?><th class="text-center"><?= can('roles.view') ? '<a href="' . url('/roles/' . (int) $r['id']) . '">' : '' ?><span class="badge" style="--c:<?= e($r['color'] ?: '#64748b') ?>"><?= e($r['label']) ?></span><?= can('roles.view') ? '</a>' : '' ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($matrix['groups'] as $g => $perms): ?>
                        <tr class="group-row"><td colspan="<?= 1 + count($matrix['roles']) ?>"><?= e($g) ?></td></tr>
                        <?php foreach ($perms as $p => $byRole): $pl = $matrix['labels'][$p] ?? null; ?>
                            <tr>
                                <td><strong><?= e($pl['label'] ?? $p) ?></strong><div class="small muted"><code><?= e($p) ?></code><?= !empty($pl['description']) ? ' · ' . e($pl['description']) : '' ?></div></td>
                                <?php foreach ($matrix['roles'] as $r): $has = $byRole[(int) $r['id']]; ?>
                                    <td class="text-center"><?= $has ? '<span class="bs-yes" title="Ναι">' . icon('check', 14) . '</span>' : '<span class="bs-no" title="Όχι">—</span>' ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="bs-actions" data-bs-actions>
        <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση ρυθμίσεων</button>
    </div>
</form>

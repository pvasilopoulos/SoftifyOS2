<?php
/**
 * @var string $type @var string $base @var string $perm @var array $d @var array $items @var array $breakdown
 * @var ?array $company @var ?array $contact @var ?array $deal @var ?array $owner @var ?array $source @var array $derived
 * @var array $payments @var array $org @var ?array $tenantRow @var array $history
 */
use App\Crm\Billing;

$isQuote = $type === 'quote';
$cur = $d['currency'];
$m = static fn ($v) => money($v, $cur);
$st = $d['status'];
$statusLabel = document_statuses($type)[$st][0] ?? $st;
$canEdit = can("{$perm}.edit");
$editable = $canEditDoc ?? ($st === 'draft' || ($isQuote && $st === 'sent'));
// Δικαιώματα ανά ενέργεια (ρυθμίσεις & δικαιώματα τιμολόγησης)
$canSend = $isQuote && can('crm.quotes.send');
$canApprove = $isQuote && can('crm.quotes.approve');
$canConvert = $isQuote && can('crm.quotes.convert') && can('crm.invoices.create');
$canIssue = !$isQuote && can('crm.invoices.issue');
$canPay = !$isQuote && can('crm.invoices.payments');
$canCancel = !$isQuote && can('crm.invoices.cancel');
$methods ??= App\Crm\BillingSettings::paymentMethods();
$balance = Billing::balance($d['total'], $d['amount_paid']);
$netTotal = Billing::fromCents(Billing::cents($d['subtotal']) - Billing::cents($d['discount_total']));
$hasDiscount = Billing::cents($d['discount_total']) > 0;
$paidPct = (float) $d['total'] > 0 ? min(100, round((float) $d['amount_paid'] / (float) $d['total'] * 100)) : 0;
$contactName = $contact ? trim($contact['first_name'] . ' ' . $contact['last_name']) : '';
$canWinDeal = $isQuote && $deal && $deal['status'] === 'open' && can('crm.deals.edit');
$watermark = match (true) {
    $st === 'draft'     => 'ΠΡΟΧΕΙΡΟ',
    $st === 'cancelled' => 'ΑΚΥΡΩΜΕΝΟ',
    $st === 'paid'      => 'ΕΞΟΦΛΗΘΗΚΕ',
    $st === 'rejected'  => 'ΑΠΟΡΡΙΦΘΗΚΕ',
    default             => null,
};
$qty = static function ($n): string {
    $s = number_format((float) $n, 3, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
};
$dateGr = static fn (?string $x) => $x ? format_date($x, 'd/m/Y') : '—';
$orgInitial = mb_strtoupper(mb_substr($org['company_name'] ?: 'S', 0, 1));
// Υπογραφές (κοινός μηχανισμός για κάθε τύπο παραστατικού)
$sigAll = App\Crm\Signatures::forEntity('document', (int) $d['id'], true);
$sigActive = array_values(array_filter($sigAll, static fn ($s) => $s['voided_at'] === null));
$sigHash = App\Crm\Signatures::documentHash($d);
$sigLast = static function (string $role) use ($sigActive): ?array { $r = null; foreach ($sigActive as $s) { if ($s['role'] === $role) { $r = $s; } } return $r; };
$overdueDays = (!$isQuote && $st === 'overdue' && $d['due_date']) ? (int) floor((strtotime(date('Y-m-d')) - strtotime($d['due_date'])) / 86400) : 0;
?>
<?= partial('crm/record_layouts/_boot', ['entity' => $type, 'row' => $d]) ?>
<div class="page-header no-print">
    <div>
        <a class="back-link" href="<?= url($base) ?>"><?= icon('back', 14) ?> <?= $isQuote ? 'Προσφορές' : 'Τιμολόγια' ?></a>
        <h1 class="doc-heading"><span class="mono"><?= e($d['number']) ?></span> <?= document_status_badge($type, $st) ?></h1>
        <?php if ($d['title']): ?><p class="subtitle"><?= e($d['title']) ?></p><?php endif; ?>
    </div>
    <div class="actions">
        <button type="button" class="btn btn-ghost" data-print><?= icon('printer', 16) ?> Εκτύπωση / PDF</button>
        <?php if ($canEdit && $editable): ?>
            <a class="btn btn-ghost" href="<?= url("{$base}/{$d['id']}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
        <?php endif; ?>
        <?php if (can("{$perm}.create") || (can("{$perm}.delete") && $st === 'draft')): ?>
            <div class="dropdown" data-dropdown>
                <button class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 16) ?></button>
                <div class="dropdown-menu dropdown-right">
                    <?php if (can("{$perm}.create")): ?>
                        <form method="post" action="<?= url("{$base}/{$d['id']}/duplicate") ?>">
                            <?= csrf_field() ?>
                            <button><?= icon('copy', 16) ?> Δημιουργία αντιγράφου</button>
                        </form>
                    <?php endif; ?>
                    <?php if (can("{$perm}.delete") && $st === 'draft'): ?>
                        <hr>
                        <form method="post" action="<?= url("{$base}/{$d['id']}/delete") ?>">
                            <?= csrf_field() ?>
                            <button class="danger" data-confirm="Διαγραφή του εγγράφου <?= e($d['number']) ?>;"><?= icon('trash', 16) ?> Διαγραφή</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($overdueDays > 0): ?>
    <div class="alert alert-danger no-print doc-alert"><?= icon('alert', 16) ?> Το τιμολόγιο είναι ληξιπρόθεσμο εδώ και <strong><?= $overdueDays ?></strong> <?= $overdueDays === 1 ? 'ημέρα' : 'ημέρες' ?> · υπόλοιπο <strong><?= e($m($balance)) ?></strong>.</div>
<?php elseif ($isQuote && $st === 'sent' && $d['due_date'] && $d['due_date'] < date('Y-m-d')): ?>
    <div class="alert alert-warning no-print doc-alert"><?= icon('clock', 16) ?> Η ισχύς της προσφοράς έληξε στις <?= e($dateGr($d['due_date'])) ?>.</div>
<?php endif; ?>

<div class="doc-layout">
    <!-- ============================================================ Έγγραφο Α4 -->
    <div class="doc-paper-wrap">
        <article class="doc-paper" id="doc-paper">
            <?php if ($watermark): ?><div class="doc-watermark doc-wm-<?= e($st) ?>"><?= e($watermark) ?></div><?php endif; ?>

            <header class="doc-head">
                <div class="doc-org">
                    <?php if ($__docLogo = App\Core\Branding::logoUrl()): ?><div class="doc-logo has-img"><img src="<?= e($__docLogo) ?>" alt=""></div><?php else: ?><div class="doc-logo" style="--c:<?= e($tenantRow['color'] ?? '#6366f1') ?>"><?= e($orgInitial) ?></div><?php endif; ?>
                    <div>
                        <h2><?= e($org['company_name']) ?></h2>
                        <?php if ($org['company_address']): ?><div><?= nl2br(e($org['company_address'])) ?></div><?php endif; ?>
                        <?php if ($org['company_vat'] || $org['company_tax_office']): ?>
                            <div><?= $org['company_vat'] ? 'ΑΦΜ: ' . e($org['company_vat']) : '' ?><?= $org['company_vat'] && $org['company_tax_office'] ? ' · ' : '' ?><?= $org['company_tax_office'] ? 'ΔΟΥ: ' . e($org['company_tax_office']) : '' ?></div>
                        <?php endif; ?>
                        <div class="doc-contacts">
                            <?php if ($org['company_phone']): ?><span>Τ: <?= e($org['company_phone']) ?></span><?php endif; ?>
                            <?php if ($org['company_email']): ?><span><?= e($org['company_email']) ?></span><?php endif; ?>
                            <?php if ($org['company_website']): ?><span><?= e($org['company_website']) ?></span><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="doc-meta">
                    <div class="doc-kind"><?= $isQuote ? 'ΠΡΟΣΦΟΡΑ' : 'ΤΙΜΟΛΟΓΙΟ' ?></div>
                    <table>
                        <tr><th>Αριθμός</th><td class="mono"><strong><?= e($d['number']) ?></strong></td></tr>
                        <tr><th>Ημερομηνία</th><td><?= e($dateGr($d['issue_date'])) ?></td></tr>
                        <?php if ($d['due_date']): ?><tr><th><?= $isQuote ? 'Ισχύει έως' : 'Λήξη πληρωμής' ?></th><td><?= e($dateGr($d['due_date'])) ?></td></tr><?php endif; ?>
                        <tr><th>Νόμισμα</th><td><?= e($cur) ?></td></tr>
                    </table>
                </div>
            </header>

            <section class="doc-parties">
                <div class="doc-client">
                    <h4><?= $isQuote ? 'Προς' : 'Στοιχεία πελάτη' ?></h4>
                    <?php if ($company): ?>
                        <strong><?= e($company['name']) ?></strong>
                        <?php if ($company['address'] || $company['city']): ?>
                            <div><?= e(trim(($company['address'] ?? '') . ($company['city'] ? ', ' . ($company['postal_code'] ? $company['postal_code'] . ' ' : '') . $company['city'] : ''), ', ')) ?></div>
                        <?php endif; ?>
                        <?php if ($company['vat_number'] || $company['tax_office']): ?>
                            <div><?= $company['vat_number'] ? 'ΑΦΜ: ' . e($company['vat_number']) : '' ?><?= $company['vat_number'] && $company['tax_office'] ? ' · ' : '' ?><?= $company['tax_office'] ? 'ΔΟΥ: ' . e($company['tax_office']) : '' ?></div>
                        <?php endif; ?>
                        <?php if (!empty($branch)): ?>
                            <div class="doc-branch">Υποκατάστημα: <strong><?= e($branch['name']) ?></strong><?= $branch['code'] ? ' (' . e($branch['code']) . ')' : '' ?><?php $ba = trim(($branch['address'] ?? '') . ($branch['city'] ? ', ' . ($branch['postal_code'] ? $branch['postal_code'] . ' ' : '') . $branch['city'] : ''), ', '); ?><?= $ba !== '' ? ' — ' . e($ba) : '' ?></div>
                        <?php endif; ?>
                        <?php if ($contactName): ?><div class="doc-attn">Υπόψη: <?= e($contactName) ?><?= $contact['job_title'] ? ', ' . e($contact['job_title']) : '' ?></div><?php endif; ?>
                        <?php $em = $contact['email'] ?? $company['email']; $ph = ($contact['phone'] ?? null) ?: ($contact['mobile'] ?? null) ?: $company['phone']; ?>
                        <?php if ($em || $ph): ?><div class="doc-contacts"><?php if ($em): ?><span><?= e($em) ?></span><?php endif; ?><?php if ($ph): ?><span><?= e($ph) ?></span><?php endif; ?></div><?php endif; ?>
                    <?php elseif ($contact): ?>
                        <strong><?= e($contactName) ?></strong>
                        <?php if ($contact['address'] || $contact['city']): ?><div><?= e(trim(($contact['address'] ?? '') . ($contact['city'] ? ', ' . $contact['city'] : ''), ', ')) ?></div><?php endif; ?>
                        <div class="doc-contacts"><?php if ($contact['email']): ?><span><?= e($contact['email']) ?></span><?php endif; ?><?php if ($contact['phone'] || $contact['mobile']): ?><span><?= e($contact['mobile'] ?: $contact['phone']) ?></span><?php endif; ?></div>
                    <?php else: ?>
                        <span class="doc-muted">Δεν έχει οριστεί πελάτης</span>
                    <?php endif; ?>
                </div>
                <?php if ($d['title']): ?>
                    <div class="doc-subject">
                        <h4>Θέμα</h4>
                        <strong><?= e($d['title']) ?></strong>
                    </div>
                <?php endif; ?>
            </section>

            <table class="doc-items">
                <thead>
                <tr>
                    <th class="c-n">#</th>
                    <th>Περιγραφή</th>
                    <th class="r">Ποσότητα</th>
                    <th class="r">Τιμή μον.</th>
                    <?php if ($hasDiscount): ?><th class="r">Έκπτ.</th><?php endif; ?>
                    <th class="r">ΦΠΑ</th>
                    <th class="r">Αξία</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $i => $it): ?>
                    <tr>
                        <td class="c-n"><?= $i + 1 ?></td>
                        <td class="c-desc">
                            <?= nl2br(e($it['description'])) ?>
                            <?php if ($it['product_sku']): ?><small class="doc-muted mono"><?= e($it['product_sku']) ?></small><?php endif; ?>
                        </td>
                        <td class="r nowrap"><?= e($qty($it['quantity'])) ?> <?= e($it['unit'] ?? '') ?></td>
                        <td class="r nowrap"><?= e($m($it['unit_price'])) ?></td>
                        <?php if ($hasDiscount): ?><td class="r nowrap"><?= (float) $it['discount_pct'] > 0 ? e(Billing::rateLabel($it['discount_pct'])) . '%' : '—' ?></td><?php endif; ?>
                        <td class="r nowrap"><?= e(Billing::rateLabel($it['vat_rate'])) ?>%</td>
                        <td class="r nowrap"><strong><?= e($m($it['line_net'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$items): ?><tr><td colspan="7" class="doc-muted">Χωρίς γραμμές.</td></tr><?php endif; ?>
                </tbody>
            </table>

            <section class="doc-summary-row">
                <div class="doc-vat">
                    <?php if ($breakdown): ?>
                        <h4>Ανάλυση ΦΠΑ</h4>
                        <table>
                            <thead><tr><th>Συντελεστής</th><th class="r">Καθαρή αξία</th><th class="r">ΦΠΑ</th></tr></thead>
                            <tbody>
                            <?php foreach ($breakdown as $b): ?>
                                <tr><td><?= e(Billing::rateLabel($b['rate'])) ?>%</td><td class="r"><?= e($m($b['net'])) ?></td><td class="r"><?= e($m($b['vat'])) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
                <table class="doc-totals-table">
                    <tr><th>Υποσύνολο</th><td><?= e($m($d['subtotal'])) ?></td></tr>
                    <?php if ($hasDiscount): ?>
                        <tr><th>Έκπτωση</th><td>−<?= e($m($d['discount_total'])) ?></td></tr>
                        <tr><th>Καθαρή αξία</th><td><?= e($m($netTotal)) ?></td></tr>
                    <?php endif; ?>
                    <tr><th>ΦΠΑ</th><td><?= e($m($d['vat_total'])) ?></td></tr>
                    <tr class="grand"><th>Σύνολο</th><td><?= e($m($d['total'])) ?></td></tr>
                    <?php if (!$isQuote && !in_array($st, ['draft', 'cancelled'], true)): ?>
                        <tr><th>Εξοφλήθηκε</th><td><?= e($m($d['amount_paid'])) ?></td></tr>
                        <tr class="balance"><th>Υπόλοιπο</th><td><?= e($m($balance)) ?></td></tr>
                    <?php endif; ?>
                </table>
            </section>

            <?php if ($d['notes']): ?>
                <section class="doc-block"><h4>Σημειώσεις</h4><div><?= nl2br(e($d['notes'])) ?></div></section>
            <?php endif; ?>
            <?php if ($d['terms']): ?>
                <section class="doc-block"><h4>Όροι</h4><div><?= nl2br(e($d['terms'])) ?></div></section>
            <?php endif; ?>
            <?php if ($org['company_iban'] && ($showIban ?? true)): ?>
                <section class="doc-block doc-bank"><h4>Τραπεζικός λογαριασμός</h4><div class="mono"><?= e($org['company_iban']) ?></div>
                    <?php if (!$isQuote): ?><small class="doc-muted">Αιτιολογία κατάθεσης: <?= e($d['number']) ?></small><?php endif; ?></section>
            <?php endif; ?>
            <?php if ($isQuote || $sigActive): ?>
                <?php $sigBoxes = [['issuer', 'Για την ' . $org['company_name']], ['customer', $isQuote ? 'Αποδοχή πελάτη (υπογραφή / σφραγίδα)' : 'Ο πελάτης (υπογραφή / σφραγίδα)']];
                if ($sigLast('witness')) { $sigBoxes[] = ['witness', 'Παραλαβή']; } ?>
                <section class="doc-sign<?= count($sigBoxes) > 2 ? ' doc-sign-3' : '' ?>">
                    <?php foreach ($sigBoxes as [$sRole, $sLabel]): $sg = $sigLast($sRole); ?>
                        <div class="<?= $sg ? 'is-signed' : '' ?>">
                            <?php if ($sg): ?>
                                <img class="doc-sign-img" src="<?= url('/crm/signatures/' . (int) $sg['id'] . '/image') ?>" alt="Υπογραφή: <?= e($sg['signer_name']) ?>">
                                <span class="doc-sign-who"><strong><?= e($sg['signer_name']) ?></strong><?= $sg['signer_title'] ? ', ' . e($sg['signer_title']) : '' ?> · <?= e(format_date($sg['signed_at'], 'd/m/Y H:i')) ?></span>
                            <?php endif; ?>
                            <span><?= e($sLabel) ?></span>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if ($org['document_footer']): ?>
                <footer class="doc-foot"><?= nl2br(e($org['document_footer'])) ?></footer>
            <?php endif; ?>
        </article>
    </div>

    <!-- ============================================================ Πλαϊνό panel -->
    <aside class="doc-side no-print" data-rl-zone="side" data-rl-zone-label="Πλαϊνή στήλη">
        <div class="card doc-status-card">
            <div class="card-body">
                <div class="doc-status-top">
                    <span class="muted small">Κατάσταση</span>
                    <?= document_status_badge($type, $st) ?>
                </div>
                <div class="doc-big money"><?= e($m($d['total'])) ?></div>
                <?php if (!$isQuote && !in_array($st, ['draft', 'cancelled'], true)): ?>
                    <div class="progress mt-sm" style="--c:var(--success)"><span style="width:<?= (int) $paidPct ?>%"></span></div>
                    <div class="doc-paid-line small">
                        <span>Εξοφλήθηκε <strong class="money"><?= e($m($d['amount_paid'])) ?></strong></span>
                        <span>Υπόλοιπο <strong class="money <?= $st === 'overdue' ? 'text-danger' : '' ?>"><?= e($m($balance)) ?></strong></span>
                    </div>
                <?php endif; ?>

                <?php if ($canSend || $canApprove || $canConvert || $canIssue || $canPay || $canCancel): ?>
                    <div class="doc-actions">
                        <?php if ($isQuote): ?>
                            <?php if ($canSend && $st === 'draft'): ?>
                                <form method="post" action="<?= url("{$base}/{$d['id']}/status") ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="send">
                                    <button class="btn btn-primary btn-block"><?= icon('send', 16) ?> Σήμανση ως απεσταλμένη</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canApprove && in_array($st, ['draft', 'sent', 'expired'], true)): ?>
                                <div class="doc-actions-row">
                                    <button type="button" class="btn btn-success-soft" data-modal-open="#accept-modal"><?= icon('check', 16) ?> Αποδοχή</button>
                                    <form method="post" action="<?= url("{$base}/{$d['id']}/status") ?>">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="reject">
                                        <button class="btn btn-danger-soft" data-confirm="Σήμανση της προσφοράς <?= e($d['number']) ?> ως απορριφθείσας;"><?= icon('x', 16) ?> Απόρριψη</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                            <?php if ($canConvert && in_array($st, ['sent', 'accepted'], true)): ?>
                                <form method="post" action="<?= url("/crm/quotes/{$d['id']}/convert") ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn <?= $st === 'accepted' ? 'btn-primary' : 'btn-ghost' ?> btn-block" data-confirm="Δημιουργία πρόχειρου τιμολογίου από την προσφορά <?= e($d['number']) ?>;"><?= icon('receipt', 16) ?> Μετατροπή σε τιμολόγιο</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canSend && in_array($st, ['sent', 'accepted', 'rejected', 'expired'], true)): ?>
                                <form method="post" action="<?= url("{$base}/{$d['id']}/status") ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="draft">
                                    <button class="btn btn-ghost btn-block btn-sm" data-confirm="Επαναφορά της προσφοράς σε «Πρόχειρη»;"><?= icon('refresh', 14) ?> Επαναφορά σε πρόχειρη</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if ($canIssue && $st === 'draft'): ?>
                                <form method="post" action="<?= url("{$base}/{$d['id']}/status") ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="issue">
                                    <button class="btn btn-primary btn-block" data-confirm="Έκδοση του τιμολογίου <?= e($d['number']) ?>; Μετά την έκδοση δεν επιτρέπεται επεξεργασία."><?= icon('send', 16) ?> Έκδοση τιμολογίου</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($canPay && in_array($st, ['issued', 'partially_paid', 'overdue'], true)): ?>
                                <button type="button" class="btn btn-primary btn-block" data-modal-open="#payment-modal"><?= icon('dollar', 16) ?> Καταχώριση πληρωμής</button>
                            <?php endif; ?>
                            <?php if ($canCancel && in_array($st, ['issued', 'overdue'], true)): ?>
                                <form method="post" action="<?= url("{$base}/{$d['id']}/status") ?>">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
                                    <button class="btn btn-ghost btn-block btn-sm text-danger" data-confirm="Ακύρωση του τιμολογίου <?= e($d['number']) ?>; Η ενέργεια δεν αναιρείται."><?= icon('x', 14) ?> Ακύρωση τιμολογίου</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?= partial('crm/signatures/_card', [
            'entity' => 'document', 'row' => $d, 'signatures' => $sigAll, 'currentHash' => $sigHash,
            'acceptUrl' => $canApprove && in_array($st, ['draft', 'sent', 'expired'], true) ? url("{$base}/{$d['id']}/status") : null,
            'defaults' => [
                'customer' => ['name' => $contactName, 'title' => (string) ($contact['job_title'] ?? ''), 'email' => (string) (($contact['email'] ?? '') ?: ($company['email'] ?? ''))],
                'issuer'   => ['name' => (string) (auth()['name'] ?? ''), 'title' => '', 'email' => ''],
                'witness'  => ['name' => '', 'title' => '', 'email' => ''],
            ],
        ]) ?>

        <div class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body">
                <dl class="kv kv-compact">
                    <dt>Πελάτης</dt><dd><?= $company ? '<a href="' . url("/crm/companies/{$company['id']}") . '">' . e($company['name']) . '</a>' : '<span class="muted">—</span>' ?></dd>
                    <dt>Υποκατάστημα</dt><dd><?= !empty($branch) ? '<a href="' . url("/crm/branches/{$branch['id']}") . '">' . e($branch['name']) . '</a>' . ($branch['trade_name'] ? ' <span class="muted">«' . e($branch['trade_name']) . '»</span>' : '') : '<span class="muted">—</span>' ?></dd>
                    <dt>Επαφή</dt><dd><?= $contact ? '<a href="' . url("/crm/contacts/{$contact['id']}") . '">' . e($contactName) . '</a>' : '<span class="muted">—</span>' ?></dd>
                    <dt>Ευκαιρία</dt><dd><?php if ($deal): ?><a href="<?= url("/crm/deals/{$deal['id']}") ?>"><?= e($deal['title']) ?></a><br><?= color_badge($deal['stage_name'], $deal['stage_color']) ?><?php else: ?><span class="muted">—</span><?php endif; ?></dd>
                    <dt>Υπεύθυνος</dt><dd><?= $owner ? '<span class="owner-chip">' . avatar($owner, 'avatar-xs') . e($owner['name']) . '</span>' : '<span class="muted">—</span>' ?></dd>
                    <?php if ($d['sent_at']): ?><dt><?= $isQuote ? 'Εστάλη' : 'Εκδόθηκε' ?></dt><dd><?= e(format_date($d['sent_at'])) ?></dd><?php endif; ?>
                    <?php if ($d['paid_at']): ?><dt>Εξοφλήθηκε</dt><dd><?= e(format_date($d['paid_at'], 'd/m/Y')) ?></dd><?php endif; ?>
                    <?php foreach ($cfFields ?? [] as $cf): ?>
                        <dt><?= e($cf['label']) ?></dt><dd><?= App\Crm\CustomFields::display($cf, $cfValues[$cf['field_key']] ?? null) ?></dd>
                    <?php endforeach; ?>
                    <dt>Δημιουργία</dt><dd><?= e(format_date($d['created_at'])) ?></dd>
                    <?php if ($source && can('crm.quotes.view')): ?>
                        <dt>Από προσφορά</dt><dd><a class="mono" href="<?= url("/crm/quotes/{$source['id']}") ?>"><?= e($source['number']) ?></a> <?= document_status_badge('quote', $source['status']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <?php if ($derived && can('crm.invoices.view')): ?>
            <div class="card">
                <div class="card-header"><h3><?= icon('receipt', 16) ?> Τιμολόγια από την προσφορά</h3></div>
                <ul class="doc-links">
                    <?php foreach ($derived as $x): ?>
                        <li><a class="mono" href="<?= url("/crm/invoices/{$x['id']}") ?>"><?= e($x['number']) ?></a> <?= document_status_badge('invoice', $x['status']) ?> <span class="money"><?= e(money($x['total'], $x['currency'])) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!$isQuote): ?>
            <div class="card">
                <div class="card-header"><h3><?= icon('dollar', 16) ?> Πληρωμές</h3><span class="count"><?= count($payments) ?></span></div>
                <?php if ($payments): ?>
                    <ul class="payment-list">
                        <?php foreach ($payments as $p): $pm = json_decode((string) $p['meta'], true) ?: []; ?>
                            <li>
                                <span class="pay-icon"><?= icon('check', 14) ?></span>
                                <div>
                                    <strong class="money"><?= e($m($pm['amount'] ?? 0)) ?></strong>
                                    <small class="muted"><?= e($dateGr($pm['paid_on'] ?? null)) ?><?= !empty($pm['method']) ? ' · ' . e($pm['method']) : '' ?> · <?= e($p['user_name'] ?? 'Σύστημα') ?></small>
                                    <?php if (!empty($pm['note'])): ?><small><?= e($pm['note']) ?></small><?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="empty small"><p class="muted"><?= $st === 'draft' ? 'Οι πληρωμές καταχωρούνται μετά την έκδοση.' : 'Δεν έχουν καταχωρηθεί πληρωμές.' ?></p></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (can('files.view')): ?>
            <div class="card fb-card fb-compact no-print" id="files">
                <div class="card-header"><h3><?= icon('paperclip', 16) ?> Αρχεία</h3></div>
                <?= partial('files/_browser', ['type' => $type, 'id' => (int) $d['id']]) ?>
            </div>
        <?php endif; ?>

        <?= partial('crm/partials/history', ['history' => $history]) ?>
    </aside>
</div>

<?php if ($canApprove && in_array($st, ['draft', 'sent', 'expired'], true)): ?>
    <div class="modal" id="accept-modal" hidden>
        <form class="modal-box modal-form" method="post" action="<?= url("{$base}/{$d['id']}/status") ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="accept">
            <h3><?= icon('check', 18) ?> Αποδοχή προσφοράς</h3>
            <p>Η προσφορά <strong class="mono"><?= e($d['number']) ?></strong> αξίας <strong><?= e($m($d['total'])) ?></strong> θα σημειωθεί ως αποδεκτή.</p>
            <?php if ($canWinDeal): ?>
                <label class="switch-row deal-win-row">
                    <span>Σήμανση της ευκαιρίας ως κερδισμένης<small><?= e($deal['title']) ?> · <?= e($deal['stage_name']) ?></small></span>
                    <span class="switch"><input type="checkbox" name="mark_deal_won" value="1" <?= ($winDefault ?? true) ? 'checked' : '' ?>><i></i></span>
                </label>
            <?php endif; ?>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
                <button class="btn btn-primary"><?= icon('check', 16) ?> Αποδοχή</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php if ($canPay && in_array($st, ['issued', 'partially_paid', 'overdue'], true)): ?>
    <div class="modal" id="payment-modal" hidden <?= isset($_GET['payment']) ? 'data-auto-open="#payment-modal"' : '' ?>>
        <form class="modal-box modal-form" method="post" action="<?= url("{$base}/{$d['id']}/payment") ?>">
            <?= csrf_field() ?>
            <h3><?= icon('dollar', 18) ?> Καταχώριση πληρωμής</h3>
            <p class="muted small">Υπόλοιπο προς είσπραξη: <strong class="money"><?= e($m($balance)) ?></strong></p>
            <div class="field">
                <label for="pay-amount">Ποσό <span class="req">*</span></label>
                <div class="input-affix">
                    <input class="input text-right<?= invalid('amount') ?>" id="pay-amount" name="amount" inputmode="decimal" required data-money
                           value="<?= e(old('amount', number_format((float) $balance, 2, ',', ''))) ?>" data-max="<?= e($balance) ?>">
                    <span><?= e($cur) ?></span>
                </div>
                <?= field_error('amount') ?>
                <div class="quick-days">
                    <button type="button" class="chip-btn" data-pay-fill="<?= e(number_format((float) $balance, 2, ',', '')) ?>">Ολόκληρο</button>
                    <button type="button" class="chip-btn" data-pay-fill="<?= e(number_format((float) Billing::fromCents(intdiv(Billing::cents($balance), 2)), 2, ',', '')) ?>">50%</button>
                </div>
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="pay-date">Ημερομηνία <span class="req">*</span></label>
                    <input class="input<?= invalid('paid_on') ?>" type="date" id="pay-date" name="paid_on" value="<?= e(old('paid_on', date('Y-m-d'))) ?>" max="<?= date('Y-m-d') ?>" required>
                    <?= field_error('paid_on') ?>
                </div>
                <div class="field">
                    <label for="pay-method">Τρόπος</label>
                    <select class="input" id="pay-method" name="method">
                        <?php foreach ($methods as $pmx): ?>
                            <option <?= old('method') === $pmx ? 'selected' : '' ?>><?= e($pmx) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="pay-note">Σημείωση</label>
                <input class="input" id="pay-note" name="note" maxlength="255" value="<?= e(old('note')) ?>" placeholder="π.χ. αρ. συναλλαγής">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" data-modal-close>Άκυρο</button>
                <button class="btn btn-primary"><?= icon('check', 16) ?> Καταχώριση</button>
            </div>
        </form>
    </div>
<?php endif; ?>

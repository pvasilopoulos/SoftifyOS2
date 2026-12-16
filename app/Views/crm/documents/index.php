<?php
/** @var string $type @var string $base @var string $perm @var array $page @var array $counts @var array $summary @var string $scopeLabel */
use App\Crm\ListViews;

$isQuote = $type === 'quote';
$f = static fn (string $k) => ListViews::showFilter($lv, $k);
$status = $f('status') ? (string) ($_GET['status'] ?? '') : '';
$perPage = (int) ($page['perPage'] ?? 25);
$statuses = document_statuses($type);
$filtersActive = array_filter(array_intersect_key($_GET, array_flip(['q', 'owner', 'from', 'to', 'company'])), static fn ($v) => $v !== '');
$cur = tenant_setting('currency', 'EUR');
$today = date('Y-m-d');
?>
<div class="page-header">
    <div>
        <h1><?= $isQuote ? 'Προσφορές' : 'Τιμολόγια' ?></h1>
        <p class="subtitle"><?= $isQuote ? 'Οικονομικές προσφορές προς πελάτες' : 'Έκδοση, είσπραξη και παρακολούθηση οφειλών' ?> · <span class="scope-pill" title="Ορατότητα εγγραφών"><?= icon('eye', 12) ?> <?= e($scopeLabel) ?></span></p>
    </div>
    <div class="actions">
        <?php if (can('crm.customize')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= url('/crm/list-views', ['entity' => $type . 's']) ?>" title="Ρυθμίσεις ευρετηρίου" aria-label="Ρυθμίσεις ευρετηρίου"><?= icon('settings', 16) ?></a>
        <?php endif; ?>
        <?php if (can("{$perm}.export")): ?><a class="btn btn-ghost btn-icon-only" href="<?= e(url("{$base}/export", $_GET)) ?>" title="Εξαγωγή CSV" aria-label="Εξαγωγή CSV"><?= icon('download', 16) ?></a><?php endif; ?>
        <?php if (can("{$perm}.create")): ?>
            <?php $__new = $isQuote ? 'Νέα προσφορά' : 'Νέο τιμολόγιο'; ?><a class="btn btn-primary btn-icon-only" href="<?= url("{$base}/create") ?>" title="<?= $__new ?>" aria-label="<?= $__new ?>"><?= icon('plus', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="kpi-grid billing-kpis">
    <?php if ($isQuote): ?>
        <a class="stat" href="<?= url($base, ['status' => 'sent']) ?>">
            <div class="stat-icon" style="--c:#0ea5e9"><?= icon('send', 20) ?></div>
            <div><div class="stat-value money"><?= e(money_short($summary['open_value'] ?? 0, $cur)) ?></div><div class="stat-label">Ανοιχτές · <?= (int) ($summary['open_count'] ?? 0) ?> προσφορές</div></div>
        </a>
        <a class="stat" href="<?= url($base, ['status' => 'accepted']) ?>">
            <div class="stat-icon" style="--c:#10b981"><?= icon('check', 20) ?></div>
            <div><div class="stat-value money"><?= e(money_short($summary['accepted_value'] ?? 0, $cur)) ?></div><div class="stat-label">Αποδεκτές · <?= (int) ($summary['accepted_count'] ?? 0) ?></div></div>
        </a>
        <div class="stat">
            <div class="stat-icon" style="--c:#8b5cf6"><?= icon('trending', 20) ?></div>
            <div style="flex:1">
                <div class="stat-value"><?= $summary['rate'] !== null ? (int) $summary['rate'] . '%' : '—' ?></div>
                <div class="stat-label">Ποσοστό αποδοχής</div>
                <?php if ($summary['rate'] !== null): ?><div class="progress mt-sm" style="--c:#8b5cf6"><span style="width:<?= (int) $summary['rate'] ?>%"></span></div><?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="stat">
            <div class="stat-icon" style="--c:#6366f1"><?= icon('receipt', 20) ?></div>
            <div><div class="stat-value money"><?= e(money_short($summary['issued_value'] ?? 0, $cur)) ?></div><div class="stat-label">Εκδοθέντα · <?= (int) ($summary['issued_count'] ?? 0) ?></div></div>
        </div>
        <a class="stat" href="<?= url($base, ['status' => 'issued']) ?>">
            <div class="stat-icon" style="--c:#f59e0b"><?= icon('clock', 20) ?></div>
            <div><div class="stat-value money"><?= e(money_short($summary['outstanding_value'] ?? 0, $cur)) ?></div><div class="stat-label">Ανεξόφλητα · <?= (int) ($summary['outstanding_count'] ?? 0) ?></div></div>
        </a>
        <a class="stat" href="<?= url($base, ['status' => 'overdue']) ?>">
            <div class="stat-icon" style="--c:#ef4444"><?= icon('alert', 20) ?></div>
            <div><div class="stat-value money<?= (float) ($summary['overdue_value'] ?? 0) > 0 ? ' text-danger' : '' ?>"><?= e(money_short($summary['overdue_value'] ?? 0, $cur)) ?></div><div class="stat-label">Ληξιπρόθεσμα · <?= (int) ($summary['overdue_count'] ?? 0) ?></div></div>
        </a>
        <a class="stat" href="<?= url($base, ['status' => 'paid']) ?>">
            <div class="stat-icon" style="--c:#10b981"><?= icon('check', 20) ?></div>
            <div><div class="stat-value money"><?= e(money_short($summary['paid_month_value'] ?? 0, $cur)) ?></div><div class="stat-label">Εξοφλήθηκαν τον μήνα · <?= (int) ($summary['paid_month_count'] ?? 0) ?></div></div>
        </a>
    <?php endif; ?>
</div>

<?php if ($f('status')): ?>
<div class="segmented">
    <a class="<?= $status === '' ? 'active' : '' ?>" href="<?= e(url($base, array_merge($_GET, ['status' => null, 'page' => null]))) ?>">Όλα <span class="count"><?= (int) $counts[''] ?></span></a>
    <?php foreach ($statuses as $key => [$label, $cls]): ?>
        <a class="<?= $status === $key ? 'active' : '' ?>" href="<?= e(url($base, array_merge($_GET, ['status' => $key, 'page' => null]))) ?>">
            <span class="status-dot tone-<?= e($cls) ?>"></span><?= e($label) ?> <span class="count"><?= (int) ($counts[$key] ?? 0) ?></span>
        </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
    <?= partial('crm/saved_views/_bar', ['entity' => $type . 's']) ?>
    <form class="toolbar" method="get" action="<?= url($base) ?>">
        <?php if ($f('status')): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <?php if (!empty($_GET['sort'])): ?><input type="hidden" name="sort" value="<?= e($_GET['sort']) ?>"><input type="hidden" name="dir" value="<?= e($_GET['dir'] ?? '') ?>"><?php endif; ?>
        <?php if ($f('q')): ?>
        <div class="search-box">
            <?= icon('search', 16) ?>
            <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Αριθμός, τίτλος, πελάτης…" data-autosubmit-delay>
        </div>
        <?php endif; ?>
        <?php if ($f('owner')): ?>
        <select class="input" name="owner" data-autosubmit>
            <option value="">Όλοι οι υπεύθυνοι</option>
            <option value="me" <?= ($_GET['owner'] ?? '') === 'me' ? 'selected' : '' ?>>Δικά μου</option>
            <option value="none" <?= ($_GET['owner'] ?? '') === 'none' ? 'selected' : '' ?>>Χωρίς υπεύθυνο</option>
            <?php foreach (tenant_members() as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= (string) ($_GET['owner'] ?? '') === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?php if ($f('dates')): ?>
        <label class="date-range" title="Ημερομηνία έκδοσης">
            <?= icon('calendar', 15) ?>
            <input class="input input-sm" type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>" data-autosubmit aria-label="Από">
            <span class="muted">—</span>
            <input class="input input-sm" type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>" data-autosubmit aria-label="Έως">
        </label>
        <?php endif; ?>
        <?php if ($f('per_page')): ?>
        <select class="input input-narrow" name="per_page" data-autosubmit title="Εγγραφές ανά σελίδα">
            <?php foreach (ListViews::PER_PAGE as $pp): ?><option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>><?= $pp ?> / σελ.</option><?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?php if ($filtersActive): ?>
            <a class="btn btn-ghost btn-sm" href="<?= url($base, ['status' => $status]) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
        <?php endif; ?>
    </form>

    <?php
    $dash = '<span class="muted">—</span>';
    $isOpenInv = static fn ($d) => !in_array($d['status'], ['draft', 'cancelled'], true);
    $listCols = [
        'company' => [sort_link('company', 'Πελάτης'), static function ($d) use ($dash) {
            if ($d['company_name']) {
                return '<a href="' . url("/crm/companies/{$d['company_id']}") . '">' . e($d['company_name']) . '</a>';
            }
            return trim((string) $d['contact_name']) !== '' ? '<a href="' . url("/crm/contacts/{$d['contact_id']}") . '">' . e($d['contact_name']) . '</a>' : $dash;
        }, ''],
        'contact' => ['Επαφή', static fn ($d) => trim((string) $d['contact_name']) !== '' ? '<a href="' . url("/crm/contacts/{$d['contact_id']}") . '">' . e($d['contact_name']) . '</a>' : $dash, ''],
        'title'   => ['Τίτλος', static fn ($d) => $d['title'] ? e(mb_strimwidth($d['title'], 0, 60, '…')) : $dash, ''],
        'status'  => [sort_link('status', 'Κατάσταση'), static fn ($d) => document_status_badge($type, $d['status']), ''],
        'issued'  => [sort_link('issued', 'Έκδοση'), static fn ($d) => e(format_date($d['issue_date'], 'd/m/Y')), 'nowrap'],
        'due'     => [sort_link('due', $isQuote ? 'Ισχύς έως' : 'Λήξη'), static function ($d) use ($isQuote, $today) {
            $dueSoon = !$isQuote && in_array($d['status'], ['issued', 'partially_paid'], true) && $d['due_date'] && $d['due_date'] <= date('Y-m-d', strtotime('+7 days'));
            $expired = $isQuote && $d['status'] === 'sent' && $d['due_date'] && $d['due_date'] < $today;
            $cls = $d['status'] === 'overdue' || $expired ? 'text-danger' : ($dueSoon ? 'text-warning' : 'muted');
            return '<span class="' . $cls . '">' . ($d['due_date'] ? e(format_date($d['due_date'], 'd/m/Y')) : '—') . '</span>';
        }, 'nowrap'],
        'total'   => [sort_link('total', 'Σύνολο'), static fn ($d) => '<strong>' . e(money($d['total'], $d['currency'])) . '</strong>', 'text-right money'],
        'vat'     => ['ΦΠΑ', static fn ($d) => e(money($d['vat_total'], $d['currency'])), 'text-right money muted'],
        'paid'    => ['Εισπράχθηκαν', static fn ($d) => (float) $d['amount_paid'] > 0 ? e(money($d['amount_paid'], $d['currency'])) : $dash, 'text-right money'],
        'balance' => [sort_link('balance', 'Υπόλοιπο'), static function ($d) use ($dash, $isOpenInv) {
            if (!$isOpenInv($d)) {
                return $dash;
            }
            $b = App\Crm\Billing::balance($d['total'], $d['amount_paid']);
            return (float) $b > 0 ? '<span class="' . ($d['status'] === 'overdue' ? 'text-danger' : '') . '">' . e(money($b, $d['currency'])) . '</span>' : '<span class="text-success">' . icon('check', 13) . ' 0,00</span>';
        }, 'text-right money'],
        'deal'    => ['Ευκαιρία', static fn ($d) => $d['deal_id'] && $d['deal_title'] ? '<a href="' . url("/crm/deals/{$d['deal_id']}") . '">' . e($d['deal_title']) . '</a>' : $dash, ''],
        'owner'   => ['Υπεύθυνος', static fn ($d) => owner_chip($d), ''],
        'created' => [sort_link('created', 'Δημιουργία'), static fn ($d) => e(format_date($d['created_at'], 'd/m/Y')), 'muted nowrap'],
    ];
    // Δικά σας πεδία προσφορών / τιμολογίων ως στήλες
    $cfDocFields = App\Crm\CustomFields::fields($type);
    if ($cfDocFields) {
        $cfDocValues = App\Crm\CustomFields::valuesFor($type, array_map(static fn ($r) => (int) $r['id'], $page['items']));
        foreach ($cfDocFields as $cf) {
            $listCols['cf_' . $cf['field_key']] = [e($cf['label']), static fn ($d) => App\Crm\CustomFields::display($cf, $cfDocValues[(int) $d['id']][$cf['field_key']] ?? null), ''];
        }
    }
    $visible = array_values(array_filter($lv['columns']['list'] ?? [], static fn ($k) => isset($listCols[$k])));
    // σύνολα σελίδας: μόνο για ποσά, σε ένα νόμισμα
    $pageCurrencies = array_unique(array_column($page['items'], 'currency'));
    $sumCents = static fn (callable $fn) => App\Crm\Billing::fromCents(array_sum(array_map($fn, $page['items'])));
    $footer = [
        'total'   => static fn ($cur) => '<strong>' . e(money($sumCents(static fn ($r) => App\Crm\Billing::cents($r['total'])), $cur)) . '</strong>',
        'vat'     => static fn ($cur) => e(money($sumCents(static fn ($r) => App\Crm\Billing::cents($r['vat_total'])), $cur)),
        'paid'    => static fn ($cur) => e(money($sumCents(static fn ($r) => App\Crm\Billing::cents($r['amount_paid'])), $cur)),
        'balance' => static fn ($cur) => e(money($sumCents(static fn ($r) => $isOpenInv($r) ? App\Crm\Billing::cents(App\Crm\Billing::balance($r['total'], $r['amount_paid'])) : 0), $cur)),
    ];
    ?>
    <div class="table-wrap">
        <table class="table doc-table">
            <thead>
            <tr>
                <th><?= sort_link('number', 'Αριθμός') ?></th>
                <?php foreach ($visible as $k): ?><th class="<?= str_contains($listCols[$k][2], 'text-right') ? 'text-right' : '' ?>"><?= $listCols[$k][0] ?></th><?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($page['items'] as $d): $did = (int) $d['id']; ?>
                <tr>
                    <td>
                        <a href="<?= url("{$base}/{$did}") ?>" class="doc-number"><strong class="mono"><?= e($d['number']) ?></strong></a>
                        <?php if ($d['title'] && !in_array('title', $visible, true)): ?><small class="muted doc-title"><?= e(mb_strimwidth($d['title'], 0, 60, '…')) ?></small><?php endif; ?>
                    </td>
                    <?php foreach ($visible as $k): ?><td class="<?= e($listCols[$k][2]) ?>"><?= $listCols[$k][1]($d) ?></td><?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$page['items']): ?>
                <tr><td colspan="<?= 1 + count($visible) ?>">
                    <div class="empty">
                        <?= icon($isQuote ? 'file' : 'receipt', 32) ?>
                        <h3><?= $isQuote ? 'Δεν βρέθηκαν προσφορές' : 'Δεν βρέθηκαν τιμολόγια' ?></h3>
                        <p class="muted"><?= $filtersActive || $status !== '' ? 'Δοκιμάστε άλλα φίλτρα.' : ($isQuote ? 'Συντάξτε την πρώτη σας προσφορά σε λίγα δευτερόλεπτα.' : 'Εκδώστε το πρώτο σας τιμολόγιο ή μετατρέψτε μια αποδεκτή προσφορά.') ?></p>
                        <?php if (!$filtersActive && $status === '' && can("{$perm}.create")): ?>
                            <a class="btn btn-primary" href="<?= url("{$base}/create") ?>"><?= icon('plus', 16) ?> <?= $isQuote ? 'Νέα προσφορά' : 'Νέο τιμολόγιο' ?></a>
                        <?php endif; ?>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
            <?php if ($page['items'] && count($pageCurrencies) === 1 && array_intersect($visible, array_keys($footer))): $cur = (string) reset($pageCurrencies); ?>
                <tfoot>
                <tr class="hide-mobile">
                    <td class="muted small">Σύνολο σελίδας (<?= count($page['items']) ?>)</td>
                    <?php foreach ($visible as $k): ?><td class="<?= e($listCols[$k][2]) ?>"><?= isset($footer[$k]) ? $footer[$k]($cur) : '' ?></td><?php endforeach; ?>
                </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <?= pagination($page) ?>
</div>

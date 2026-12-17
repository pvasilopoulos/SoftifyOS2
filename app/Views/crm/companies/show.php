<?php
$cid = (int) $co['id'];
$openDeals = array_filter($deals, static fn ($d) => $d['status'] === 'open');
$openValue = array_sum(array_map(static fn ($d) => (float) $d['amount'], $openDeals));
$wonTotal = array_sum(array_map(static fn ($d) => $d['status'] === 'won' ? (float) $d['amount'] : 0, $deals));
$address = trim(implode(', ', array_filter([$co['address'], trim(($co['postal_code'] ?? '') . ' ' . ($co['city'] ?? '')), App\Crm\Lists::label($co['region_id'] ?? null), $co['country']])));
$st = $sites['totals'];
$stats = $acts['stats'] ?? null;
$canEdit = can('crm.companies.edit');
$fileCount = can('files.view') ? App\Files\Files::count('company', $cid) : 0;
$web = $co['website'] ? preg_replace('#^https?://(www\.)?#i', '', rtrim($co['website'], '/')) : '';
$mapUrl = $address ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address) : null;
// Επόμενα βήματα: ανοιχτές δραστηριότητες με προθεσμία (καθυστερημένες πρώτα)
$nextActs = [];
if ($acts) {
    $nextActs = array_values(array_filter($acts['rows'], static fn ($a) => in_array($a['status'], ['overdue', 'today', 'upcoming'], true)));
    usort($nextActs, static fn ($a, $b) => strcmp((string) $a['due_at'], (string) $b['due_at']));
    $nextActs = array_slice($nextActs, 0, 4);
}
$topDeals = array_values($openDeals);
usort($topDeals, static fn ($a, $b) => (float) $b['amount'] <=> (float) $a['amount']);
$recent = array_slice(array_values(array_filter($history, static fn ($h) => !str_starts_with((string) $h['action'], 'view.'))), 0, 5);
$vatLine = implode(' · ', array_filter([$co['vat_number'] ? 'ΑΦΜ ' . $co['vat_number'] : null, $co['tax_office'] ?: null]));
?>
<div class="page-header co-page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/companies') ?>"><?= icon('back', 14) ?> Πελάτες</a>
    </div>
</div>

<?= partial('crm/record_layouts/_boot', ['entity' => 'company', 'row' => $co, 'cfValues' => $cfValues ?? []]) ?>
<section class="co-hero card">
    <div class="co-hero-top">
        <span class="company-avatar xl" style="--c:<?= e(avatar_color($co['name'])) ?>"><?= e(initials($co['name'])) ?></span>
        <div class="co-hero-id">
            <h1><?= e($co['name']) ?></h1>
            <?php if (!empty($co['trade_name'])): ?><p class="co-trade">«<?= e($co['trade_name']) ?>»</p><?php endif; ?>
            <div class="co-badges">
                <?= $co['industry_id'] ? App\Crm\Lists::badge($co['industry_id']) : '' ?>
                <?php if ($co['registry_synced_at'] && $co['registry_active'] !== null): ?>
                    <span class="badge <?= (int) $co['registry_active'] ? 'badge-success' : 'badge-danger' ?>" title="Κατάσταση στο μητρώο"><?= (int) $co['registry_active'] ? 'Ενεργή επιχείρηση' : 'Ανενεργή επιχείρηση' ?></span>
                <?php endif; ?>
                <?= App\Crm\Tags::chips($tags) ?>
            </div>
            <p class="co-meta">
                <?php if ($vatLine): ?><span class="mono" title="ΑΦΜ / ΔΟΥ"><?= e($vatLine) ?></span><?php endif; ?>
                <?php if ($co['city']): ?><span><?= icon('map-pin', 13) ?> <?= e($co['city']) ?></span><?php endif; ?>
                <?php if ($owner): ?><span class="owner-chip" title="Υπεύθυνος"><?= avatar($owner, 'avatar-xs') ?><?= e($owner['name']) ?></span><?php endif; ?>
            </p>
        </div>
        <div class="co-hero-actions" data-rl-actions>
            <?php if (can('crm.deals.create')): ?>
                <a class="btn btn-primary" href="<?= url('/crm/deals/create', ['company_id' => $cid]) ?>"><?= icon('target', 16) ?> <span>Νέα ευκαιρία</span></a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <a class="btn btn-ghost" href="<?= url("/crm/companies/{$cid}/edit") ?>" title="Επεξεργασία"><?= icon('edit', 16) ?> <span>Επεξεργασία</span></a>
            <?php endif; ?>
            <div class="dropdown" data-dropdown>
                <button class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα" title="Περισσότερα"><?= icon('more', 16) ?></button>
                <div class="dropdown-menu">
                    <?php if (can('crm.contacts.create')): ?><a href="<?= url('/crm/contacts/create', ['company_id' => $cid]) ?>"><?= icon('user', 16) ?> Νέα επαφή</a><?php endif; ?>
                    <?php if ($canEdit): ?><a href="<?= url("/crm/companies/{$cid}/branches/create") ?>"><?= icon('building', 16) ?> Νέο υποκατάστημα</a><?php endif; ?>
                    <?php if (can('crm.quotes.create')): ?><a href="<?= url('/crm/quotes/create', ['company_id' => $cid]) ?>"><?= icon('file', 16) ?> Νέα προσφορά</a><?php endif; ?>
                    <?php if (can('crm.invoices.create')): ?><a href="<?= url('/crm/invoices/create', ['company_id' => $cid]) ?>"><?= icon('receipt', 16) ?> Νέο τιμολόγιο</a><?php endif; ?>
                    <?php if ($canEdit && App\Integrations\Registry::available()): ?><a href="<?= url("/crm/companies/{$cid}/registry") ?>"><?= icon('refresh', 16) ?> Ενημέρωση από ΑΑΔΕ / ΓΕΜΗ</a><?php endif; ?>
                    <?php if (can('audit.view')): ?><a href="<?= url('/audit', ['entity' => 'company', 'entity_id' => $cid]) ?>"><?= icon('activity', 16) ?> Πλήρης καταγραφή ενεργειών</a><?php endif; ?>
                    <?php if (can('crm.companies.delete')): ?>
                        <hr>
                        <form method="post" action="<?= url("/crm/companies/{$cid}/delete") ?>">
                            <?= csrf_field() ?>
                            <button class="danger" data-confirm="Διαγραφή του πελάτη «<?= e($co['name']) ?>»; Οι επαφές και οι ευκαιρίες της θα παραμείνουν."><?= icon('trash', 16) ?> Διαγραφή</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($co['email'] || $co['phone'] || !empty($co['mobile']) || $web || $mapUrl): ?>
        <div class="co-contact">
            <?php if ($co['phone']): ?><a class="co-chip" href="tel:<?= e($co['phone']) ?>"><?= icon('call', 14) ?> <?= e($co['phone']) ?></a><?php endif; ?>
            <?php if (!empty($co['mobile'])): ?><a class="co-chip" href="tel:<?= e($co['mobile']) ?>" title="Κινητό"><?= icon('phone', 14) ?> <?= e($co['mobile']) ?></a><?php endif; ?>
            <?php if ($co['email']): ?><a class="co-chip" href="mailto:<?= e($co['email']) ?>"><?= icon('mail', 14) ?> <?= e($co['email']) ?></a><?php endif; ?>
            <?php if ($web): ?><a class="co-chip" href="<?= e($co['website']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link', 14) ?> <?= e($web) ?></a><?php endif; ?>
            <?php if ($mapUrl): ?><a class="co-chip" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($address) ?>"><?= icon('map-pin', 14) ?> Χάρτης</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="co-kpis" data-rl-kpis>
        <?php if (can('crm.deals.view')): ?>
            <button type="button" class="co-kpi" data-co-go="deals"><span>Ανοιχτές ευκαιρίες</span><strong><?= e(money_short($openValue)) ?></strong><small><?= count($openDeals) ?> ευκαιρίες</small></button>
            <button type="button" class="co-kpi" data-co-go="deals"><span>Κερδισμένα</span><strong class="text-success"><?= e(money_short($wonTotal)) ?></strong><small><?= count(array_filter($deals, static fn ($d) => $d['status'] === 'won')) ?> ευκαιρίες</small></button>
        <?php endif; ?>
        <?php if ($stats): ?>
            <button type="button" class="co-kpi<?= $stats['overdue'] ? ' is-bad' : '' ?>" data-co-go="activity"><span>Ανοιχτές ενέργειες</span><strong><?= (int) $stats['open'] ?></strong><small><?= $stats['overdue'] ? (int) $stats['overdue'] . ' καθυστερημένες' : ($stats['today'] ? (int) $stats['today'] . ' για σήμερα' : 'καμία καθυστέρηση') ?></small></button>
            <button type="button" class="co-kpi<?= $stats['days_since_touch'] !== null && $stats['days_since_touch'] > 60 ? ' is-warn' : '' ?>" data-co-go="activity"><span>Τελευταία επαφή</span><strong><?= $stats['days_since_touch'] === null ? '—' : ($stats['days_since_touch'] === 0 ? 'Σήμερα' : (int) $stats['days_since_touch'] . ' ημ.') ?></strong><small><?= $stats['days_since_touch'] === null ? 'καμία κλήση / συνάντηση' : 'πριν' ?></small></button>
        <?php endif; ?>
        <?php if (can('crm.contacts.view')): ?>
            <button type="button" class="co-kpi" data-co-go="contacts"><span>Επαφές</span><strong><?= (int) $contactCount ?></strong><small>άτομα</small></button>
        <?php endif; ?>
        <button type="button" class="co-kpi" data-co-go="branches"><span>Υποκαταστήματα</span><strong><?= (int) $st['branches'] ?></strong><small><?= (int) $st['spaces'] ?> χώροι · <?= e(number_el($st['area'])) ?> m²</small></button>
    </div>
</section>

<div data-rl-zone="top" data-rl-zone-label="Επάνω μέρος (κάτω από την κεφαλίδα)" class="stack rl-top">
<?php if (App\Integrations\Claude::available()): ?>
    <div class="card ai-card" data-rl-card="softiai" data-rl-name="SoftiAI" data-ai-company="<?= (int) $cid ?>" data-ai-url="<?= e(url('/ai/company/' . (int) $cid)) ?>" data-ai-activity="<?= e(url('/crm/activities')) ?>">
        <div class="ai-card-head">
            <span class="ai-badge"><?= icon('sparkles', 15) ?> SoftiAI</span>
            <div class="ai-card-actions">
                <button type="button" class="btn btn-ghost btn-sm" data-ai-do="summary"><?= icon('file', 15) ?> Σύνοψη πελάτη</button>
                <button type="button" class="btn btn-ghost btn-sm" data-ai-do="next"><?= icon('target', 15) ?> Τι να κάνω μετά;</button>
            </div>
        </div>
        <div class="ai-card-out" data-ai-out hidden aria-live="polite"></div>
    </div>
<?php endif; ?>
</div>

<div class="co-body">
    <div class="tabs co-tabs" data-tabs>
        <button data-tab="overview"><?= icon('grid', 15) ?> Γενικά</button>
        <button data-tab="branches"><?= icon('building', 15) ?> Υποκαταστήματα <span class="count"><?= count($branches) ?></span></button>
        <?php if (can('crm.contacts.view')): ?><button data-tab="contacts"><?= icon('users', 15) ?> Επαφές <span class="count"><?= (int) $contactCount ?></span></button><?php endif; ?>
        <?php if (can('crm.deals.view')): ?><button data-tab="deals"><?= icon('target', 15) ?> Ευκαιρίες <span class="count"><?= count($deals) ?></span></button><?php endif; ?>
        <button data-tab="activity"><?= icon('check-square', 15) ?> Δραστηριότητες<?php if ($acts): ?> <span class="count<?= $acts['stats']['overdue'] ? ' count-danger' : '' ?>"><?= (int) $acts['stats']['open'] ?></span><?php endif; ?></button>
        <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?><button data-tab="documents"><?= icon('file', 15) ?> Έγγραφα <span class="count"><?= count($documents) ?></span></button><?php endif; ?>
        <?php if (can('files.view')): ?><button data-tab="files"><?= icon('paperclip', 15) ?> Αρχεία <span class="count" data-fb-count="company:<?= $cid ?>"<?= $fileCount ? '' : ' hidden' ?>><?= $fileCount ?></span></button><?php endif; ?>
        <?php $coTickets = App\Core\Modules::enabled('tickets') ? App\Controllers\TicketController::forCustomer('company_id', $cid) : null; ?>
        <?php if ($coTickets !== null && can('tickets.view')): ?><button data-tab="tickets"><?= icon('inbox', 15) ?> Tickets <span class="count"><?= count(array_filter($coTickets, static fn ($t) => !in_array($t['status_category'], ['solved', 'closed'], true))) ?></span></button><?php endif; ?>
        <button data-tab="history"><?= icon('clock', 15) ?> Ιστορικό</button>
    </div>

    <div data-panel="overview" class="co-overview">
        <div class="co-col" data-rl-zone="overview.main">
            <div class="card">
                <div class="card-header"><h3><?= icon('building', 16) ?> Στοιχεία επιχείρησης</h3><?php if ($canEdit): ?><a class="btn btn-ghost btn-sm" href="<?= url("/crm/companies/{$cid}/edit") ?>"><?= icon('edit', 14) ?> Αλλαγή</a><?php endif; ?></div>
                <div class="card-body">
                    <dl class="co-facts">
                        <div><dt>Επωνυμία</dt><dd><?= e($co['name']) ?></dd></div>
                        <?php if (!empty($co['trade_name'])): ?><div><dt>Διακριτικός τίτλος</dt><dd><?= e($co['trade_name']) ?></dd></div><?php endif; ?>
                        <div><dt>ΑΦΜ</dt><dd><?= $co['vat_number'] ? '<span class="mono co-copy" data-co-copy="' . e($co['vat_number']) . '" title="Αντιγραφή">' . e($co['vat_number']) . ' ' . icon('copy', 12) . '</span>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>ΔΟΥ</dt><dd><?= e($co['tax_office'] ?: '—') ?></dd></div>
                        <div><dt>Κλάδος</dt><dd><?= $co['industry_id'] ? App\Crm\Lists::badge($co['industry_id']) : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Πηγή</dt><dd><?= $co['source_id'] ? App\Crm\Lists::badge($co['source_id']) : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Υπεύθυνος</dt><dd><?= $owner ? '<span class="owner-chip">' . avatar($owner, 'avatar-xs') . e($owner['name']) . '</span>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Εργαζόμενοι</dt><dd><?= $co['employees'] !== null ? e(number_el($co['employees'])) : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Ετήσιος τζίρος</dt><dd><?= $co['annual_revenue'] !== null ? '<span class="money">' . e(money($co['annual_revenue'])) . '</span>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Πελάτης από</dt><dd><?= e(format_date($co['created_at'], 'd/m/Y')) ?></dd></div>
                    </dl>
                    <?php if ($co['description']): ?><div class="note-box mt"><?= nl2br(e($co['description'])) ?></div><?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3><?= icon('map-pin', 16) ?> Επικοινωνία & διεύθυνση</h3></div>
                <div class="card-body">
                    <dl class="co-facts">
                        <div class="span-2"><dt>Διεύθυνση</dt><dd><?= $address ? e($address) . ($mapUrl ? ' <a class="co-inline-link" href="' . e($mapUrl) . '" target="_blank" rel="noopener noreferrer">' . icon('external', 12) . ' Χάρτης</a>' : '') : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Τηλέφωνο</dt><dd><?= $co['phone'] ? '<a href="tel:' . e($co['phone']) . '">' . e($co['phone']) . '</a>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Κινητό</dt><dd><?= !empty($co['mobile']) ? '<a href="tel:' . e($co['mobile']) . '">' . e($co['mobile']) . '</a>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Email</dt><dd><?= $co['email'] ? '<a href="mailto:' . e($co['email']) . '">' . e($co['email']) . '</a>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Website</dt><dd><?= $web ? '<a href="' . e($co['website']) . '" target="_blank" rel="noopener noreferrer">' . e($web) . '</a>' : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Νομός</dt><dd><?= !empty($co['region_id']) ? e(App\Crm\Lists::label($co['region_id']) ?? '—') : '<span class="muted">—</span>' ?></dd></div>
                        <div><dt>Χώρα</dt><dd><?= e($co['country'] ?: '—') ?></dd></div>
                    </dl>
                </div>
            </div>

            <?php if ($co['gemi_number'] || $co['legal_form'] || $co['kad_code'] || $co['registry_synced_at']): ?>
                <div class="card">
                    <div class="card-header">
                        <h3><?= icon('database', 16) ?> Μητρώο (ΑΑΔΕ / ΓΕΜΗ)</h3>
                        <?php if ($co['registry_synced_at']): ?>
                            <span class="badge <?= $co['registry_active'] === null ? 'badge-muted' : ((int) $co['registry_active'] ? 'badge-success' : 'badge-danger') ?>"><?= $co['registry_active'] === null ? 'Άγνωστη κατάσταση' : ((int) $co['registry_active'] ? 'Ενεργή' : 'Ανενεργή') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <dl class="co-facts">
                            <div><dt>Αρ. ΓΕΜΗ</dt><dd class="mono"><?= e($co['gemi_number'] ?: '—') ?></dd></div>
                            <div><dt>Νομική μορφή</dt><dd><?= e($co['legal_form'] ?: '—') ?></dd></div>
                            <div class="span-2"><dt>Κύριος ΚΑΔ</dt><dd><?= $co['kad_code'] ? '<span class="mono">' . e($co['kad_code']) . '</span>' . ($co['kad_descr'] ? ' <span class="muted">' . e($co['kad_descr']) . '</span>' : '') : '<span class="muted">—</span>' ?></dd></div>
                            <?php if ($co['registry_status']): ?><div><dt>Κατάσταση</dt><dd><?= e($co['registry_status']) ?></dd></div><?php endif; ?>
                            <?php if ($co['start_date']): ?><div><dt>Έναρξη / σύσταση</dt><dd><?= e(format_date($co['start_date'], 'd/m/Y')) ?></dd></div><?php endif; ?>
                            <?php if ($co['stop_date']): ?><div><dt>Διακοπή</dt><dd class="text-danger"><?= e(format_date($co['stop_date'], 'd/m/Y')) ?></dd></div><?php endif; ?>
                            <div><dt>Τελ. έλεγχος</dt><dd><?= $co['registry_synced_at'] ? e(format_date($co['registry_synced_at'])) : '<span class="muted">ποτέ</span>' ?></dd></div>
                        </dl>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($cfFields): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('list', 16) ?> Επιπλέον πεδία</h3></div>
                    <div class="card-body">
                        <dl class="co-facts">
                            <?php foreach ($cfFields as $f): ?>
                                <div><dt><?= e($f['label']) ?></dt><dd><?= App\Crm\CustomFields::display($f, $cfValues[$f['field_key']] ?? null) ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="co-col co-side" data-rl-zone="overview.side">
            <?php if ($acts !== null): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('check-square', 16) ?> Επόμενα βήματα</h3><button type="button" class="link-btn" data-co-go="activity">Όλες →</button></div>
                    <?php if ($nextActs): ?>
                        <ul class="co-list">
                            <?php foreach ($nextActs as $a): ?>
                                <li class="<?= $a['status'] === 'overdue' ? 'is-bad' : '' ?>">
                                    <?= activity_icon((string) $a['type'], 14) ?>
                                    <div><strong><?= e($a['subject']) ?></strong><small class="muted"><?= e(implode(' · ', array_filter([$a['assigned_name'] ?? null, $a['contact_name'] ?: null]))) ?></small></div>
                                    <?= due_label($a['due_at'], null) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="co-empty"><p class="muted small">Καμία προγραμματισμένη ενέργεια.</p><?php if (can('crm.activities.create')): ?><button type="button" class="btn btn-ghost btn-sm" data-co-go="activity"><?= icon('plus', 14) ?> Προγραμματισμός</button><?php endif; ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (can('crm.deals.view')): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('target', 16) ?> Ανοιχτές ευκαιρίες</h3><button type="button" class="link-btn" data-co-go="deals">Όλες →</button></div>
                    <?php if ($topDeals): ?>
                        <ul class="co-list">
                            <?php foreach (array_slice($topDeals, 0, 4) as $d): ?>
                                <li>
                                    <span class="co-dot" style="--c:<?= e($d['stage_color'] ?? '#64748b') ?>"></span>
                                    <div><a href="<?= url("/crm/deals/{$d['id']}") ?>"><strong><?= e($d['title']) ?></strong></a><small class="muted"><?= e($d['stage_name'] ?? '') ?><?= $d['expected_close'] ? ' · κλείσιμο ' . e(format_date($d['expected_close'], 'd/m/Y')) : '' ?></small></div>
                                    <span class="money"><?= e(money_short((float) $d['amount'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="co-empty"><p class="muted small">Δεν υπάρχουν ανοιχτές ευκαιρίες.</p><?php if (can('crm.deals.create')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/deals/create', ['company_id' => $cid]) ?>"><?= icon('plus', 14) ?> Νέα ευκαιρία</a><?php endif; ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (can('crm.contacts.view')): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('users', 16) ?> Επαφές</h3><button type="button" class="link-btn" data-co-go="contacts">Όλες →</button></div>
                    <?php if ($contacts): ?>
                        <ul class="co-list">
                            <?php foreach (array_slice($contacts, 0, 4) as $p): $pn = trim($p['first_name'] . ' ' . $p['last_name']); $tel = $p['mobile'] ?: $p['phone']; ?>
                                <li>
                                    <?= avatar(['name' => $pn, 'email' => $p['email'] ?: $pn], 'avatar-sm') ?>
                                    <div><a href="<?= url("/crm/contacts/{$p['id']}") ?>"><strong><?= e($pn) ?></strong></a><small class="muted"><?= e($p['job_title'] ?: ($p['email'] ?: '—')) ?></small></div>
                                    <span class="co-list-acts">
                                        <?php if ($tel): ?><a class="btn-icon" href="tel:<?= e($tel) ?>" title="Κλήση <?= e($tel) ?>"><?= icon('call', 14) ?></a><?php endif; ?>
                                        <?php if ($p['email']): ?><a class="btn-icon" href="mailto:<?= e($p['email']) ?>" title="Email <?= e($p['email']) ?>"><?= icon('mail', 14) ?></a><?php endif; ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="co-empty"><p class="muted small">Δεν υπάρχουν επαφές.</p><?php if (can('crm.contacts.create')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/contacts/create', ['company_id' => $cid]) ?>"><?= icon('plus', 14) ?> Νέα επαφή</a><?php endif; ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($recent): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('clock', 16) ?> Πρόσφατες αλλαγές</h3><button type="button" class="link-btn" data-co-go="history">Ιστορικό →</button></div>
                    <ul class="co-list co-recent">
                        <?php foreach ($recent as $h): ?>
                            <li><div><span><?= e($h['description']) ?></span><small class="muted"><?= e($h['user_name'] ?? 'Σύστημα') ?> · <?= e(time_ago($h['created_at'])) ?></small></div></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>

            <div data-panel="branches" class="stack" hidden>
                <?php
                $st = $sites['totals'];
                $kpis = [
                    [(string) $st['branches'], 'Υποκαταστήματα', $st['branches'] ? $st['branches_active'] . ' ενεργά' : null],
                    [(string) $st['spaces'], 'Χώροι', $st['spaces'] ? $st['active'] . ' ενεργοί' : null],
                    [e(number_el($st['area'])) . '<small> m²</small>', 'Συνολικό εμβαδόν', $st['branches'] ? 'μ.ό. ' . e(App\Crm\Sites::area($st['area'] / $st['branches'])) . ' / υποκατάστημα' : null],
                    [$st['capacity'] ? (string) $st['capacity'] : '—', 'Χωρητικότητα (άτομα)', $st['density'] ? e(number_el($st['density'], 1)) . ' m² / άτομο' : null],
                ];
                $bars = [];
                foreach ($branches as $br) {
                    $bars[] = ['label' => $br['name'], 'value' => $br['stats']['area'], 'url' => url("/crm/branches/{$br['id']}"), 'sub' => $br['stats']['spaces'] . ' χώροι'];
                }
                usort($bars, static fn ($x, $y) => $y['value'] <=> $x['value']);
                ?>
                <div class="card site-card">
                    <div class="card-header">
                        <div>
                            <h3>Υποκαταστήματα & χώροι</h3>
                            <p class="muted small">Εγκαταστάσεις και χώροι του πελάτη</p>
                        </div>
                        <div class="flex gap">
                            <?php if ($st['spaces']): ?><button type="button" class="btn btn-ghost btn-sm" data-branch-expand-all aria-pressed="false"><?= icon('layers', 14) ?> <span>Ανάπτυξη χώρων</span></button><?php endif; ?>
                            <?php if ($branches): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/branches', ['company' => $cid, 'status' => 'all']) ?>"><?= icon('list', 14) ?> Λίστα</a><?php endif; ?>
                            <?php if (can('crm.companies.edit')): ?><a class="btn btn-primary btn-sm" href="<?= url("/crm/companies/{$cid}/branches/create") ?>"><?= icon('plus', 14) ?> Νέο υποκατάστημα</a><?php endif; ?>
                        </div>
                    </div>
                    <?php if ($branches): ?>
                        <div class="card-body">
                            <?= partial('crm/branches/_analysis', ['stats' => $st, 'kpis' => $kpis, 'bars' => count($bars) > 1 ? $bars : [], 'barsTitle' => 'Εμβαδόν ανά υποκατάστημα', 'charts' => false]) ?>
                        </div>
                    <?php else: ?>
                        <div class="empty">
                            <?= icon('building', 32) ?>
                            <h3>Χωρίς υποκαταστήματα</h3>
                            <p class="muted">Προσθέστε την έδρα και τα υποκαταστήματα του πελάτη· σε καθένα καταγράφετε τους χώρους του.</p>
                            <?php if (can('crm.companies.edit')): ?><a class="btn btn-primary" href="<?= url("/crm/companies/{$cid}/branches/create") ?>"><?= icon('plus', 16) ?> Νέο υποκατάστημα</a><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($branches): ?>
                    <div class="branch-grid">
                        <?php foreach ($branches as $br):
                            $bs = $br['stats'];
                            $addr = trim(implode(', ', array_filter([$br['address'], $br['city']])));
                            $tot = $bs['area'] > 0 ? $bs['area'] : max(1, $bs['spaces']);
                        ?>
                            <article class="branch-card<?= $br['active'] ? '' : ' is-muted' ?><?= $br['is_headquarters'] ? ' is-hq' : '' ?>">
                                <div class="branch-card-head">
                                    <span class="branch-icon"><?= icon($br['is_headquarters'] ? 'star' : 'building', 17) ?></span>
                                    <div class="branch-card-title">
                                        <a class="branch-link" href="<?= url("/crm/branches/{$br['id']}") ?>"><strong><?= e($br['name']) ?></strong></a>
                                        <span><?= e($addr ?: 'Χωρίς διεύθυνση') ?></span>
                                    </div>
                                    <span class="branch-status <?= $br['active'] ? 'on' : 'off' ?>"><?= $br['active'] ? 'Ενεργό' : 'Ανενεργό' ?></span>
                                </div>
                                <?php $bOps = array_filter(['ongoing_status_id' => $br['ongoing_status_id'] ?? null, 'season_months' => $br['season_months'] ?? null, 'drive_id' => $br['drive_id'] ?? null, 'fee_schedule_id' => $br['fee_schedule_id'] ?? null, 'years' => trim(($br['start_year'] ?? '') . (($br['end_year'] ?? null) ? '–' . $br['end_year'] : (($br['start_year'] ?? null) ? '–' : '')))]); ?>
                                <?php if ($bOps): ?>
                                    <div class="ops-chips">
                                        <?php foreach ($bOps as $of => $ov): ?>
                                            <?= $of === 'ongoing_status_id' ? App\Crm\Lists::badge($ov) : '<span class="ops-chip" title="' . e($of === 'years' ? 'Έτη' : ops_fields()[$of][0]) . '">' . ($of === 'season_months' ? e(season_label($ov)) : ($of === 'years' ? e($ov) : e(App\Crm\Lists::label($ov) ?? ''))) . '</span>' ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($bs['spaces']): ?>
                                    <div class="stackbar sm" aria-hidden="true">
                                        <?php foreach ($bs['byType'] as $t): $part = $bs['area'] > 0 ? $t['area'] : $t['count']; if ($part <= 0) { continue; } ?>
                                            <span class="stackbar-seg" style="--c:<?= e($t['color']) ?>;flex-grow:<?= round($part / $tot * 100, 3) ?>" data-tip="<?= e($t['label']) ?>" data-tip-lines="<?= e($t['count'] . ' χώροι · ' . App\Crm\Sites::area($t['area'])) ?>"></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="branch-types">
                                        <?php foreach (array_slice($bs['byType'], 0, 4) as $t): ?>
                                            <span><i style="--c:<?= e($t['color']) ?>"></i><?= e($t['label']) ?> <b><?= (int) $t['count'] ?></b></span>
                                        <?php endforeach; ?>
                                        <?php if (count($bs['byType']) > 4): ?><span class="muted">+<?= count($bs['byType']) - 4 ?></span><?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="branch-empty">Δεν έχουν καταγραφεί χώροι</div>
                                <?php endif; ?>

                                <dl class="branch-stats">
                                    <div><dt>Χώροι</dt><dd><?= (int) $bs['spaces'] ?></dd></div>
                                    <div><dt>Εμβαδόν</dt><dd><?= e(number_el($bs['area'])) ?><small> m²</small></dd></div>
                                    <div><dt>Άτομα</dt><dd><?= $bs['capacity'] ?: '—' ?></dd></div>
                                </dl>

                                <div class="branch-foot">
                                    <span><?= $br['contact_name'] ? icon('user', 12) . ' ' . e($br['contact_name']) : '<span class="muted">Χωρίς υπεύθυνο</span>' ?></span>
                                    <?= $br['code'] ? '<span class="mono">' . e($br['code']) . '</span>' : '' ?>
                                </div>

                                <?php if ($br['floors']): ?>
                                    <details class="branch-spaces" data-branch-spaces>
                                        <summary>
                                            <span><?= icon('layers', 14) ?> Λεπτομέρειες χώρων</span>
                                            <span class="bs-summary-meta"><?= (int) $bs['spaces'] ?> σε <?= count($br['floors']) ?> <?= count($br['floors']) === 1 ? 'επίπεδο' : 'επίπεδα' ?><?= icon('chevron', 14) ?></span>
                                        </summary>
                                        <div class="bs-body">
                                            <?php foreach ($br['floors'] as $fl): ?>
                                                <section class="bs-floor">
                                                    <header class="bs-floor-head">
                                                        <strong><?= e($fl['label']) ?></strong>
                                                        <span><?= (int) $fl['count'] ?> <?= $fl['count'] === 1 ? 'χώρος' : 'χώροι' ?> · <?= e(App\Crm\Sites::area($fl['area'])) ?><?= $fl['capacity'] ? ' · ' . (int) $fl['capacity'] . ' άτ.' : '' ?></span>
                                                    </header>
                                                    <ul>
                                                        <?php foreach ($fl['spaces'] as $sp): ?>
                                                            <li class="bs-row<?= $sp['active'] ? '' : ' is-off' ?>">
                                                                <i class="bs-dot" style="--c:<?= e($sp['type_color']) ?>"></i>
                                                                <div class="bs-name">
                                                                    <a href="<?= url("/crm/branches/{$br['id']}") ?>#space-<?= (int) $sp['id'] ?>"><strong><?= e($sp['name']) ?></strong></a>
                                                                    <small><?= e($sp['type_label']) ?><?= $sp['code'] ? ' · ' . e($sp['code']) : '' ?><?= $sp['active'] ? '' : ' · ανενεργός' ?></small>
                                                                </div>
                                                                <span class="bs-num" title="Εμβαδόν"><?= (float) $sp['area_m2'] > 0 ? e(App\Crm\Sites::area((float) $sp['area_m2'])) : '—' ?></span>
                                                                <span class="bs-num bs-cap" title="Χωρητικότητα"><?= (int) $sp['capacity'] ? icon('users', 12) . ' ' . (int) $sp['capacity'] : '—' ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </section>
                                            <?php endforeach; ?>
                                            <a class="bs-open" href="<?= url("/crm/branches/{$br['id']}") ?>">Διαχείριση χώρων υποκαταστήματος →</a>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php if (can('crm.contacts.view')): ?>
            <div data-panel="contacts" hidden>
                <div class="card">
                    <div class="card-header">
                        <h3>Επαφές</h3>
                        <?php if (can('crm.contacts.create')): ?>
                            <a class="btn btn-ghost btn-sm" href="<?= url('/crm/contacts/create', ['company_id' => $cid]) ?>"><?= icon('plus', 14) ?> Νέα επαφή</a>
                        <?php endif; ?>
                    </div>
                    <?php if ($contacts): ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>Επαφή</th><th class="hide-mobile">Τηλέφωνο</th><th>Κύκλος ζωής</th><th class="hide-mobile">Τελ. επαφή</th></tr></thead>
                                <tbody>
                                <?php foreach ($contacts as $p): $pn = trim($p['first_name'] . ' ' . $p['last_name']); ?>
                                    <tr>
                                        <td>
                                            <a class="user-cell" href="<?= url("/crm/contacts/{$p['id']}") ?>">
                                                <?= avatar(['name' => $pn, 'email' => $p['email'] ?: $pn], 'avatar-sm') ?>
                                                <span><strong><?= e($pn) ?></strong><small><?= e($p['job_title'] ?: ($p['email'] ?: '—')) ?></small></span>
                                            </a>
                                        </td>
                                        <td class="hide-mobile nowrap"><?php $tel = $p['mobile'] ?: $p['phone']; ?><?= $tel ? '<a href="tel:' . e($tel) . '">' . e($tel) . '</a>' : '<span class="muted">—</span>' ?></td>
                                        <td><?= lifecycle_badge($p['lifecycle']) ?></td>
                                        <td class="hide-mobile muted" title="<?= e(format_date($p['last_activity_at'])) ?>"><?= e(time_ago($p['last_activity_at'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty small"><?= icon('users', 24) ?><p class="muted">Δεν υπάρχουν επαφές σε αυτόν τον πελάτη.</p></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (can('crm.deals.view')): ?>
            <div data-panel="deals" hidden>
                <?= partial('crm/partials/deal_list', ['deals' => $deals, 'createParams' => ['company_id' => $cid]]) ?>
            </div>
        <?php endif; ?>

        <div data-panel="activity" class="stack" hidden>
            <?php if (can('crm.activities.view')): ?>
                <?= partial('crm/companies/_activities', ['acts' => $acts, 'cid' => $cid, 'contacts' => $contacts, 'deals' => $deals, 'branches' => $branches]) ?>
            <?php else: ?>
                <div class="card"><div class="empty small"><p class="muted">Δεν έχετε δικαίωμα προβολής δραστηριοτήτων.</p></div></div>
            <?php endif; ?>
        </div>

        <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?>
            <div data-panel="documents" hidden>
                <?= partial('crm/partials/document_list', ['documents' => $documents]) ?>
            </div>
        <?php endif; ?>

        <?php if (can('files.view')): ?>
            <div data-panel="files" class="card" hidden>
                <?= partial('files/_browser', ['type' => 'company', 'id' => $cid]) ?>
            </div>
        <?php endif; ?>
        <?php if ($coTickets !== null && can('tickets.view')): ?>
            <div data-panel="tickets" hidden><?= partial('tickets/_customer_tab', ['col' => 'company_id', 'id' => $cid, 'tickets' => $coTickets]) ?></div>
        <?php endif; ?>
        <div data-panel="history" hidden>
            <?= partial('crm/partials/history', ['history' => $history, 'auditUrl' => url('/audit', ['entity' => 'company', 'entity_id' => $cid])]) ?>
        </div>
</div>

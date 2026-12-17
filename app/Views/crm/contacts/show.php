<?php
$name = trim($c['first_name'] . ' ' . $c['last_name']);
$openDeals = array_filter($deals, static fn ($d) => $d['status'] === 'open');
$wonTotal = array_sum(array_map(static fn ($d) => $d['status'] === 'won' ? (float) $d['amount'] : 0, $deals));
?>
<?= partial('crm/record_layouts/_boot', ['entity' => 'contact', 'row' => $c + ['name' => $name, 'company_name' => $company['name'] ?? null], 'cfValues' => $cfValues ?? []]) ?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/contacts') ?>"><?= icon('back', 14) ?> Επαφές</a>
    </div>
</div>

<div class="record-hero card">
    <div class="record-hero-main">
        <?= avatar(['name' => $name, 'email' => $c['email'] ?: $name], 'avatar-xl') ?>
        <div>
            <h1><?= e($name) ?> <?= lifecycle_badge($c['lifecycle']) ?></h1>
            <p class="muted">
                <?= e($c['job_title'] ?: '') ?><?= $c['job_title'] && $company ? ' · ' : '' ?>
                <?php if ($company): ?><a href="<?= url("/crm/companies/{$company['id']}") ?>"><?= icon('building', 13) ?> <?= e($company['name']) ?></a><?php endif; ?>
            </p>
            <div class="record-quick">
                <?php if ($c['email']): ?><a class="btn btn-ghost btn-sm" href="mailto:<?= e($c['email']) ?>"><?= icon('mail', 14) ?> <?= e($c['email']) ?></a><?php endif; ?>
                <?php if ($c['mobile']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($c['mobile']) ?>"><?= icon('call', 14) ?> <?= e($c['mobile']) ?></a><?php endif; ?>
                <?php if ($c['phone']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($c['phone']) ?>"><?= icon('call', 14) ?> <?= e($c['phone']) ?></a><?php endif; ?>
                <?= App\Crm\Tags::chips($tags) ?>
                <?php if ($c['do_not_contact']): ?><span class="badge badge-danger">Να μην γίνεται επικοινωνία</span><?php endif; ?>
            </div>
        </div>
    </div>
    <div class="record-hero-actions">
        <?php if (can('crm.deals.create')): ?>
            <a class="btn btn-primary" href="<?= url('/crm/deals/create', ['contact_id' => $c['id'], 'company_id' => $c['company_id']]) ?>"><?= icon('target', 16) ?> Νέα ευκαιρία</a>
        <?php endif; ?>
        <?php if (can('crm.contacts.edit')): ?>
            <a class="btn btn-ghost" href="<?= url("/crm/contacts/{$c['id']}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
        <?php endif; ?>
        <div class="dropdown" data-dropdown>
            <button class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 16) ?></button>
            <div class="dropdown-menu">
                <?php if (can('crm.quotes.create')): ?><a href="<?= url('/crm/quotes/create', ['contact_id' => $c['id'], 'company_id' => $c['company_id']]) ?>"><?= icon('file', 16) ?> Νέα προσφορά</a><?php endif; ?>
                <?php if (can('crm.invoices.create')): ?><a href="<?= url('/crm/invoices/create', ['contact_id' => $c['id'], 'company_id' => $c['company_id']]) ?>"><?= icon('receipt', 16) ?> Νέο τιμολόγιο</a><?php endif; ?>
                <?php if (can('audit.view')): ?><a href="<?= url('/audit', ['entity' => 'contact', 'entity_id' => $c['id']]) ?>"><?= icon('activity', 16) ?> Ιστορικό αλλαγών</a><?php endif; ?>
                <?php if (can('crm.contacts.delete')): ?>
                    <hr>
                    <form method="post" action="<?= url("/crm/contacts/{$c['id']}/delete") ?>">
                        <?= csrf_field() ?>
                        <button class="danger" data-confirm="Διαγραφή της επαφής «<?= e($name) ?>»;"><?= icon('trash', 16) ?> Διαγραφή</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="mini-stats card">
    <div><strong><?= count($openDeals) ?></strong><span>Ανοιχτές ευκαιρίες</span></div>
    <div><strong><?= e(money_short(array_sum(array_column($openDeals, 'amount')))) ?></strong><span>Αξία pipeline</span></div>
    <div><strong><?= e(money_short($wonTotal)) ?></strong><span>Κερδισμένα</span></div>
    <div><strong><?= count($timeline['open']) ?></strong><span>Ανοιχτές εργασίες</span></div>
    <div><strong><?= e(time_ago($c['last_activity_at'])) ?></strong><span>Τελευταία επαφή</span></div>
</div>

<div class="grid grid-1-2">
    <div class="stack" data-rl-zone="info" data-rl-zone-label="Αριστερή στήλη">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Υπεύθυνος</dt><dd><?= $owner ? '<span class="owner-chip">' . avatar($owner, 'avatar-xs') . e($owner['name']) . '</span>' : '<span class="muted">—</span>' ?></dd>
                    <dt>Πηγή</dt><dd><?= App\Crm\Lists::badge($c['source_id']) ?></dd>
                    <dt>Lead score</dt><dd><span class="score-pill" style="--p:<?= (int) $c['lead_score'] ?>"><?= (int) $c['lead_score'] ?></span></dd>
                    <dt>Διεύθυνση</dt><dd><?= e(trim(($c['address'] ?? '') . ($c['city'] ? ', ' . $c['city'] : ''), ', ') ?: '—') ?></dd>
                    <dt>Γενέθλια</dt><dd><?= e(format_date($c['birthday'], 'd/m/Y')) ?></dd>
                    <dt>Δημιουργία</dt><dd><?= e(format_date($c['created_at'])) ?></dd>
                </dl>
                <?php if ($c['notes']): ?><div class="note-box mt"><?= nl2br(e($c['notes'])) ?></div><?php endif; ?>
            </div>
        </div>

        <?php if ($cfFields): ?>
            <div class="card">
                <div class="card-header"><h3>Επιπλέον πεδία</h3></div>
                <div class="card-body">
                    <dl class="kv">
                        <?php foreach ($cfFields as $f): ?>
                            <dt><?= e($f['label']) ?></dt><dd><?= App\Crm\CustomFields::display($f, $cfValues[$f['field_key']] ?? null) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($colleagues): ?>
            <div class="card">
                <div class="card-header"><h3>Συνάδελφοι στην <?= e($company['name']) ?></h3></div>
                <ul class="member-list card-body">
                    <?php foreach ($colleagues as $p): $pn = trim($p['first_name'] . ' ' . $p['last_name']); ?>
                        <li><a class="user-cell" href="<?= url("/crm/contacts/{$p['id']}") ?>"><?= avatar(['name' => $pn, 'email' => $p['email'] ?: $pn], 'avatar-sm') ?><span><strong><?= e($pn) ?></strong><small><?= e($p['job_title'] ?: $p['email'] ?: '') ?></small></span></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <div class="stack">
        <div class="tabs" data-tabs>
            <button data-tab="activity"><?= icon('check-square', 15) ?> Δραστηριότητες</button>
            <?php if (can('crm.deals.view')): ?><button data-tab="deals"><?= icon('target', 15) ?> Ευκαιρίες <span class="count"><?= count($deals) ?></span></button><?php endif; ?>
            <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?><button data-tab="documents"><?= icon('file', 15) ?> Έγγραφα <span class="count"><?= count($documents) ?></span></button><?php endif; ?>
            <?php if (can('files.view')): $fileCount = App\Files\Files::count('contact', (int) $c['id']); ?><button data-tab="files"><?= icon('paperclip', 15) ?> Αρχεία <span class="count" data-fb-count="contact:<?= (int) $c['id'] ?>"<?= $fileCount ? '' : ' hidden' ?>><?= $fileCount ?></span></button><?php endif; ?>
            <?php $ctTickets = App\Core\Modules::enabled('tickets') && can('tickets.view') ? App\Controllers\TicketController::forCustomer('contact_id', (int) $c['id']) : null; ?>
            <?php if ($ctTickets !== null): ?><button data-tab="tickets"><?= icon('inbox', 15) ?> Tickets <span class="count"><?= count($ctTickets) ?></span></button><?php endif; ?>
            <button data-tab="history"><?= icon('clock', 15) ?> Ιστορικό</button>
        </div>

        <div data-panel="activity" class="stack">
            <?php if (can('crm.activities.view')): ?>
                <?= partial('crm/partials/activity_panel', ['links' => ['contact_id' => $c['id'], 'company_id' => $c['company_id']], 'timeline' => $timeline]) ?>
            <?php else: ?>
                <div class="card"><div class="empty small"><p class="muted">Δεν έχετε δικαίωμα προβολής δραστηριοτήτων.</p></div></div>
            <?php endif; ?>
        </div>

        <?php if (can('crm.deals.view')): ?>
            <div data-panel="deals" hidden>
                <?= partial('crm/partials/deal_list', ['deals' => $deals, 'createParams' => ['contact_id' => $c['id'], 'company_id' => $c['company_id']]]) ?>
            </div>
        <?php endif; ?>

        <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?>
            <div data-panel="documents" hidden>
                <?= partial('crm/partials/document_list', ['documents' => $documents]) ?>
            </div>
        <?php endif; ?>

        <?php if (can('files.view')): ?>
            <div data-panel="files" class="card" hidden>
                <?= partial('files/_browser', ['type' => 'contact', 'id' => (int) $c['id']]) ?>
            </div>
        <?php endif; ?>
        <?php if ($ctTickets !== null): ?>
            <div data-panel="tickets" hidden><?= partial('tickets/_customer_tab', ['col' => 'contact_id', 'id' => (int) $c['id'], 'tickets' => $ctTickets]) ?></div>
        <?php endif; ?>
        <div data-panel="history" hidden>
            <?= partial('crm/partials/history', ['history' => $history]) ?>
        </div>
    </div>
</div>

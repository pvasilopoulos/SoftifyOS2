<?php
$did = (int) $d['id'];
$canEdit = can('crm.deals.edit');
$status = $d['status'];
$openStages = array_values(array_filter($stages, static fn ($s) => $s['kind'] === 'open'));
$currentIndex = null;
foreach ($openStages as $i => $s) {
    if ((int) $s['id'] === (int) $d['stage_id']) {
        $currentIndex = $i;
    }
}
$hasWon = (bool) array_filter($stages, static fn ($s) => $s['kind'] === 'won');
$hasLost = (bool) array_filter($stages, static fn ($s) => $s['kind'] === 'lost');
$contactName = $contact ? trim($contact['first_name'] . ' ' . $contact['last_name']) : null;
$overdue = $status === 'open' && $d['expected_close'] && $d['expected_close'] < date('Y-m-d');
$links = ['deal_id' => $did, 'contact_id' => $d['contact_id'], 'company_id' => $d['company_id']];
?>
<?= partial('crm/record_layouts/_boot', ['entity' => 'deal', 'row' => $d, 'cfValues' => $cfValues ?? []]) ?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/deals', ['pipeline' => $d['pipeline_id']]) ?>"><?= icon('back', 14) ?> Ευκαιρίες<?= $pipeline ? ' · ' . e($pipeline['name']) : '' ?></a>
    </div>
</div>

<div class="record-hero card deal-hero is-<?= e($status) ?>">
    <div class="record-hero-main">
        <span class="deal-hero-icon"><?= icon('target', 28) ?></span>
        <div>
            <h1>
                <?= e($d['title']) ?>
                <?php if ($status === 'won'): ?><span class="badge badge-success"><?= icon('check', 12) ?> Κερδισμένη</span>
                <?php elseif ($status === 'lost'): ?><span class="badge badge-danger"><?= icon('x', 12) ?> Χαμένη</span>
                <?php else: ?><span class="badge badge-info"><span class="dot"></span>Ανοιχτή</span><?php endif; ?>
                <?= priority_badge($d['priority']) ?>
            </h1>
            <div class="deal-hero-amount money"><?= e(money($d['amount'], $d['currency'])) ?></div>
            <div class="record-quick">
                <?php if ($company): ?><a class="btn btn-ghost btn-sm" href="<?= url("/crm/companies/{$company['id']}") ?>"><?= icon('building', 14) ?> <?= e($company['name']) ?></a><?php endif; ?>
                <?php if ($contact): ?><a class="btn btn-ghost btn-sm" href="<?= url("/crm/contacts/{$contact['id']}") ?>"><?= icon('user', 14) ?> <?= e($contactName) ?></a><?php endif; ?>
                <?php if ($rotting): ?><span class="rot-badge" title="Χωρίς αλλαγή σταδίου για <?= (int) $rotting ?> ημέρες"><?= icon('clock', 12) ?> Αδρανής <?= (int) $rotting ?> ημ.</span><?php endif; ?>
                <?= App\Crm\Tags::chips($tags) ?>
            </div>
        </div>
    </div>
    <div class="record-hero-actions">
        <?php if ($canEdit && $status === 'open'): ?>
            <?php if ($hasWon): ?>
                <form method="post" action="<?= url("/crm/deals/{$did}/won") ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-won"><?= icon('check', 16) ?> Κερδισμένη</button>
                </form>
            <?php endif; ?>
            <?php if ($hasLost): ?>
                <button type="button" class="btn btn-lost" data-modal-open="#lost-modal"><?= icon('x', 16) ?> Χαμένη</button>
            <?php endif; ?>
        <?php elseif ($canEdit): ?>
            <form method="post" action="<?= url("/crm/deals/{$did}/reopen") ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" data-confirm="Να ανοίξει ξανά η ευκαιρία στο πρώτο στάδιο;"><?= icon('refresh', 16) ?> Επαναφορά</button>
            </form>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <a class="btn btn-ghost" href="<?= url("/crm/deals/{$did}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
        <?php endif; ?>
        <div class="dropdown" data-dropdown>
            <button class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 16) ?></button>
            <div class="dropdown-menu">
                <?php if (can('crm.quotes.create')): ?><a href="<?= url('/crm/quotes/create', ['deal_id' => $did]) ?>"><?= icon('file', 16) ?> Νέα προσφορά</a><?php endif; ?>
                <?php if (can('crm.invoices.create')): ?><a href="<?= url('/crm/invoices/create', ['deal_id' => $did]) ?>"><?= icon('receipt', 16) ?> Νέο τιμολόγιο</a><?php endif; ?>
                <?php if (can('audit.view')): ?><a href="<?= url('/audit', ['entity' => 'deal', 'entity_id' => $did]) ?>"><?= icon('activity', 16) ?> Ιστορικό αλλαγών</a><?php endif; ?>
                <a href="<?= url('/crm/deals', ['pipeline' => $d['pipeline_id']]) ?>"><?= icon('columns', 16) ?> Προβολή στον πίνακα</a>
                <?php if (can('crm.deals.delete')): ?>
                    <hr>
                    <form method="post" action="<?= url("/crm/deals/{$did}/delete") ?>">
                        <?= csrf_field() ?>
                        <button class="danger" data-confirm="Διαγραφή της ευκαιρίας «<?= e($d['title']) ?>»;"><?= icon('trash', 16) ?> Διαγραφή</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card stage-track-card">
    <ol class="stage-track" aria-label="Στάδια pipeline">
        <?php foreach ($openStages as $i => $s):
            $state = $status === 'won' ? 'done' : ($currentIndex === null ? '' : ($i < $currentIndex ? 'done' : ($i === $currentIndex && $status === 'open' ? 'current' : '')));
            $isCurrent = $status === 'open' && (int) $s['id'] === (int) $d['stage_id'];
            ?>
            <li class="stage-step <?= $state ?>" style="--c:<?= e($s['color']) ?>">
                <?php if ($canEdit && !$isCurrent): ?>
                    <form method="post" action="<?= url("/crm/deals/{$did}/move") ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="stage_id" value="<?= (int) $s['id'] ?>">
                        <button title="Μετακίνηση στο «<?= e($s['name']) ?>» (<?= (int) $s['probability'] ?>%)"<?= $status !== 'open' ? ' data-confirm="Να ανοίξει ξανά η ευκαιρία στο στάδιο «' . e($s['name']) . '»;"' : '' ?>><span><?= e($s['name']) ?></span><small><?= (int) $s['probability'] ?>%</small></button>
                    </form>
                <?php else: ?>
                    <span class="stage-static" <?= $isCurrent ? 'aria-current="step"' : '' ?>><span><?= e($s['name']) ?></span><small><?= (int) $s['probability'] ?>%</small></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        <?php if ($status !== 'open'): ?>
            <li class="stage-step final is-<?= e($status) ?>"><span class="stage-static"><span><?= icon($status === 'won' ? 'check' : 'x', 13) ?> <?= e($stage['name']) ?></span><small><?= e(format_date($d['closed_at'], 'd/m/Y')) ?></small></span></li>
        <?php endif; ?>
    </ol>
    <?php if ($status === 'lost'): ?>
        <div class="lost-info">
            <?= icon('alert', 16) ?>
            <div>
                <strong>Λόγος απώλειας:</strong> <?= $d['lost_reason_id'] ? App\Crm\Lists::badge($d['lost_reason_id']) : '<span class="muted">—</span>' ?>
                <?php if ($d['lost_note']): ?><div class="muted small mt-sm"><?= e($d['lost_note']) ?></div><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="mini-stats sales-stats card">
    <div><strong class="money"><?= e(money_short($d['amount'], $d['currency'])) ?></strong><span>Ποσό</span></div>
    <div><strong><?= (int) $probability ?>%</strong><span>Πιθανότητα<?= $d['probability'] === null ? ' σταδίου' : '' ?></span></div>
    <div><strong class="money"><?= e(money_short($weighted, $d['currency'])) ?></strong><span>Σταθμισμένη αξία</span></div>
    <div><strong><?= (int) $ageDays ?></strong><span>Ημέρες από δημιουργία</span></div>
    <div><strong class="<?= $rotting ? 'text-danger' : '' ?>"><?= (int) $stageDays ?></strong><span>Ημέρες στο στάδιο</span></div>
</div>

<div class="grid grid-1-2">
    <div class="stack" data-rl-zone="info" data-rl-zone-label="Αριστερή στήλη">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Pipeline</dt><dd><?= e($pipeline['name'] ?? '—') ?></dd>
                    <dt>Στάδιο</dt><dd><?= color_badge($stage['name'], $stage['color']) ?></dd>
                    <dt>Πελάτης</dt><dd><?= $company ? '<a href="' . url("/crm/companies/{$company['id']}") . '">' . e($company['name']) . '</a>' : '<span class="muted">—</span>' ?></dd>
                    <?php if (!empty($branch)): ?>
                        <dt>Υποκατάστημα</dt><dd><a href="<?= url("/crm/branches/{$branch['id']}") ?>"><?= e($branch['name']) ?></a><?php if ($branch['trade_name']): ?> <span class="trade-name">«<?= e($branch['trade_name']) ?>»</span><?php endif; ?><?php if ($branch['city']): ?> <span class="muted small">· <?= e($branch['city']) ?></span><?php endif; ?></dd>
                    <?php endif; ?>
                    <dt>Επαφή</dt><dd>
                        <?php if ($contact): ?>
                            <a href="<?= url("/crm/contacts/{$contact['id']}") ?>"><?= e($contactName) ?></a>
                            <?php if ($contact['job_title']): ?><span class="muted small">· <?= e($contact['job_title']) ?></span><?php endif; ?>
                            <?php if ($contact['email']): ?><br><a class="small" href="mailto:<?= e($contact['email']) ?>"><?= e($contact['email']) ?></a><?php endif; ?>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </dd>
                    <dt>Υπεύθυνος</dt><dd><?= $owner ? '<span class="owner-chip">' . avatar($owner, 'avatar-xs') . e($owner['name']) . '</span>' : '<span class="muted">—</span>' ?></dd>
                    <dt>Πηγή</dt><dd><?= App\Crm\Lists::badge($d['source_id']) ?></dd>
                    <dt>Αναμ. κλείσιμο</dt><dd class="<?= $overdue ? 'text-danger' : '' ?>"><?= e(format_date($d['expected_close'], 'd/m/Y')) ?><?= $overdue ? ' · έχει παρέλθει' : '' ?></dd>
                    <dt>Πιθανότητα</dt><dd><?= (int) $probability ?>%<?= $d['probability'] === null ? ' <span class="muted small">(του σταδίου)</span>' : ' <span class="muted small">(χειροκίνητη)</span>' ?></dd>
                    <dt>Σταθμισμένη αξία</dt><dd class="money"><?= e(money($weighted, $d['currency'])) ?></dd>
                    <dt>Ηλικία</dt><dd><?= (int) $ageDays ?> ημέρες</dd>
                    <dt>Στο τρέχον στάδιο</dt><dd><?= (int) $stageDays ?> ημέρες</dd>
                    <dt>Δημιουργία</dt><dd><?= e(format_date($d['created_at'])) ?></dd>
                    <?php if ($d['closed_at']): ?><dt>Κλείσιμο</dt><dd><?= e(format_date($d['closed_at'])) ?></dd><?php endif; ?>
                </dl>
                <?php if ($d['description']): ?><div class="note-box mt"><?= nl2br(e($d['description'])) ?></div><?php endif; ?>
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
    </div>

    <div class="stack">
        <div class="tabs" data-tabs>
            <button data-tab="activity"><?= icon('check-square', 15) ?> Δραστηριότητες <span class="count"><?= count($timeline['open']) ?></span></button>
            <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?><button data-tab="documents"><?= icon('file', 15) ?> Προσφορές & τιμολόγια <span class="count"><?= count($documents) ?></span></button><?php endif; ?>
            <?php if (can('files.view')): $fileCount = App\Files\Files::count('deal', $did); ?><button data-tab="files"><?= icon('paperclip', 15) ?> Αρχεία <span class="count" data-fb-count="deal:<?= $did ?>"<?= $fileCount ? '' : ' hidden' ?>><?= $fileCount ?></span></button><?php endif; ?>
            <button data-tab="history"><?= icon('clock', 15) ?> Ιστορικό</button>
        </div>

        <div data-panel="activity" class="stack">
            <?php if (can('crm.activities.view')): ?>
                <?= partial('crm/partials/activity_panel', ['links' => $links, 'timeline' => $timeline]) ?>
            <?php else: ?>
                <div class="card"><div class="empty small"><p class="muted">Δεν έχετε δικαίωμα προβολής δραστηριοτήτων.</p></div></div>
            <?php endif; ?>
        </div>

        <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?>
            <div data-panel="documents" class="stack" hidden>
                <?php if (can('crm.quotes.create') || can('crm.invoices.create')): ?>
                    <div class="panel-actions">
                        <?php if (can('crm.quotes.create')): ?><a class="btn btn-primary btn-sm" href="<?= url('/crm/quotes/create', ['deal_id' => $did]) ?>"><?= icon('file', 14) ?> Νέα προσφορά</a><?php endif; ?>
                        <?php if (can('crm.invoices.create')): ?><a class="btn btn-ghost btn-sm" href="<?= url('/crm/invoices/create', ['deal_id' => $did]) ?>"><?= icon('receipt', 14) ?> Νέο τιμολόγιο</a><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?= partial('crm/partials/document_list', ['documents' => $documents]) ?>
            </div>
        <?php endif; ?>

        <?php if (can('files.view')): ?>
            <div data-panel="files" class="card" hidden>
                <?= partial('files/_browser', ['type' => 'deal', 'id' => $did]) ?>
            </div>
        <?php endif; ?>
        <div data-panel="history" hidden>
            <?= partial('crm/partials/history', ['history' => $history]) ?>
        </div>
    </div>
</div>

<?php if ($canEdit && $status === 'open' && $hasLost): ?>
    <?= partial('crm/deals/_lost_modal', ['lostReasons' => $lostReasons, 'action' => url("/crm/deals/{$did}/lost"), 'dealTitle' => $d['title']]) ?>
    <?php if (error_for('lost_reason_id')): ?><span data-auto-open="#lost-modal" hidden></span><?php endif; ?>
<?php endif; ?>

<?php
$cid = (int) $co['id'];
$openDeals = array_filter($deals, static fn ($d) => $d['status'] === 'open');
$openValue = array_sum(array_map(static fn ($d) => (float) $d['amount'], $openDeals));
$wonTotal = array_sum(array_map(static fn ($d) => $d['status'] === 'won' ? (float) $d['amount'] : 0, $deals));
$address = trim(implode(', ', array_filter([$co['address'], trim(($co['postal_code'] ?? '') . ' ' . ($co['city'] ?? '')), App\Crm\Lists::label($co['region_id'] ?? null), $co['country']])));
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/companies') ?>"><?= icon('back', 14) ?> Πελάτες</a>
    </div>
</div>

<div class="record-hero card">
    <div class="record-hero-main">
        <span class="company-avatar xl" style="--c:<?= e(avatar_color($co['name'])) ?>"><?= e(initials($co['name'])) ?></span>
        <div>
            <h1><?= e($co['name']) ?> <?= $co['industry_id'] ? App\Crm\Lists::badge($co['industry_id']) : '' ?></h1>
            <?php if (!empty($co['trade_name'])): ?><p class="trade-name">«<?= e($co['trade_name']) ?>»</p><?php endif; ?>
            <p class="muted">
                <?= $co['vat_number'] ? 'ΑΦΜ <span class="mono">' . e($co['vat_number']) . '</span>' : '' ?><?= $co['vat_number'] && $co['tax_office'] ? ' · ' : '' ?><?= e($co['tax_office'] ?: '') ?>
                <?= ($co['vat_number'] || $co['tax_office']) && $co['city'] ? ' · ' : '' ?><?= $co['city'] ? icon('globe', 12) . ' ' . e($co['city']) : '' ?>
            </p>
            <div class="record-quick">
                <?php if ($co['email']): ?><a class="btn btn-ghost btn-sm" href="mailto:<?= e($co['email']) ?>"><?= icon('mail', 14) ?> <?= e($co['email']) ?></a><?php endif; ?>
                <?php if ($co['phone']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($co['phone']) ?>"><?= icon('call', 14) ?> <?= e($co['phone']) ?></a><?php endif; ?>
                <?php if (!empty($co['mobile'])): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($co['mobile']) ?>" title="Κινητό"><?= icon('phone', 14) ?> <?= e($co['mobile']) ?></a><?php endif; ?>
                <?php if ($co['website']): ?><a class="btn btn-ghost btn-sm" href="<?= e($co['website']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link', 14) ?> <?= e(preg_replace('#^https?://(www\.)?#i', '', rtrim($co['website'], '/'))) ?></a><?php endif; ?>
                <?= App\Crm\Tags::chips($tags) ?>
            </div>
        </div>
    </div>
    <div class="record-hero-actions">
        <?php if (can('crm.deals.create')): ?>
            <a class="btn btn-primary" href="<?= url('/crm/deals/create', ['company_id' => $cid]) ?>"><?= icon('target', 16) ?> Νέα ευκαιρία</a>
        <?php endif; ?>
        <?php if (can('crm.companies.edit')): ?>
            <a class="btn btn-ghost" href="<?= url("/crm/companies/{$cid}/edit") ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
            <?php if (App\Integrations\Registry::available()): ?>
                <a class="btn btn-ghost" href="<?= url("/crm/companies/{$cid}/registry") ?>" title="Σύγκριση και ενημέρωση από ΑΑΔΕ / ΓΕΜΗ"><?= icon('refresh', 16) ?> ΑΑΔΕ / ΓΕΜΗ</a>
            <?php endif; ?>
        <?php endif; ?>
        <div class="dropdown" data-dropdown>
            <button class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 16) ?></button>
            <div class="dropdown-menu">
                <?php if (can('crm.contacts.create')): ?><a href="<?= url('/crm/contacts/create', ['company_id' => $cid]) ?>"><?= icon('user', 16) ?> Νέα επαφή</a><?php endif; ?>
                <?php if (can('crm.quotes.create')): ?><a href="<?= url('/crm/quotes/create', ['company_id' => $cid]) ?>"><?= icon('file', 16) ?> Νέα προσφορά</a><?php endif; ?>
                <?php if (can('crm.invoices.create')): ?><a href="<?= url('/crm/invoices/create', ['company_id' => $cid]) ?>"><?= icon('receipt', 16) ?> Νέο τιμολόγιο</a><?php endif; ?>
                <?php if (can('audit.view')): ?><a href="<?= url('/audit', ['entity' => 'company', 'entity_id' => $cid]) ?>"><?= icon('activity', 16) ?> Ιστορικό αλλαγών</a><?php endif; ?>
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

<div class="mini-stats sales-stats card">
    <div><strong><?= (int) $contactCount ?></strong><span>Επαφές</span></div>
    <div><strong><?= e(money_short($openValue)) ?></strong><span><?= count($openDeals) ?> ανοιχτές ευκαιρίες</span></div>
    <div><strong class="text-success"><?= e(money_short($wonTotal)) ?></strong><span>Κερδισμένα</span></div>
    <div><strong><?= count($timeline['open']) ?></strong><span>Ανοιχτές δραστηριότητες</span></div>
</div>

<?php if (App\Integrations\Claude::available()): ?>
    <div class="card ai-card" data-ai-company="<?= (int) $cid ?>" data-ai-url="<?= e(url('/ai/company/' . (int) $cid)) ?>" data-ai-activity="<?= e(url('/crm/activities')) ?>">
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

<div class="grid grid-1-2">
    <div class="stack">
        <div class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Υπεύθυνος</dt><dd><?= $owner ? '<span class="owner-chip">' . avatar($owner, 'avatar-xs') . e($owner['name']) . '</span>' : '<span class="muted">—</span>' ?></dd>
                    <dt>Κλάδος</dt><dd><?= App\Crm\Lists::badge($co['industry_id']) ?></dd>
                    <dt>Πηγή</dt><dd><?= App\Crm\Lists::badge($co['source_id']) ?></dd>
                    <dt>ΑΦΜ / ΔΟΥ</dt><dd><?= e(trim(($co['vat_number'] ?? '') . ($co['tax_office'] ? ' · ' . $co['tax_office'] : ''), ' ·') ?: '—') ?></dd>
                    <dt>Διεύθυνση</dt><dd><?= e($address ?: '—') ?></dd>
                    <dt>Νομός</dt><dd><?= !empty($co['region_id']) ? e(App\Crm\Lists::label($co['region_id']) ?? '—') : '<span class="muted">—</span>' ?></dd>
                    <dt>Επικοινωνία</dt><dd><?php $tels = array_filter(['Τηλ. ' => $co['phone'], 'Κιν. ' => $co['mobile'] ?? null]); ?><?= $tels || $co['email'] ? implode('<br>', array_merge(array_map(static fn ($k, $v) => e($k) . '<a href="tel:' . e($v) . '">' . e($v) . '</a>', array_keys($tels), $tels), $co['email'] ? ['<a href="mailto:' . e($co['email']) . '">' . e($co['email']) . '</a>'] : [])) : '<span class="muted">—</span>' ?></dd>
                    <dt>Εργαζόμενοι</dt><dd><?= $co['employees'] !== null ? e(number_el($co['employees'])) : '<span class="muted">—</span>' ?></dd>
                    <dt>Ετήσιος τζίρος</dt><dd><?= $co['annual_revenue'] !== null ? '<span class="money">' . e(money($co['annual_revenue'])) . '</span>' : '<span class="muted">—</span>' ?></dd>
                    <dt>Δημιουργία</dt><dd><?= e(format_date($co['created_at'])) ?></dd>
                </dl>
                <?php if ($co['description']): ?><div class="note-box mt"><?= nl2br(e($co['description'])) ?></div><?php endif; ?>
            </div>
        </div>

        <?php if ($co['gemi_number'] || $co['legal_form'] || $co['kad_code'] || $co['registry_synced_at']): ?>
            <div class="card">
                <div class="card-header">
                    <h3><?= icon('database', 16) ?> Μητρώο</h3>
                    <?php if ($co['registry_synced_at']): ?>
                        <span class="badge <?= $co['registry_active'] === null ? 'badge-muted' : ((int) $co['registry_active'] ? 'badge-success' : 'badge-danger') ?>"><?= $co['registry_active'] === null ? 'Άγνωστη κατάσταση' : ((int) $co['registry_active'] ? 'Ενεργή' : 'Ανενεργή') ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Αρ. ΓΕΜΗ</dt><dd class="mono"><?= e($co['gemi_number'] ?: '—') ?></dd>
                        <dt>Νομική μορφή</dt><dd><?= e($co['legal_form'] ?: '—') ?></dd>
                        <dt>Κύριος ΚΑΔ</dt><dd><?= $co['kad_code'] ? '<span class="mono">' . e($co['kad_code']) . '</span>' . ($co['kad_descr'] ? '<br><small class="muted">' . e($co['kad_descr']) . '</small>' : '') : '<span class="muted">—</span>' ?></dd>
                        <?php if ($co['registry_status']): ?><dt>Κατάσταση</dt><dd><?= e($co['registry_status']) ?></dd><?php endif; ?>
                        <?php if ($co['start_date']): ?><dt>Έναρξη / σύσταση</dt><dd><?= e(format_date($co['start_date'], 'd/m/Y')) ?></dd><?php endif; ?>
                        <?php if ($co['stop_date']): ?><dt>Διακοπή</dt><dd class="text-danger"><?= e(format_date($co['stop_date'], 'd/m/Y')) ?></dd><?php endif; ?>
                        <dt>Τελ. έλεγχος</dt><dd><?= $co['registry_synced_at'] ? e(format_date($co['registry_synced_at'])) : '<span class="muted">ποτέ</span>' ?></dd>
                    </dl>
                </div>
            </div>
        <?php endif; ?>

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
            <button data-tab="branches"><?= icon('building', 15) ?> Υποκαταστήματα <span class="count"><?= count($branches) ?></span></button>
            <?php if (can('crm.contacts.view')): ?><button data-tab="contacts"><?= icon('users', 15) ?> Επαφές <span class="count"><?= (int) $contactCount ?></span></button><?php endif; ?>
            <?php if (can('crm.deals.view')): ?><button data-tab="deals"><?= icon('target', 15) ?> Ευκαιρίες <span class="count"><?= count($deals) ?></span></button><?php endif; ?>
            <button data-tab="activity"><?= icon('check-square', 15) ?> Δραστηριότητες<?php if ($acts): ?> <span class="count<?= $acts['stats']['overdue'] ? ' count-danger' : '' ?>"><?= (int) $acts['stats']['open'] ?></span><?php endif; ?></button>
            <?php if (can_any(['crm.quotes.view', 'crm.invoices.view'])): ?><button data-tab="documents"><?= icon('file', 15) ?> Έγγραφα <span class="count"><?= count($documents) ?></span></button><?php endif; ?>
            <?php if (can('files.view')): $fileCount = App\Files\Files::count('company', $cid); ?><button data-tab="files"><?= icon('paperclip', 15) ?> Αρχεία <span class="count" data-fb-count="company:<?= $cid ?>"<?= $fileCount ? '' : ' hidden' ?>><?= $fileCount ?></span></button><?php endif; ?>
            <button data-tab="history"><?= icon('clock', 15) ?> Ιστορικό</button>
        </div>

            <div data-panel="branches" class="stack">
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
        <div data-panel="history" hidden>
            <?= partial('crm/partials/history', ['history' => $history]) ?>
        </div>
    </div>
</div>

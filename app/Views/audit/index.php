<?php
/** @var array $page, array $stats, array $days, array $actions, array $entities, array $users, array $resolved, ?string $entityName */
use App\Controllers\AuditController as AC;

require_once __DIR__ . '/_helpers.php';
$g = $_GET;
$link = static fn (array $set) => url('/audit', array_filter(array_merge($g, $set, ['page' => null]), static fn ($v) => $v !== null && $v !== '' && $v !== []));
$sevSel = array_values(array_intersect((array) ($g['sev'] ?? []), array_keys(AC::SEVERITIES)));
$range = (string) ($g['range'] ?? '');
$hasFilters = (bool) array_filter(array_intersect_key($g, array_flip(['user', 'action', 'cat', 'sev', 'from', 'to', 'range', 'q', 'entity', 'ip', 'request', 'session', 'views'])));
$cat = static fn (string $action) => explode('.', $action)[0];
$maxDay = max([1, ...array_values(array_map(static fn ($d) => (int) $d["n"], $days))]);
$active = []; // ενεργά «ειδικά» φίλτρα ως chips
foreach (['ip' => 'IP', 'request' => 'Αίτημα', 'session' => 'Συνεδρία'] as $k => $l) {
    if (!empty($g[$k])) {
        $active[] = [$l . ': ' . $g[$k], $link([$k => null])];
    }
}
?>
<div class="page-header">
    <div>
        <h1>Καταγραφή ενεργειών</h1>
        <p class="subtitle">Ποιος έκανε τι, πότε, σε ποια εγγραφή και από πού — με κάθε αλλαγή πεδίου πριν και μετά.</p>
    </div>
    <div class="actions">
        <?php if (can('audit.export')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= e(url('/audit/export', $g)) ?>" title="Εξαγωγή CSV" aria-label="Εξαγωγή CSV"><?= icon('download', 16) ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if (App\Integrations\Claude::available() && App\Core\Tenant::id()): ?>
<div class="card au-ai" data-au-ai data-url="<?= e(url('/audit/ai/analyze', $g)) ?>">
    <div class="au-ai-bar">
        <span class="au-ai-logo"><?= icon('sparkles', 16) ?></span>
        <form class="au-ai-ask" data-au-ai-ask>
            <input class="input" name="q" maxlength="500" placeholder="Ρώτα την καταγραφή, π.χ. «ποιος άλλαξε τιμές προϊόντων αυτή την εβδομάδα;»" aria-label="Ερώτηση στην καταγραφή με AI">
            <button class="btn btn-ghost" type="submit">Ρώτα</button>
        </form>
        <button type="button" class="btn ai-btn au-ai-analyze" data-au-ai-analyze><?= icon('sparkles', 15) ?> <?= $hasFilters ? 'Ανάλυση αποτελεσμάτων' : 'Ανάλυση 7 ημερών' ?></button>
    </div>
    <div class="au-ai-out" data-au-ai-out hidden></div>
</div>
<?php endif; ?>

<?php if ($entityName): ?>
    <div class="au-entity card">
        <?= icon('activity', 18) ?>
        <div><strong>Ιστορικό: <?= e($entityName) ?></strong><small class="muted">Όλες οι ενέργειες και αλλαγές αυτής της εγγραφής, συμπεριλαμβανομένων των προβολών.</small></div>
        <?php if (isset(AC::ENTITY_URLS[$g['entity']]) && ctype_digit((string) $g['entity_id'])): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url(sprintf(AC::ENTITY_URLS[$g['entity']], $g['entity_id']))) ?>">Άνοιγμα εγγραφής</a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($link(['entity' => null, 'entity_id' => null])) ?>"><?= icon('x', 14) ?></a>
    </div>
<?php endif; ?>

<div class="au-kpis">
    <a class="au-kpi" href="<?= e(url('/audit', ['range' => 'today'])) ?>">
        <span class="au-kpi-label">Σήμερα</span><strong><?= number_format((int) ($stats['today'] ?? 0), 0, ',', '.') ?></strong><small>ενέργειες από <?= $ut = (int) ($stats["users_today"] ?? 0) ?> <?= $ut === 1 ? "χρήστη" : "χρήστες" ?></small>
    </a>
    <a class="au-kpi <?= (int) ($stats['alerts'] ?? 0) ? 'is-warn' : '' ?>" href="<?= e(url('/audit', ['range' => '7d', 'sev' => ['warning', 'critical']])) ?>">
        <span class="au-kpi-label">Προειδοποιήσεις</span><strong><?= (int) ($stats['alerts'] ?? 0) ?></strong><small>κρίσιμες ή προειδοποιήσεις, 7 ημέρες</small>
    </a>
    <a class="au-kpi <?= (int) ($stats['failed'] ?? 0) ? 'is-bad' : '' ?>" href="<?= e(url('/audit', ['cat' => 'auth', 'q' => 'failed', 'range' => '7d'])) ?>">
        <span class="au-kpi-label">Αποτυχημένες συνδέσεις</span><strong><?= (int) ($stats['failed'] ?? 0) ?></strong><small>τελευταίες 24 ώρες</small>
    </a>
    <a class="au-kpi" href="<?= e(url('/audit', ['cat' => 'data', 'range' => '30d'])) ?>">
        <span class="au-kpi-label">Αλλαγές δεδομένων</span><strong><?= number_format((int) ($stats['changes'] ?? 0), 0, ',', '.') ?></strong><small>με λεπτομέρειες πριν / μετά, 30 ημέρες</small>
    </a>
    <div class="au-kpi au-spark" role="img" aria-label="Ενέργειες ανά ημέρα, τελευταίες 14 ημέρες">
        <span class="au-kpi-label">14 ημέρες</span>
        <div class="au-bars">
            <?php for ($i = 13; $i >= 0; $i--):
                $d = date('Y-m-d', strtotime("-{$i} days"));
                $n = (int) ($days[$d]['n'] ?? 0);
                $w = (int) ($days[$d]['w'] ?? 0); ?>
                <a href="<?= e(url('/audit', ['from' => $d, 'to' => $d])) ?>" title="<?= e(date('d/m', strtotime($d)) . ': ' . $n . ' ενέργειες' . ($w ? ", {$w} προειδοποιήσεις" : '')) ?>">
                    <i style="height:<?= $n ? max(8, (int) round($n / $maxDay * 100)) : 3 ?>%"<?= $w ? ' class="has-warn"' : '' ?>></i>
                </a>
            <?php endfor; ?>
        </div>
    </div>
</div>

<div class="card au-card">
    <form class="au-filters" method="get" action="<?= url('/audit') ?>">
        <?php foreach (['entity', 'entity_id', 'ip', 'request', 'session'] as $k): if (!empty($g[$k])): ?>
            <input type="hidden" name="<?= $k ?>" value="<?= e($g[$k]) ?>">
        <?php endif; endforeach; ?>
        <div class="au-filter-row">
            <div class="search-box au-search">
                <?= icon('search', 16) ?>
                <input class="input" type="search" name="q" value="<?= e($g['q'] ?? '') ?>" placeholder="Περιγραφή, εγγραφή, IP, URL, τιμή πεδίου…" data-autosubmit-delay>
            </div>
            <div class="au-seg" role="group" aria-label="Περίοδος">
                <?php foreach (['' => 'Όλα', 'today' => 'Σήμερα', '7d' => '7 ημ.', '30d' => '30 ημ.'] as $rk => $rl): ?>
                    <a href="<?= e($link(['range' => $rk ?: null, 'from' => null, 'to' => null])) ?>" class="<?= $range === $rk && empty($g['from']) && empty($g['to']) ? 'active' : '' ?>"><?= $rl ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="au-filter-row">
            <select class="input" name="user" data-autosubmit aria-label="Χρήστης">
                <option value="">Όλοι οι χρήστες</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>" <?= (int) ($g['user'] ?? 0) === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="input" name="cat" data-autosubmit aria-label="Κατηγορία">
                <option value="">Όλες οι κατηγορίες</option>
                <?php foreach (AC::CATEGORIES as $ck => [$cl]): ?>
                    <option value="<?= e($ck) ?>" <?= ($g['cat'] ?? '') === $ck ? 'selected' : '' ?>><?= e($cl) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="input" name="action" data-autosubmit aria-label="Ενέργεια">
                <option value="">Όλες οι ενέργειες</option>
                <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= ($g['action'] ?? '') === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
            </select>
            <select class="input" name="entity" data-autosubmit aria-label="Τύπος εγγραφής">
                <option value="">Όλες οι εγγραφές</option>
                <?php foreach ($entities as $en): ?><option value="<?= e($en) ?>" <?= ($g['entity'] ?? '') === $en ? 'selected' : '' ?>><?= e(AC::ENTITY_LABELS[$en] ?? $en) ?></option><?php endforeach; ?>
            </select>
            <input class="input" type="date" name="from" value="<?= e($g['from'] ?? '') ?>" title="Από" aria-label="Από" data-autosubmit>
            <input class="input" type="date" name="to" value="<?= e($g['to'] ?? '') ?>" title="Έως" aria-label="Έως" data-autosubmit>
        </div>
        <div class="au-filter-row au-sev">
            <?php foreach (AC::SEVERITIES as $sk => $sl): ?>
                <label class="au-chip sev-<?= $sk ?>"><input type="checkbox" name="sev[]" value="<?= $sk ?>" <?= in_array($sk, $sevSel, true) ? 'checked' : '' ?> data-autosubmit><span><i></i><?= e($sl) ?></span></label>
            <?php endforeach; ?>
            <label class="au-chip"><input type="checkbox" name="views" value="1" <?= !empty($g['views']) ? 'checked' : '' ?> data-autosubmit><span><?= icon('eye', 13) ?> Με προβολές εγγραφών</span></label>
            <?php foreach ($active as [$al, $ah]): ?>
                <a class="au-chip is-on" href="<?= e($ah) ?>"><span><?= e($al) ?> <?= icon('x', 12) ?></span></a>
            <?php endforeach; ?>
            <span class="au-count muted"><?= number_format((int) $page['total'], 0, ',', '.') ?> εγγραφές</span>
            <?php if ($hasFilters): ?><a class="btn btn-ghost btn-sm" href="<?= url('/audit') ?>"><?= icon('x', 14) ?> Καθαρισμός</a><?php endif; ?>
        </div>
    </form>

    <div class="au-timeline">
        <?php $lastDay = null;
        foreach ($page['items'] as $a):
            $day = substr((string) $a['created_at'], 0, 10);
            if ($day !== $lastDay): $lastDay = $day; ?>
                <h3 class="au-day"><?= e(au_day_label($day)) ?></h3>
            <?php endif;
            $c = $cat((string) $a['action']);
            [$catLabel, $catIcon] = AC::CATEGORIES[$c] ?? [$c, 'activity'];
            $meta = $a['meta'] ? (json_decode((string) $a['meta'], true) ?: []) : [];
            $changes = is_array($meta['changes'] ?? null) ? $meta['changes'] : [];
            $fields = is_array($meta['fields'] ?? null) ? $meta['fields'] : [];
            $related = is_array($meta['related'] ?? null) ? $meta['related'] : [];
            $other = array_diff_key($meta, ['changes' => 1, 'fields' => 1, 'related' => 1]);
            $nChanges = count($changes) + array_sum(array_map(static fn ($r) => $r['op'] === 'update' ? count((array) ($r['changes'] ?? [])) : 1, $related));
            $eLabel = AC::ENTITY_LABELS[$a['entity_type'] ?? ''] ?? $a['entity_type'];
            $eUrl = isset(AC::ENTITY_URLS[$a['entity_type'] ?? '']) && ctype_digit((string) $a['entity_id']) && $a['action'] !== 'data.deleted' && !str_ends_with((string) $a['action'], '_deleted')
                ? url(sprintf(AC::ENTITY_URLS[$a['entity_type']], $a['entity_id'])) : null;
            ?>
            <details class="au-ev sev-<?= e($a['severity'] ?? 'info') ?>">
                <summary>
                    <time class="au-time" datetime="<?= e($a['created_at']) ?>"><?= e(date('H:i', strtotime((string) $a['created_at']))) ?><small><?= e(date(':s', strtotime((string) $a['created_at']))) ?></small></time>
                    <span class="au-ic cat-<?= e($c) ?>" title="<?= e($catLabel) ?>"><?= icon($catIcon, 15) ?></span>
                    <div class="au-main">
                        <div class="au-desc"><?= e($a['description'] ?: $a['action']) ?>
                            <?php if ($nChanges): ?><span class="au-badge"><?= $nChanges ?> <?= $nChanges === 1 ? 'αλλαγή' : 'αλλαγές' ?></span><?php endif; ?>
                            <?php if (($a['severity'] ?? 'info') !== 'info'): ?><span class="au-sev-tag"><?= e(AC::SEVERITIES[$a['severity']] ?? $a['severity']) ?></span><?php endif; ?>
                        </div>
                        <div class="au-sub">
                            <?php if ($a['user_name']): ?>
                                <span class="au-user"><?= avatar(['name' => $a['user_name'], 'email' => $a['user_email']], 'avatar-xs') ?><?= e($a['user_name']) ?></span>
                                <?php if ($a['impersonator_name']): ?><span class="text-warning"><?= icon('eye', 11) ?> μέσω <?= e($a['impersonator_name']) ?></span><?php endif; ?>
                            <?php else: ?>
                                <span class="muted">Σύστημα / επισκέπτης</span>
                            <?php endif; ?>
                            <?php if ($a['entity_type']): ?>
                                <span class="au-entity-chip"><?= e($eLabel) ?><?= $a['entity_label'] ? ': ' . e(mb_strimwidth((string) $a['entity_label'], 0, 50, '…')) : ($a['entity_id'] ? ' #' . e($a['entity_id']) : '') ?></span>
                            <?php endif; ?>
                            <code class="au-action"><?= e($a['action']) ?></code>
                        </div>
                    </div>
                    <div class="au-where">
                        <span class="mono"><?= e($a['ip'] ?? '') ?></span>
                        <small><?= e(user_agent_label($a['user_agent'])) ?></small>
                    </div>
                    <span class="au-chev"><?= icon('chevron', 16) ?></span>
                </summary>

                <div class="au-detail">
                    <?php if ($changes): ?><?= au_diff_table($changes, $resolved) ?><?php endif; ?>

                    <?php if ($fields): ?>
                        <h4><?= str_contains((string) $a['action'], 'delet') ? 'Στοιχεία πριν τη διαγραφή' : 'Στοιχεία εγγραφής' ?></h4>
                        <dl class="au-kv">
                            <?php foreach ($fields as $f => $v): ?>
                                <dt><?= e(au_field_label((string) $f)) ?></dt><dd><?= au_value((string) $f, $v, $resolved) ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>

                    <?php if ($related): ?>
                        <h4>Αλλαγές δεδομένων σε αυτή την ενέργεια</h4>
                        <?php foreach ($related as $r): ?>
                            <div class="au-rel">
                                <div class="au-rel-head">
                                    <span class="au-op op-<?= e($r['op']) ?>"><?= e(['insert' => 'Νέα', 'update' => 'Αλλαγή', 'delete' => 'Διαγραφή'][$r['op']] ?? $r['op']) ?></span>
                                    <strong><?= e(au_table_label((string) $r['table'])) ?></strong>
                                    <?php if (!empty($r['label'])): ?><span>«<?= e((string) $r['label']) ?>»</span><?php elseif (!empty($r['id'])): ?><span class="au-id"><?= e(au_composite_label((string) $r['id'], $resolved)) ?></span><?php endif; ?>
                                </div>
                                <?php if ($r['op'] === 'update'): ?>
                                    <?= au_diff_table((array) $r['changes'], $resolved) ?>
                                <?php elseif (!empty($r['changes'])): ?>
                                    <dl class="au-kv">
                                        <?php foreach ((array) $r['changes'] as $f => $v): ?>
                                            <dt><?= e(au_field_label((string) $f)) ?></dt><dd><?= au_value((string) $f, $v, $resolved) ?></dd>
                                        <?php endforeach; ?>
                                    </dl>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($other): ?>
                        <h4>Λεπτομέρειες</h4>
                        <dl class="au-kv">
                            <?php foreach ($other as $f => $v): ?>
                                <dt><?= e(au_field_label((string) $f)) ?></dt><dd><?= au_value((string) $f, $v, $resolved) ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>

                    <h4>Πλαίσιο</h4>
                    <dl class="au-kv au-ctx">
                        <dt>Χρόνος</dt><dd><?= e(date('d/m/Y H:i:s', strtotime((string) $a['created_at']))) ?> <span class="muted">(<?= e(time_ago($a['created_at'])) ?>)</span></dd>
                        <?php if ($a['tenant_name']): ?><dt>Οργανισμός</dt><dd><?= e($a['tenant_name']) ?></dd><?php endif; ?>
                        <?php if ($a['entity_type']): ?>
                            <dt>Εγγραφή</dt>
                            <dd><?= e($eLabel) ?> #<?= e((string) $a['entity_id']) ?><?= $a['entity_label'] ? ' · ' . e($a['entity_label']) : '' ?>
                                <?php if ($eUrl): ?> · <a href="<?= e($eUrl) ?>">άνοιγμα</a><?php endif; ?>
                                <?php if ($a['entity_id'] !== null): ?> · <a href="<?= e(url('/audit', ['entity' => $a['entity_type'], 'entity_id' => $a['entity_id']])) ?>">πλήρες ιστορικό</a><?php endif; ?>
                            </dd>
                        <?php endif; ?>
                        <?php if ($a['user_name']): ?><dt>Χρήστης</dt><dd><?= e($a['user_name']) ?> <span class="muted"><?= e($a['user_email']) ?></span> · <a href="<?= e(url('/audit', ['user' => $a['user_id']])) ?>">όλες οι ενέργειές του</a></dd><?php endif; ?>
                        <?php if ($a['ip']): ?><dt>IP</dt><dd class="mono"><?= e($a['ip']) ?> · <a href="<?= e(url('/audit', ['ip' => $a['ip']])) ?>">από αυτή την IP</a></dd><?php endif; ?>
                        <dt>Συσκευή</dt><dd><?= e(user_agent_label($a['user_agent'])) ?> <span class="muted small" title="<?= e($a['user_agent']) ?>"><?= e(mb_strimwidth((string) $a['user_agent'], 0, 90, '…')) ?></span></dd>
                        <?php if ($a['url']): ?><dt>Αίτημα</dt><dd class="mono au-url"><b><?= e($a['method']) ?></b> <?= e($a['url']) ?></dd><?php endif; ?>
                        <?php if ($a['request_id']): ?><dt>Κωδικός αιτήματος</dt><dd class="mono"><?= e($a['request_id']) ?> · <a href="<?= e(url('/audit', ['request' => $a['request_id']])) ?>">όλες οι ενέργειες του αιτήματος</a></dd><?php endif; ?>
                        <?php if ($a['session_hash']): ?><dt>Συνεδρία</dt><dd class="mono"><?= e($a['session_hash']) ?> · <a href="<?= e(url('/audit', ['session' => $a['session_hash'], 'views' => 1])) ?>">όλη η συνεδρία</a></dd><?php endif; ?>
                        <?php if ($a['impersonator_name']): ?><dt>Μέσω</dt><dd class="text-warning"><?= e($a['impersonator_name']) ?> (σύνδεση ως άλλος χρήστης)</dd><?php endif; ?>
                        <dt>Κωδικός</dt><dd class="mono">#<?= (int) $a['id'] ?> · <?= e($a['action']) ?></dd>
                    </dl>
                    <?php if ($meta): ?>
                        <details class="au-raw"><summary>JSON</summary><pre class="json"><?= e(json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre></details>
                    <?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
        <?php if (!$page['items']): ?>
            <div class="empty"><?= icon('activity', 32) ?><p class="muted">Δεν βρέθηκαν εγγραφές.</p></div>
        <?php endif; ?>
    </div>
    <?= pagination($page) ?>
</div>

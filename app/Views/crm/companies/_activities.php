<?php
/**
 * Tab «Δραστηριότητες» του πελάτη: στατιστικά, ρυθμός, φίλτρα, ομαδοποίηση, μαζικές ενέργειες, SoftiAI.
 * @var array $acts  App\Crm\ActivityInsights::forCompany()
 * @var int   $cid
 * @var array $contacts  επαφές του πελάτη (για τη φόρμα)
 * @var array $deals     ευκαιρίες του πελάτη (για τη φόρμα)
 * @var array $branches  υποκαταστήματα (για τη φόρμα)
 */
$types = activity_types();
$st = $acts['stats'];
$rows = $acts['rows'];
$canCreate = can('crm.activities.create');
$canEdit = can('crm.activities.edit');
$canDelete = can('crm.activities.delete');
$ai = App\Integrations\Claude::available();
$me = (int) auth()['id'];
$maxMonth = max(1, ...array_values(array_map(static fn ($m) => $m['done'], $acts['months'])));
$monthNames = ['Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μάι', 'Ιούν', 'Ιούλ', 'Αύγ', 'Σεπ', 'Οκτ', 'Νοέ', 'Δεκ'];
$statusLabel = ['overdue' => 'Καθυστερημένη', 'today' => 'Σήμερα', 'upcoming' => 'Προγραμματισμένη', 'done' => 'Ολοκληρώθηκε', 'note' => 'Σημείωση'];
?>
<div class="ca" data-ca data-company="<?= (int) $cid ?>"
     data-store="<?= e(url('/crm/activities')) ?>" data-base="<?= e(url('/crm/activities')) ?>"
     data-bulk="<?= e(url('/crm/activities/bulk')) ?>"
     <?php if ($ai): ?>data-ai="<?= e(url('/ai/company/' . (int) $cid . '/activities')) ?>"<?php endif; ?>>

    <div class="ca-kpis">
        <button type="button" class="ca-kpi" data-ca-quick="open"><span>Ανοιχτές</span><strong><?= (int) $st['open'] ?></strong><small><?= (int) $st['week'] ?> τις επόμενες 7 ημέρες</small></button>
        <button type="button" class="ca-kpi<?= $st['overdue'] ? ' is-bad' : '' ?>" data-ca-quick="overdue"><span>Καθυστερημένες</span><strong><?= (int) $st['overdue'] ?></strong><small><?= (int) $st['today'] ?> για σήμερα</small></button>
        <button type="button" class="ca-kpi" data-ca-quick="done"><span>Ολοκληρώθηκαν</span><strong><?= (int) $st['done30'] ?></strong><small>τις τελευταίες 30 ημέρες</small></button>
        <div class="ca-kpi<?= $st['days_since_touch'] !== null && $st['days_since_touch'] > 45 ? ' is-warn' : '' ?>">
            <span>Τελευταία επαφή</span>
            <strong><?= $st['days_since_touch'] === null ? '—' : ($st['days_since_touch'] === 0 ? 'Σήμερα' : (int) $st['days_since_touch'] . ' ημ.') ?></strong>
            <small><?= $st['last_touch'] ? 'κλήση / συνάντηση / email, ' . e(format_date($st['last_touch'])) : 'καμία κλήση, συνάντηση ή email' ?></small>
        </div>
        <div class="ca-kpi<?= !$st['next_due'] && $st['total'] ? ' is-warn' : '' ?>">
            <span>Επόμενο βήμα</span>
            <strong><?= $st['next_due'] ? e(date('d/m', strtotime($st['next_due']))) : '—' ?></strong>
            <small><?= $st['next_due'] ? e(date('H:i', strtotime($st['next_due']))) : 'δεν έχει προγραμματιστεί' ?></small>
        </div>
        <div class="ca-kpi">
            <span>Έγκαιρη ολοκλήρωση</span>
            <strong><?= $st['on_time'] === null ? '—' : (int) $st['on_time'] . '%' ?></strong>
            <small><?= e(number_el($st['per_month'], 1)) ?> ανά μήνα (6μηνο)<?= $st['minutes90'] ? ' · ' . (int) round($st['minutes90'] / 60) . ' ώρ. σε 90 ημ.' : '' ?></small>
        </div>
    </div>

    <div class="card ca-pulse">
        <div class="ca-pulse-head">
            <h4>Ρυθμός δραστηριοτήτων</h4>
            <span class="muted small">ολοκληρωμένες ανά μήνα, 12 μήνες</span>
        </div>
        <div class="ca-bars" role="img" aria-label="Ολοκληρωμένες δραστηριότητες ανά μήνα, τελευταίοι 12 μήνες">
            <?php foreach ($acts['months'] as $ym => $m): [$y, $mo] = explode('-', $ym); ?>
                <div class="ca-bar" title="<?= e($monthNames[(int) $mo - 1] . ' ' . $y) ?>: <?= (int) $m['done'] ?> ολοκληρωμένες, <?= (int) $m['created'] ?> νέες">
                    <b><?= $m['done'] ?: '' ?></b>
                    <i style="height:<?= $m['done'] ? max(4, (int) round(100 * $m['done'] / $maxMonth)) : 0 ?>%"></i>
                    <span><?= e($monthNames[(int) $mo - 1]) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($acts['byType']): ?>
            <div class="ca-mix">
                <?php foreach ($acts['byType'] as $t => $n): ?>
                    <button type="button" class="ca-mix-item" data-ca-type-chip="<?= e($t) ?>" style="--c:<?= e($types[$t][2] ?? '#64748b') ?>">
                        <?= icon($types[$t][1] ?? 'note', 13) ?> <?= e($types[$t][0] ?? $t) ?> <b><?= (int) $n ?></b>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($ai): ?>
        <div class="card ca-ai" data-ca-ai-box>
            <div class="ca-ai-head">
                <span class="ai-badge"><?= icon('sparkles', 15) ?> SoftiAI</span>
                <span class="muted small">Ανάλυση και σύνοψη όλων των δραστηριοτήτων του πελάτη</span>
                <div class="ca-ai-actions">
                    <button type="button" class="btn btn-ghost btn-sm" data-ca-ai="summary"><?= icon('file', 15) ?> Σύνοψη</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-ca-ai="analysis"><?= icon('trending-up', 15) ?> Ανάλυση</button>
                </div>
            </div>
            <div class="ca-ai-out" data-ca-ai-out hidden aria-live="polite"></div>
        </div>
    <?php endif; ?>

    <?php if ($canCreate): ?>
        <form class="card activity-composer ca-composer" method="post" action="<?= url('/crm/activities') ?>" data-composer data-ca-composer>
            <?= csrf_field() ?>
            <input type="hidden" name="company_id" value="<?= (int) $cid ?>">
            <input type="hidden" name="type" value="call" data-composer-type>
            <div class="composer-tabs">
                <?php foreach ($types as $key => [$label, $ic, $color]): ?>
                    <button type="button" class="<?= $key === 'call' ? 'active' : '' ?>" data-composer-tab="<?= e($key) ?>" style="--c:<?= e($color) ?>"><?= icon($ic, 15) ?> <?= e($label) ?></button>
                <?php endforeach; ?>
            </div>
            <div class="card-body stack">
                <input class="input" name="subject" placeholder="Θέμα…" required maxlength="190" data-composer-subject>
                <textarea class="input" name="body" rows="2" placeholder="Λεπτομέρειες (προαιρετικά)…"></textarea>
                <div class="composer-row" data-composer-sched>
                    <label class="field-inline"><?= icon('calendar', 14) ?><input class="input input-sm" type="datetime-local" name="due_at" value="<?= e(date('Y-m-d\TH:00', strtotime('+1 day 10:00'))) ?>"></label>
                    <select class="input input-sm" name="assigned_to" title="Ανάθεση σε"><?= owner_options($me, false) ?></select>
                    <select class="input input-sm" name="priority" title="Προτεραιότητα">
                        <option value="normal">Κανονική</option><option value="high">Υψηλή</option><option value="low">Χαμηλή</option>
                    </select>
                    <input class="input input-sm ca-dur" type="number" name="duration_min" min="0" max="1440" step="5" placeholder="Λεπτά" title="Διάρκεια σε λεπτά">
                    <label class="check small"><input type="checkbox" name="done" value="1"> Ήδη ολοκληρώθηκε</label>
                </div>
                <div class="composer-row">
                    <?php if ($contacts): ?>
                        <select class="input input-sm" name="contact_id" title="Επαφή"><option value="">— Επαφή —</option>
                            <?php foreach ($contacts as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php $openDealsList = array_filter($deals, static fn ($d) => $d['status'] === 'open'); ?>
                    <?php if ($openDealsList): ?>
                        <select class="input input-sm" name="deal_id" title="Ευκαιρία"><option value="">— Ευκαιρία —</option>
                            <?php foreach ($openDealsList as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['title']) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if (count($branches) > 1): ?>
                        <select class="input input-sm" name="branch_id" title="Υποκατάστημα"><option value="">— Υποκατάστημα —</option>
                            <?php foreach ($branches as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <div class="ca-quickdue">
                        <span class="muted small">Γρήγορα:</span>
                        <button type="button" class="chip-btn" data-ca-due="0">Σήμερα</button>
                        <button type="button" class="chip-btn" data-ca-due="1">Αύριο</button>
                        <button type="button" class="chip-btn" data-ca-due="7">+1 εβδομάδα</button>
                        <button type="button" class="chip-btn" data-ca-due="30">+1 μήνας</button>
                    </div>
                </div>
                <div class="composer-actions"><button class="btn btn-primary btn-sm"><?= icon('plus', 14) ?> <span data-composer-label>Προγραμματισμός κλήσης</span></button></div>
            </div>
        </form>
    <?php endif; ?>

    <div class="card ca-list-card">
        <div class="ca-filters">
            <div class="ca-search"><?= icon('search', 15) ?><input type="search" class="input" placeholder="Αναζήτηση σε θέμα, κείμενο, αποτέλεσμα…" data-ca-q aria-label="Αναζήτηση δραστηριοτήτων"></div>
            <div class="ca-seg" role="group" aria-label="Κατάσταση" data-ca-status>
                <button type="button" class="active" data-v="">Όλες <b><?= count($rows) ?></b></button>
                <button type="button" data-v="open">Ανοιχτές <b><?= (int) $st['open'] ?></b></button>
                <button type="button" data-v="overdue">Καθυστερημένες <b><?= (int) $st['overdue'] ?></b></button>
                <button type="button" data-v="today">Σήμερα <b><?= (int) $st['today'] ?></b></button>
                <button type="button" data-v="done">Ολοκληρωμένες</button>
                <button type="button" data-v="note">Σημειώσεις <b><?= (int) $st['notes'] ?></b></button>
            </div>
            <div class="ca-selects">
                <select class="input input-sm" data-ca-f="type" aria-label="Τύπος"><option value="">Όλοι οι τύποι</option>
                    <?php foreach ($types as $k => [$label]): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <select class="input input-sm" data-ca-f="assigned" aria-label="Υπεύθυνος"><option value="">Όλοι οι υπεύθυνοι</option><option value="<?= $me ?>">Δικές μου</option>
                    <?php foreach ($acts['byUser'] as $uid => $u): if ($uid === $me) continue; ?><option value="<?= (int) $uid ?>"><?= e($u['name']) ?></option><?php endforeach; ?>
                </select>
                <?php if ($acts['contacts']): ?>
                    <select class="input input-sm" data-ca-f="contact" aria-label="Επαφή"><option value="">Όλες οι επαφές</option>
                        <?php foreach ($acts['contacts'] as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <?php if ($acts['deals']): ?>
                    <select class="input input-sm" data-ca-f="deal" aria-label="Ευκαιρία"><option value="">Όλες οι ευκαιρίες</option>
                        <?php foreach ($acts['deals'] as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <?php if ($acts['branches']): ?>
                    <select class="input input-sm" data-ca-f="branch" aria-label="Υποκατάστημα"><option value="">Όλα τα υποκαταστήματα</option>
                        <?php foreach ($acts['branches'] as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <select class="input input-sm" data-ca-f="period" aria-label="Περίοδος">
                    <option value="">Όλη η περίοδος</option><option value="7">Τελευταίες 7 ημέρες</option><option value="30">Τελευταίες 30 ημέρες</option>
                    <option value="90">Τελευταίοι 3 μήνες</option><option value="365">Τελευταίος χρόνος</option>
                </select>
                <select class="input input-sm" data-ca-f="priority" aria-label="Προτεραιότητα"><option value="">Κάθε προτεραιότητα</option><option value="high">Υψηλή</option><option value="normal">Κανονική</option><option value="low">Χαμηλή</option></select>
            </div>
            <div class="ca-tools">
                <label class="small muted">Ομαδοποίηση
                    <select class="input input-sm" data-ca-group>
                        <option value="">Καμία</option><option value="month">Μήνας</option><option value="status">Κατάσταση</option>
                        <option value="type">Τύπος</option><option value="contact">Επαφή</option><option value="assigned">Υπεύθυνος</option>
                    </select>
                </label>
                <label class="small muted">Ταξινόμηση
                    <select class="input input-sm" data-ca-sort>
                        <option value="smart">Πρώτα τα ανοιχτά</option><option value="recent">Πιο πρόσφατα</option><option value="oldest">Παλαιότερα</option><option value="priority">Προτεραιότητα</option>
                    </select>
                </label>
                <div class="ca-view" role="group" aria-label="Προβολή">
                    <button type="button" class="active" data-ca-view="list" title="Λίστα" aria-label="Λίστα"><?= icon('list', 15) ?></button>
                    <button type="button" data-ca-view="timeline" title="Χρονολόγιο" aria-label="Χρονολόγιο"><?= icon('clock', 15) ?></button>
                </div>
                <button type="button" class="btn btn-ghost btn-sm" data-ca-export title="Εξαγωγή των εμφανιζόμενων σε CSV"><?= icon('download', 14) ?> CSV</button>
                <button type="button" class="btn btn-ghost btn-sm" data-ca-reset hidden><?= icon('x', 14) ?> Καθαρισμός</button>
            </div>
        </div>

        <?php if ($canEdit || $canDelete): ?>
            <div class="ca-bulk" data-ca-bulkbar hidden>
                <label class="check small"><input type="checkbox" data-ca-all> <span data-ca-selcount>0</span> επιλεγμένες</label>
                <?php if ($canEdit): ?>
                    <button type="button" class="btn btn-ghost btn-sm" data-ca-bulk="complete"><?= icon('check', 14) ?> Ολοκλήρωση</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-ca-bulk="postpone_1"><?= icon('clock', 14) ?> +1 ημέρα</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-ca-bulk="postpone_7">+1 εβδομάδα</button>
                    <select class="input input-sm" data-ca-assign aria-label="Ανάθεση σε"><option value="">Ανάθεση σε…</option><?= owner_options(null, false) ?></select>
                <?php endif; ?>
                <?php if ($canDelete): ?><button type="button" class="btn btn-ghost btn-sm danger" data-ca-bulk="delete"><?= icon('trash', 14) ?> Διαγραφή</button><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="ca-summary muted small" data-ca-count></div>
        <ul class="ca-list" data-ca-list>
            <?php foreach ($rows as $a):
                $isNote = $a['type'] === 'note';
                $ts = $a['done_at'] ?: ($a['due_at'] ?: $a['created_at']);
                $search = mb_strtolower($a['subject'] . ' ' . $a['body'] . ' ' . $a['outcome'] . ' ' . $a['contact_name'] . ' ' . $a['deal_title'] . ' ' . $a['branch_name'] . ' ' . $a['assigned_name']);
            ?>
                <li class="ca-row is-<?= e($a['status']) ?>" data-id="<?= (int) $a['id'] ?>" data-type="<?= e($a['type']) ?>" data-status="<?= e($a['status']) ?>"
                    data-assigned="<?= (int) $a['assigned_to'] ?>" data-assigned-name="<?= e((string) $a['assigned_name']) ?>"
                    data-contact="<?= (int) $a['contact_id'] ?>" data-contact-name="<?= e((string) $a['contact_name']) ?>"
                    data-deal="<?= (int) $a['deal_id'] ?>" data-branch="<?= (int) $a['branch_id'] ?>" data-priority="<?= e((string) $a['priority']) ?>"
                    data-ts="<?= strtotime((string) $ts) ?>" data-due="<?= $a['due_at'] ? strtotime((string) $a['due_at']) : '' ?>"
                    data-subject="<?= e($a['subject']) ?>" data-body="<?= e(mb_substr((string) $a['body'], 0, 1000)) ?>" data-outcome="<?= e((string) $a['outcome']) ?>"
                    data-when="<?= e(date('d/m/Y H:i', strtotime((string) $ts))) ?>" data-search="<?= e($search) ?>">
                    <?php if ($canEdit || $canDelete): ?><input type="checkbox" class="ca-sel" data-ca-sel aria-label="Επιλογή «<?= e($a['subject']) ?>»"><?php endif; ?>
                    <?php if (!$isNote && $canEdit): ?>
                        <button type="button" class="act-check<?= $a['done_at'] ? ' on' : '' ?>" data-ca-toggle title="<?= $a['done_at'] ? 'Άνοιγμα ξανά' : 'Ολοκλήρωση' ?>" aria-label="<?= $a['done_at'] ? 'Άνοιγμα ξανά' : 'Ολοκλήρωση' ?>"><?= icon('check', 14) ?></button>
                    <?php else: ?>
                        <?= activity_icon($a['type']) ?>
                    <?php endif; ?>
                    <div class="ca-main">
                        <div class="ca-title">
                            <?php if (!$isNote && $canEdit): ?><?= activity_icon($a['type'], 13) ?><?php endif; ?>
                            <?php if ($canEdit): ?><a href="<?= url('/crm/activities/' . (int) $a['id'] . '/edit', ['return' => '/crm/companies/' . (int) $cid . '#activity']) ?>"><?= e($a['subject']) ?></a><?php else: ?><strong><?= e($a['subject']) ?></strong><?php endif; ?>
                            <?= priority_badge($a['priority']) ?>
                            <?php if ($a['status'] === 'overdue'): ?><span class="badge badge-danger">Καθυστέρηση <?= (int) ceil((time() - strtotime((string) $a['due_at'])) / 86400) ?> ημ.</span><?php endif; ?>
                            <?php if (!empty($a['automation_name'])): ?><span class="badge badge-info" title="Από αυτοματισμό: <?= e($a['automation_name']) ?>"><?= icon('zap', 11) ?> auto</span><?php endif; ?>
                        </div>
                        <?php if ($a['body']): ?><div class="ca-text" data-ca-text><?= nl2br(e($a['body'])) ?></div><?php endif; ?>
                        <?php if ($a['outcome']): ?><div class="ca-outcome"><?= icon('check-circle', 13) ?> <?= e($a['outcome']) ?></div><?php endif; ?>
                        <div class="act-meta">
                            <?= $isNote ? '<span class="muted">' . e(time_ago($a['created_at'])) . '</span>' : due_label($a['due_at'], $a['done_at']) ?>
                            <?php if ($a['duration_min']): ?><span class="muted"><?= icon('clock', 12) ?> <?= (int) $a['duration_min'] ?>′</span><?php endif; ?>
                            <?php if (!empty($a['assigned_name'])): ?><span class="owner-chip"><?= avatar(['name' => $a['assigned_name'], 'email' => $a['assigned_email'] ?? ''], 'avatar-xs') ?><?= e($a['assigned_name']) ?></span><?php endif; ?>
                            <?php if ($a['contact_id'] && $a['contact_name']): ?><a href="<?= url('/crm/contacts/' . (int) $a['contact_id']) ?>"><?= icon('user', 12) ?> <?= e($a['contact_name']) ?></a><?php endif; ?>
                            <?php if ($a['deal_id'] && $a['deal_title']): ?><a href="<?= url('/crm/deals/' . (int) $a['deal_id']) ?>"><?= icon('target', 12) ?> <?= e($a['deal_title']) ?></a><?php endif; ?>
                            <?php if ($a['branch_name']): ?><span class="muted"><?= icon('building', 12) ?> <?= e($a['branch_name']) ?></span><?php endif; ?>
                            <?php if ($a['creator_name'] && (int) $a['created_by'] !== (int) $a['assigned_to']): ?><span class="muted small">από <?= e($a['creator_name']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="ca-actions">
                        <?php if ($canEdit && $a['status'] !== 'done' && !$isNote): ?>
                            <div class="dropdown" data-dropdown>
                                <button type="button" class="btn-icon" data-dropdown-toggle title="Αναβολή" aria-label="Αναβολή"><?= icon('clock', 15) ?></button>
                                <div class="dropdown-menu dropdown-menu-right">
                                    <button type="button" class="dropdown-item" data-ca-postpone="1">Αύριο</button>
                                    <button type="button" class="dropdown-item" data-ca-postpone="3">Σε 3 ημέρες</button>
                                    <button type="button" class="dropdown-item" data-ca-postpone="monday">Επόμενη Δευτέρα</button>
                                    <button type="button" class="dropdown-item" data-ca-postpone="7">Σε 1 εβδομάδα</button>
                                    <button type="button" class="dropdown-item" data-ca-postpone="30">Σε 1 μήνα</button>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($canCreate && $a['status'] === 'done' && !$isNote): ?>
                            <button type="button" class="btn-icon" data-ca-followup title="Νέα δραστηριότητα συνέχειας" aria-label="Νέα δραστηριότητα συνέχειας"><?= icon('plus', 15) ?></button>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <button type="button" class="btn-icon danger" data-ca-delete title="Διαγραφή" aria-label="Διαγραφή"><?= icon('trash', 14) ?></button>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="empty small" data-ca-empty <?= $rows ? 'hidden' : '' ?>>
            <?= icon('check-square', 24) ?>
            <p class="muted" data-ca-empty-text><?= $rows ? 'Καμία δραστηριότητα με αυτά τα φίλτρα.' : 'Δεν υπάρχουν δραστηριότητες ακόμη. Προγραμματίστε την πρώτη επαφή!' ?></p>
        </div>
    </div>
</div>

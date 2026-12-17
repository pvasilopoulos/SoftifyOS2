<?php
/**
 * @var array $page  @var array $filters  @var array $counts  @var array $views
 */
use App\Controllers\TicketController as TC;
use App\Tickets\Lists;

$f = $filters;
$base = array_filter(array_diff_key($f, ['queue' => 1, 'sort' => 1]), static fn ($v) => $v !== '' && $v !== 0);
$active = $base !== [];
$members = tenant_members();
$canAssign = can('tickets.assign');
$canManage = can('tickets.manage');
$now = time();
$dueOf = static function (array $t): ?string {
    if (in_array($t['status_category'], ['solved', 'closed'], true)) {
        return null;
    }
    return $t['next_response_due'] ?: ($t['resolution_due'] ?: $t['due_at']);
};
$qs = $_GET ? '?' . http_build_query($_GET) : '';
?>
<div class="page-header tk-page-head">
    <div>
        <h1>Tickets</h1>
        <p class="subtitle">Αιτήματα υποστήριξης από email, τηλέφωνο, πύλη και φόρμες</p>
    </div>
    <div class="actions">
        <?php if (can('tickets.reports')): ?>
            <a class="btn btn-ghost" href="<?= url('/tickets/reports') ?>"><?= icon('bar-chart', 16) ?> Αναφορές</a>
            <a class="btn btn-ghost" href="<?= e(url('/tickets/export') . $qs) ?>" title="Εξαγωγή CSV με τα τρέχοντα φίλτρα"><?= icon('download', 16) ?> CSV</a>
        <?php endif; ?>
        <?php if (can('tickets.settings')): ?>
            <a class="btn btn-ghost btn-icon-only" href="<?= url('/settings/tickets') ?>" title="Ρυθμίσεις tickets" aria-label="Ρυθμίσεις tickets"><?= icon('settings', 16) ?></a>
        <?php endif; ?>
        <?php if (can('tickets.create')): ?>
            <a class="btn btn-primary" href="<?= url('/tickets/create') ?>"><?= icon('plus', 16) ?> Νέο ticket</a>
        <?php endif; ?>
        <?php if (can('tickets.reports') || can('tickets.settings')): ?>
            <div class="dropdown tk-head-more" data-dropdown>
                <button type="button" class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερες ενέργειες" title="Περισσότερες ενέργειες"><?= icon('more', 18) ?></button>
                <div class="dropdown-menu dropdown-menu-right">
                    <?php if (can('tickets.reports')): ?>
                        <a href="<?= url('/tickets/reports') ?>"><?= icon('bar-chart', 15) ?> Αναφορές</a>
                        <a href="<?= e(url('/tickets/export') . $qs) ?>"><?= icon('download', 15) ?> Εξαγωγή CSV</a>
                    <?php endif; ?>
                    <?php if (can('tickets.settings')): ?><a href="<?= url('/settings/tickets') ?>"><?= icon('settings', 15) ?> Ρυθμίσεις tickets</a><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="tk-layout">
    <aside class="tk-queues card">
        <nav aria-label="Ουρές">
            <?php foreach (TC::QUEUES as $k => [$label, $ic]): ?>
                <a class="tk-queue<?= $f['queue'] === $k ? ' active' : '' ?><?= $k === 'overdue' && ($counts[$k] ?? 0) > 0 ? ' is-alert' : '' ?>" href="<?= e(url('/tickets', $base + ['queue' => $k, 'sort' => $f['sort'] !== 'activity' ? $f['sort'] : null])) ?>">
                    <?= icon($ic, 15) ?> <span><?= e($label) ?></span>
                    <?php if (isset($counts[$k])): ?><span class="count"><?= (int) $counts[$k] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php if ($views): ?>
            <div class="tk-queues-title">Αποθηκευμένες προβολές</div>
            <?php foreach ($views as $v): ?>
                <div class="tk-view-row">
                    <a class="tk-queue" href="<?= e(url('/tickets') . '?' . $v['query']) ?>"><?= icon($v['shared'] ? 'users' : 'filter', 15) ?> <span><?= e($v['name']) ?></span></a>
                    <?php if ((int) $v['user_id'] === (int) App\Core\Auth::id() || can('tickets.settings')): ?>
                        <button type="button" class="btn-icon" data-tk-view-delete="<?= (int) $v['id'] ?>" title="Διαγραφή προβολής" aria-label="Διαγραφή προβολής"><?= icon('x', 12) ?></button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost btn-sm tk-save-view" data-tk-view-save data-can-share="<?= can('tickets.manage') ? '1' : '0' ?>"><?= icon('plus', 14) ?> Αποθήκευση προβολής</button>
    </aside>

    <div class="card tk-list-card">
        <form class="toolbar tk-toolbar" method="get" action="<?= url('/tickets') ?>" data-tk-toolbar>
            <input type="hidden" name="queue" value="<?= e($f['queue']) ?>">
            <div class="search-box">
                <?= icon('search', 16) ?>
                <input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Αριθμός, θέμα, πελάτης, email, κείμενο…" data-autosubmit-delay>
            </div>
            <select class="input" name="department" data-autosubmit aria-label="Τμήμα"><?= Lists::options('departments', $f['department'], true, 'Όλα τα τμήματα') ?></select>
            <select class="input" name="status" data-autosubmit aria-label="Κατάσταση"><?= Lists::options('statuses', $f['status'], true, 'Κάθε κατάσταση') ?></select>
            <select class="input" name="priority" data-autosubmit aria-label="Προτεραιότητα"><?= Lists::options('priorities', $f['priority'], true, 'Κάθε προτεραιότητα') ?></select>
            <select class="input" name="assignee" data-autosubmit aria-label="Υπεύθυνος">
                <option value="">Κάθε υπεύθυνος</option>
                <option value="me" <?= $f['assignee'] === 'me' ? 'selected' : '' ?>>Εμένα (και ως συν-υπεύθυνο)</option>
                <option value="none" <?= $f['assignee'] === 'none' ? 'selected' : '' ?>>Χωρίς υπεύθυνο</option>
                <?php foreach ($members as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $f['assignee'] === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <details class="tk-more-filters">
                <summary class="btn btn-ghost btn-sm"><?= icon('filter', 14) ?> Περισσότερα</summary>
                <div class="tk-more-body">
                    <select class="input" name="type" data-autosubmit aria-label="Τύπος"><?= Lists::options('types', $f['type'], true, 'Κάθε τύπος') ?></select>
                    <select class="input" name="channel" data-autosubmit aria-label="Κανάλι">
                        <option value="">Κάθε κανάλι</option>
                        <?php foreach (Lists::CHANNELS as $k => [$l]): ?>
                            <option value="<?= e($k) ?>" <?= $f['channel'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select class="input" name="sort" data-autosubmit aria-label="Ταξινόμηση">
                        <?php foreach (TC::SORTS as $k => [$l]): ?>
                            <option value="<?= e($k) ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>>Ταξινόμηση: <?= e($l) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </details>
            <?php if ($f['company_id']): ?><input type="hidden" name="company_id" value="<?= (int) $f['company_id'] ?>"><?php endif; ?>
            <?php if ($f['contact_id']): ?><input type="hidden" name="contact_id" value="<?= (int) $f['contact_id'] ?>"><?php endif; ?>
            <?php if ($active): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('/tickets', ['queue' => $f['queue']])) ?>"><?= icon('x', 14) ?> Καθαρισμός</a>
            <?php endif; ?>
        </form>

        <div class="tk-bulk" data-tk-bulk hidden>
            <span><b data-tk-bulk-count>0</b> επιλεγμένα</span>
            <?php if ($canAssign): ?>
                <select class="input input-sm" data-tk-bulk-action="assign" aria-label="Αντικατάσταση υπευθύνων">
                    <option value="">Ανάθεση μόνο σε…</option>
                    <option value="__none">— Κανένας (αφαίρεση όλων) —</option>
                    <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                </select>
                <select class="input input-sm" data-tk-bulk-action="assign_add" aria-label="Προσθήκη υπευθύνου">
                    <option value="">+ Υπεύθυνος…</option>
                    <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                </select>
                <select class="input input-sm" data-tk-bulk-action="assign_remove" aria-label="Αφαίρεση υπευθύνου">
                    <option value="">− Υπεύθυνος…</option>
                    <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                </select>
                <select class="input input-sm" data-tk-bulk-action="department" aria-label="Μεταφορά σε τμήμα"><?= Lists::options('departments', null, true, 'Τμήμα…') ?></select>
            <?php else: ?>
                <button type="button" class="btn btn-ghost btn-sm" data-tk-bulk-do="assign_add" data-value="<?= (int) App\Core\Auth::id() ?>"><?= icon('user-check', 14) ?> Ανάληψη</button>
                <button type="button" class="btn btn-ghost btn-sm" data-tk-bulk-do="assign_remove" data-value="<?= (int) App\Core\Auth::id() ?>"><?= icon('user-x', 14) ?> Αποχώρηση</button>
            <?php endif; ?>
            <select class="input input-sm" data-tk-bulk-action="status" aria-label="Αλλαγή κατάστασης"><?= Lists::options('statuses', null, true, 'Κατάσταση…') ?></select>
            <select class="input input-sm" data-tk-bulk-action="priority" aria-label="Αλλαγή προτεραιότητας"><?= Lists::options('priorities', null, true, 'Προτεραιότητα…') ?></select>
            <button type="button" class="btn btn-ghost btn-sm" data-tk-bulk-do="follow"><?= icon('eye', 14) ?> Ακολουθώ</button>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-ghost btn-sm" data-tk-bulk-do="merge" data-ask="Να συγχωνευθούν τα επιλεγμένα tickets στο παλαιότερο;"><?= icon('layers', 14) ?> Συγχώνευση</button>
                <button type="button" class="btn btn-ghost btn-sm danger" data-tk-bulk-do="delete" data-ask="Να διαγραφούν τα επιλεγμένα tickets;"><?= icon('trash', 14) ?> Διαγραφή</button>
            <?php endif; ?>
        </div>

        <?php if ($page['items']): ?>
            <div class="table-wrap tk-table-wrap">
                <table class="table tk-table" data-no-cards>
                    <thead>
                        <tr>
                            <th class="tk-check"><input type="checkbox" data-tk-check-all aria-label="Επιλογή όλων"></th>
                            <th>Ticket</th>
                            <th>Πελάτης</th>
                            <th>Κατάσταση</th>
                            <th title="Προτεραιότητα">Προτερ.</th>
                            <th>Υπεύθυνος</th>
                            <th>Προθεσμία</th>
                            <th>Κίνηση</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($page['items'] as $t): ?>
                            <?php
                            $due = $dueOf($t);
                            $late = $due && strtotime($due) < $now;
                            $unread = $t['last_customer_at'] && (!$t['last_agent_at'] || $t['last_customer_at'] > $t['last_agent_at']) && !in_array($t['status_category'], ['solved', 'closed'], true);
                            ?>
                            <tr class="<?= $unread ? 'tk-awaiting' : '' ?>">
                                <td class="tk-check"><input type="checkbox" value="<?= (int) $t['id'] ?>" data-tk-check aria-label="Επιλογή <?= e($t['number']) ?>"></td>
                                <td class="tk-subject-cell">
                                    <a href="<?= url('/tickets/' . (int) $t['id']) ?>" class="tk-subject">
                                        <span class="tk-number"><?= e($t['number']) ?></span>
                                        <?php if ($t['confidential']): ?><span title="Εμπιστευτικό"><?= icon('lock', 12) ?></span><?php endif; ?>
                                        <?= e($t['subject']) ?>
                                    </a>
                                    <div class="tk-meta muted small">
                                        <?= e(Lists::name('departments', $t['department_id'], 'Χωρίς τμήμα')) ?> · <?= e(Lists::name('types', $t['type_id'], '')) ?>
                                        · <?= e(Lists::CHANNELS[$t['channel']][0] ?? $t['channel']) ?>
                                        <?php if ($t['replies']): ?> · <?= icon('reply', 11) ?> <?= (int) $t['replies'] ?><?php endif; ?>
                                        <?php if ($unread): ?> · <span class="tk-await-pill">Περιμένει απάντηση</span><?php endif; ?>
                                    </div>
                                </td>
                                <td class="small tk-c-cust"><?= e($t['company_name'] ?: ($t['requester_name'] ?: ($t['requester_email'] ?: '—'))) ?></td>
                                <td class="tk-c-status"><?= Lists::badge('statuses', $t['status_id']) ?></td>
                                <td class="tk-c-prio"><?= Lists::badge('priorities', $t['priority_id']) ?></td>
                                <td class="small tk-c-asg"><?php $as = $assignees[(int) $t['id']] ?? ($t['assignee_name'] ? [['id' => (int) $t['assignee_id'], 'name' => $t['assignee_name'], 'email' => null]] : []); ?>
                                    <?php if ($as): ?>
                                        <span class="tk-asg-stack" title="<?= e(implode(', ', array_column($as, 'name'))) ?>">
                                            <span class="avatar-stack"><?php foreach (array_slice($as, 0, 3) as $a) echo avatar($a, 'avatar-sm'); ?><?php if (count($as) > 3): ?><span class="avatar avatar-sm avatar-more">+<?= count($as) - 3 ?></span><?php endif; ?></span>
                                            <span class="tk-asg-first"><?= e($as[0]['name']) ?><?= count($as) > 1 ? ' +' . (count($as) - 1) : '' ?></span>
                                        </span>
                                    <?php else: ?><span class="muted">—</span><?php endif; ?>
                                </td>
                                <td class="small tk-c-due<?= $due ? '' : ' is-none' ?><?= $late || $t['sla_breached'] ? ' tk-late' : '' ?>">
                                    <?php if ($due): ?><?= $late ? icon('alert', 12) . ' ' : '' ?><?= e(format_date($due)) ?><?php else: ?><span class="muted">—</span><?php endif; ?>
                                </td>
                                <td class="small muted tk-c-act" title="<?= e(format_date($t['last_activity_at'])) ?>"><?= e(time_ago($t['last_activity_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty">
                <?= icon('inbox', 32) ?>
                <h3><?= $active ? 'Δεν βρέθηκαν tickets' : 'Η ουρά είναι άδεια' ?></h3>
                <p class="muted"><?= $active ? 'Δοκιμάστε άλλα φίλτρα ή άλλη ουρά.' : 'Δεν υπάρχουν tickets εδώ αυτή τη στιγμή.' ?></p>
                <?php if (can('tickets.create')): ?>
                    <a class="btn btn-primary" href="<?= url('/tickets/create') ?>"><?= icon('plus', 16) ?> Νέο ticket</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?= pagination($page) ?>
    </div>
</div>

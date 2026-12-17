<?php
/**
 * Αρχείο email tickets: εισερχόμενα (αποτέλεσμα εισαγωγής) και εξερχόμενα (κατάσταση αποστολής), με φίλτρα.
 * @var array $rows  @var int $total  @var int $page  @var int $per  @var array $filters  @var array $summary  @var array $boxes  @var string $section
 */
use App\Controllers\TicketSettingsController as S;

$f = $filters;
$qs = static fn (array $over) => http_build_query(array_filter($over + $f, static fn ($v) => $v !== '' && $v !== 0 && $v !== null));
$pages = max(1, (int) ceil($total / $per));
$failedOnPage = array_filter($rows, static fn ($r) => $r['dir'] === 'out' && $r['status'] === 'failed');
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<a class="btn btn-ghost" href="' . url('/settings/tickets/email') . '">' . icon('mail', 15) . ' Mailbox</a>']) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <div class="tk-csat-stats tk-mail-sum">
            <a href="<?= url('/settings/tickets/maillog?dir=in') ?>"><b><?= (int) $summary['in'] ?></b><span>Εισερχόμενα σε tickets (7 ημέρες)</span></a>
            <a href="<?= url('/settings/tickets/maillog?dir=in') ?>"><b><?= (int) $summary['skipped'] ?></b><span>Αγνοήθηκαν: αυτόματα, αποκλεισμένα, διπλά (7 ημέρες)</span></a>
            <a href="<?= url('/settings/tickets/maillog?dir=out&status=sent') ?>"><b><?= (int) $summary['out'] ?></b><span>Στάλθηκαν (7 ημέρες)</span></a>
            <a href="<?= url('/settings/tickets/maillog?dir=out&status=failed') ?>" class="<?= $summary['failed'] ? 'is-bad' : '' ?>"><b><?= (int) $summary['failed'] ?></b><span>Αποτυχημένες αποστολές (εκκρεμούν)</span></a>
        </div>

        <section class="card">
            <form method="get" action="<?= url('/settings/tickets/maillog') ?>" class="tk-log-filters">
                <input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Διεύθυνση, θέμα ή αριθμός ticket" aria-label="Αναζήτηση">
                <select class="input" name="dir" aria-label="Κατεύθυνση">
                    <option value="">Όλα</option>
                    <option value="in" <?= $f['dir'] === 'in' ? 'selected' : '' ?>>Εισερχόμενα</option>
                    <option value="out" <?= $f['dir'] === 'out' ? 'selected' : '' ?>>Εξερχόμενα</option>
                </select>
                <select class="input" name="status" aria-label="Κατάσταση">
                    <option value="">Κάθε κατάσταση</option>
                    <optgroup label="Εισερχόμενα"><?php foreach (S::LOG_IN as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></optgroup>
                    <optgroup label="Εξερχόμενα"><?php foreach (S::LOG_OUT as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></optgroup>
                </select>
                <select class="input" name="box" aria-label="Mailbox">
                    <option value="">Κάθε mailbox</option>
                    <?php foreach ($boxes as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $f['box'] === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['address']) ?></option><?php endforeach; ?>
                </select>
                <input class="input" type="date" name="from" value="<?= e($f['from']) ?>" aria-label="Από">
                <input class="input" type="date" name="to" value="<?= e($f['to']) ?>" aria-label="Έως">
                <button class="btn btn-ghost"><?= icon('search', 14) ?> Φίλτρο</button>
                <?php if (array_filter($f)): ?><a class="btn btn-ghost" href="<?= url('/settings/tickets/maillog') ?>"><?= icon('x', 14) ?> Καθαρισμός</a><?php endif; ?>
            </form>

            <?php if ($rows): ?>
                <form method="post" action="<?= url('/settings/tickets/maillog/retry') ?>" data-tk-log>
                    <?= csrf_field() ?>
                    <div class="table-wrap">
                        <table class="table tk-log">
                            <thead><tr>
                                <th class="tk-log-check"><?php if ($failedOnPage): ?><input type="checkbox" data-tk-log-all aria-label="Επιλογή όλων των αποτυχημένων"><?php endif; ?></th>
                                <th>Πότε</th><th></th><th>Από / προς</th><th>Θέμα</th><th>Κατάσταση</th><th>Ticket</th>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($rows as $r): $in = $r['dir'] === 'in'; [$sl, $sc] = ($in ? S::LOG_IN : S::LOG_OUT)[$r['status']] ?? [$r['status'], '#94a3b8']; ?>
                                    <tr>
                                        <td class="tk-log-check"><?php if (!$in && $r['status'] === 'failed'): ?><input type="checkbox" name="ids[]" value="<?= (int) $r['msg_id'] ?>" aria-label="Επιλογή για επανάληψη"><?php endif; ?></td>
                                        <td class="small nowrap" title="<?= e(format_date($r['at'])) ?>"><?= e(format_date($r['at'])) ?></td>
                                        <td><span class="tk-dir tk-dir-<?= $in ? 'in' : 'out' ?>" title="<?= $in ? 'Εισερχόμενο' : 'Εξερχόμενο' ?>"><?= icon($in ? 'inbox' : 'send', 13) ?></span></td>
                                        <td class="small"><?= e(mb_strimwidth((string) $r['address'], 0, 60, '…')) ?><?php if ($r['box']): ?><div class="muted"><?= $in ? 'στο' : 'από' ?> <?= e($r['box']) ?></div><?php endif; ?></td>
                                        <td class="small tk-log-subj"><?= e(mb_strimwidth((string) ($r['subject'] ?? ''), 0, 90, '…')) ?: '<span class="muted">—</span>' ?>
                                            <?php if (!empty($r['tpl'])): ?><div class="muted"><?= icon('file', 11) ?> Πρότυπο: <?= e((string) $r['tpl']) ?></div><?php endif; ?></td>
                                        <td>
                                            <span class="tk-badge" style="--c:<?= e($sc) ?>"><?= e($sl) ?></span>
                                            <?php if ($r['detail']): ?><div class="muted small tk-log-detail" title="<?= e((string) $r['detail']) ?>"><?= e(mb_strimwidth((string) $r['detail'], 0, 120, '…')) ?></div><?php endif; ?>
                                        </td>
                                        <td class="small nowrap"><?= $r['ticket_id'] ? '<a href="' . url('/tickets/' . (int) $r['ticket_id'] . ($r['msg_id'] ? '#m' . (int) $r['msg_id'] : '')) . '">' . e((string) $r['number']) . '</a>' : '<span class="muted">—</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer tk-log-foot">
                        <?php if ($failedOnPage || $summary['failed']): ?>
                            <button class="btn btn-ghost btn-sm" data-tk-log-retry disabled><?= icon('refresh', 13) ?> Επανάληψη επιλεγμένων</button>
                            <?php if ($summary['failed']): ?><button class="btn btn-ghost btn-sm" name="all" value="1" data-confirm="Να ξαναγίνει απόπειρα αποστολής για τα τελευταία έως 25 αποτυχημένα email;"><?= icon('send', 13) ?> Επανάληψη όλων των αποτυχημένων</button><?php endif; ?>
                        <?php endif; ?>
                        <span class="spacer"></span>
                        <span class="muted small"><?= number_format($total, 0, ',', '.') ?> εγγραφές</span>
                        <?php if ($pages > 1): ?>
                            <nav class="tk-log-pages" aria-label="Σελίδες">
                                <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="?<?= e($qs(['page' => $page - 1])) ?>"><span aria-hidden="true">‹</span><span class="sr-only">Προηγούμενη</span></a><?php endif; ?>
                                <span class="small"><?= $page ?> / <?= $pages ?></span>
                                <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="?<?= e($qs(['page' => $page + 1])) ?>"><span aria-hidden="true">›</span><span class="sr-only">Επόμενη</span></a><?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    </div>
                </form>
            <?php else: ?>
                <div class="empty"><?= icon('mail', 28) ?><h3>Κανένα email</h3><p class="muted"><?= array_filter($f) ? 'Δεν βρέθηκε τίποτα με αυτά τα φίλτρα.' : 'Εδώ θα εμφανίζονται τα email των tickets που λαμβάνονται και στέλνονται.' ?></p></div>
            <?php endif; ?>
        </section>
    </div>
</div>

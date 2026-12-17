<?php
/**
 * Ιστορικό εκτελέσεων αυτοματισμών (τελευταίες 200, κρατιούνται 90 ημέρες).
 * @var array $runs  @var array $rules  @var int $rule  @var string $status  @var string $section
 */
use App\Tickets\Automation;
use App\Tickets\Rules;

$head = '<a class="btn btn-ghost" href="' . e(url('/settings/tickets/rules')) . '">' . icon('zap', 16) . ' Αυτοματισμοί</a>';
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => $head]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card">
            <div class="card-header">
                <h3>Ιστορικό εκτελέσεων</h3>
                <form method="get" action="<?= url('/settings/tickets/rules/history') ?>" class="tka-filter">
                    <select class="input input-sm" name="rule" aria-label="Αυτοματισμός" data-autosubmit>
                        <option value="">Όλοι οι αυτοματισμοί</option>
                        <?php foreach ($rules as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $rule === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
                    </select>
                    <select class="input input-sm" name="status" aria-label="Αποτέλεσμα" data-autosubmit>
                        <option value="">Όλα τα αποτελέσματα</option>
                        <?php foreach (Automation::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </form>
            </div>
            <?php if (!$runs): ?>
                <div class="card-body"><p class="muted">Δεν υπάρχουν εκτελέσεις<?= $rule || $status ? ' με αυτά τα φίλτρα' : '' ?>.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table tka-runs">
                        <thead><tr><th>Πότε</th><th>Αυτοματισμός</th><th>Ticket</th><th>Γεγονός</th><th>Τι έκανε</th></tr></thead>
                        <tbody>
                            <?php foreach ($runs as $x): ?>
                                <tr class="is-<?= e($x['status']) ?>">
                                    <td class="small nowrap" title="<?= e(format_date($x['created_at'])) ?>"><?= e(time_ago($x['created_at'])) ?></td>
                                    <td><?= $x['rule_name'] !== null ? e($x['rule_name']) : '<span class="muted">(διαγράφηκε)</span>' ?><?= (int) $x['depth'] ? ' <span class="badge" title="Ξεκίνησε από άλλον αυτοματισμό">αλυσίδα ' . (int) $x['depth'] . '</span>' : '' ?></td>
                                    <td><?php if ($x['number'] !== null): ?><a href="<?= e(url('/tickets/' . (int) $x['ticket_id'])) ?>"><?= e($x['number']) ?></a><div class="muted small tka-subj"><?= e((string) $x['subject']) ?></div><?php else: ?><span class="muted">#<?= (int) $x['ticket_id'] ?></span><?php endif; ?></td>
                                    <td class="small"><?= e(Rules::EVENTS[$x['event']] ?? $x['event']) ?></td>
                                    <td class="small">
                                        <span class="tka-status tka-status-<?= e($x['status']) ?>"><?= e(Automation::STATUSES[$x['status']] ?? $x['status']) ?></span>
                                        <?= $x['summary'] !== null ? e($x['summary']) : '' ?>
                                        <?php if ($x['error']): ?><div class="tka-err"><?= e($x['error']) ?></div><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <p class="muted small"><?= icon('info', 13) ?> Εμφανίζονται οι τελευταίες 200 εκτελέσεις. Το ιστορικό κρατιέται 90 ημέρες.</p>
    </div>
</div>

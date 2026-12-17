<?php
/**
 * Συμβόλαιο: κατανάλωση ωρών, χρόνος, tickets, εξοπλισμός, ατιμολόγητη υπέρβαση.
 * @var array $c  @var array $usage  @var array $entries  @var array $tickets  @var array $assets  @var array $unbilled  @var ?string $policy
 */
use App\Tickets\Assets;
use App\Tickets\Contracts;
use App\Tickets\Invoicing;
use App\Tickets\Lists;

$tid = (int) $c['tenant_id'];
$isActive = Contracts::isActive($c);
$unbilledAmount = array_sum(array_map(static fn ($e) => Invoicing::amount($e, $tid), $unbilled));
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/contracts') ?>"><?= icon('back', 14) ?> Συμβόλαια</a>
        <h1><?= e($c['name']) ?></h1>
        <p class="subtitle">
            <a href="<?= url('/crm/companies/' . (int) $c['company_id']) ?>"><?= e((string) $c['company_name']) ?></a>
            · <span class="tk-ct-status is-<?= e($isActive ? 'active' : $c['status']) ?>"><?= e($isActive ? 'Ενεργό' : ($c['status'] === 'active' ? 'Εκτός ισχύος' : Contracts::STATUSES[$c['status']] ?? $c['status'])) ?></span>
            · <?= $c['starts_on'] ? e(format_date($c['starts_on'], 'd/m/Y')) : '…' ?> – <?= $c['ends_on'] ? e(format_date($c['ends_on'], 'd/m/Y')) : 'αόριστη διάρκεια' ?>
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/tickets/create?company_id=' . (int) $c['company_id']) ?>"><?= icon('plus', 16) ?> Νέο ticket</a>
        <?php if (can('tickets.contracts')): ?>
            <a class="btn btn-ghost" href="<?= url('/contracts/' . (int) $c['id'] . '/edit') ?>"><?= icon('edit', 16) ?> Επεξεργασία</a>
            <?php if (!$entries): ?>
                <form method="post" action="<?= url('/contracts/' . (int) $c['id'] . '/delete') ?>" data-confirm="Να διαγραφεί το συμβόλαιο «<?= e($c['name']) ?>»;">
                    <?= csrf_field() ?><button class="btn btn-ghost danger"><?= icon('trash', 16) ?> Διαγραφή</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-3-1">
    <div class="stack">
        <section class="card">
            <div class="card-header"><h3><?= icon('clock', 16) ?> Τράπεζα ωρών</h3>
                <?php if ($c['period'] !== 'total'): ?><span class="muted small">Περίοδος <?= e(format_date(Contracts::periodStart($c) ?? '', 'd/m/Y')) ?> – <?= e(format_date(Contracts::periodEnd($c) ?? '', 'd/m/Y')) ?></span><?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($usage['included']): ?>
                    <?= partial('tickets/contracts/_usage', ['u' => $usage, 'c' => $c, 'compact' => false]) ?>
                <?php else: ?>
                    <p class="muted">Χωρίς τράπεζα ωρών: όλος ο χρόνος χρεώνεται με <?= e(money(Contracts::rate($c, $tid))) ?>/ώρα.</p>
                <?php endif; ?>
                <div class="tk-ct-facts small">
                    <div><span class="muted">Τιμή ώρας</span> <b><?= e(money(Contracts::rate($c, $tid))) ?></b></div>
                    <?php if ($usage['included']): ?>
                        <div><span class="muted">Μετά τις ώρες</span> <b><?= $c['on_exhausted'] === 'free' ? 'χωρίς χρέωση' : e(money(Contracts::overageRate($c, $tid))) . '/ώρα' ?></b></div>
                        <div><span class="muted">Ειδοποίηση</span> <b><?= (int) $c['alert_percent'] ? (int) $c['alert_percent'] . '%' : '—' ?></b></div>
                    <?php endif; ?>
                    <div><span class="muted">SLA</span> <b><?= $policy ? e($policy) : 'γενικές πολιτικές' ?></b></div>
                </div>
                <?php if ($c['coverage']): ?><p class="tk-ct-coverage"><?= nl2br(e($c['coverage'])) ?></p><?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3><?= icon('list', 16) ?> Χρόνος εργασίας</h3><span class="muted small"><?= count($entries) ?> καταγραφές</span></div>
            <?php if ($entries): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Ημερομηνία</th><th>Ticket</th><th>Χρήστης</th><th class="text-right">Χρόνος</th><th>Χρέωση</th></tr></thead>
                        <tbody>
                            <?php foreach ($entries as $e): ?>
                                <tr>
                                    <td class="small"><?= e(format_date($e['worked_on'], 'd/m/Y')) ?></td>
                                    <td><a href="<?= url('/tickets/' . (int) $e['ticket_id']) ?>"><span class="tk-number"><?= e($e['number']) ?></span> <?= e($e['subject']) ?></a><?= $e['note'] ? '<div class="muted small">' . e($e['note']) . '</div>' : '' ?></td>
                                    <td class="small"><?= e((string) ($e['user_name'] ?? '—')) ?></td>
                                    <td class="text-right tabular"><?= e(Contracts::hm((int) $e['minutes'])) ?></td>
                                    <td class="small">
                                        <?php if (!$e['billable']): ?><span class="tk-pill">από την τράπεζα</span>
                                        <?php elseif ($e['invoice_number']): ?><a class="tk-pill" href="<?= url('/crm/invoices/' . (int) $e['invoice_id']) ?>">τιμολόγιο <?= e($e['invoice_number']) ?></a>
                                        <?php else: ?><span class="tk-pill is-warn">υπέρβαση · <?= e(money($e['rate'])) ?>/ώρα</span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body muted">Δεν έχει καταγραφεί χρόνος σε αυτό το συμβόλαιο.</div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="stack">
        <?php if ($unbilled && can('tickets.billing')): ?>
            <section class="card">
                <div class="card-body">
                    <h4><?= icon('receipt', 14) ?> Προς τιμολόγηση</h4>
                    <p><b><?= e(money($unbilledAmount)) ?></b> <span class="muted small">(<?= count($unbilled) ?> καταγραφές, χωρίς ΦΠΑ)</span></p>
                    <a class="btn btn-sm btn-primary" href="<?= url('/contracts/billing?company_id=' . (int) $c['company_id']) ?>"><?= icon('receipt', 14) ?> Τιμολόγηση</a>
                </div>
            </section>
        <?php endif; ?>
        <section class="card">
            <div class="card-body">
                <h4><?= icon('inbox', 14) ?> Tickets</h4>
                <?php if ($tickets): ?>
                    <ul class="tk-mini-list">
                        <?php foreach ($tickets as $t): ?>
                            <li><a href="<?= url('/tickets/' . (int) $t['id']) ?>"><span class="tk-number"><?= e($t['number']) ?></span> <?= e($t['subject']) ?></a> <?= Lists::badge('statuses', $t['status_id']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?><p class="muted small">Κανένα ticket.</p><?php endif; ?>
            </div>
        </section>
        <section class="card">
            <div class="card-body">
                <h4><?= icon('package', 14) ?> Εξοπλισμός</h4>
                <?php if ($assets): ?>
                    <ul class="tk-mini-list">
                        <?php foreach ($assets as $a): ?>
                            <li><a href="<?= url('/equipment/' . (int) $a['id']) ?>"><?= e($a['name']) ?></a> <span class="muted small"><?= e(Assets::kindLabel($a['kind'], $tid)) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?><p class="muted small">Κανένας εξοπλισμός δεν καλύπτεται ρητά.</p><?php endif; ?>
            </div>
        </section>
        <?php if ($c['notes']): ?>
            <section class="card"><div class="card-body"><h4><?= icon('message', 14) ?> Σημειώσεις</h4><p class="small"><?= nl2br(e($c['notes'])) ?></p></div></section>
        <?php endif; ?>
    </aside>
</div>

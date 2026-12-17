<?php
/**
 * Ticket, φάση 5: συμβόλαιο & εξοπλισμός, χρόνος εργασίας.
 * @var array $t  @var array $entries  @var ?array $contract  @var array $contracts  @var array $assets  @var ?array $asset
 * @var int $uid  @var bool $canReply  @var bool $canManage  @var string $tracking
 */
use App\Tickets\Assets;
use App\Tickets\Contracts;
use App\Tickets\Setup;

$tid = (int) $t['tenant_id'];
$canLink = $canReply && $t['company_id'];
$billDefault = $t['contract_id'] ? true : Setup::get('billable_default', $tid) === '1';
$total = array_sum(array_column($entries, 'minutes'));
$step = max(1, (int) Setup::get('time_unit', $tid));
?>
<?php if ($t['company_id'] || $contract || $asset): ?>
    <section class="card tk-contract" data-tk-contract>
        <div class="card-body">
            <h4><?= icon('file', 14) ?> Συμβόλαιο & εξοπλισμός</h4>
            <label class="tk-side-field">Συμβόλαιο
                <select class="input input-sm" data-tk-field="contract_id"<?= $canLink ? '' : ' disabled' ?>>
                    <option value="">— Χωρίς συμβόλαιο —</option>
                    <?php foreach ($contracts as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $t['contract_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e(Contracts::label($c)) ?></option><?php endforeach; ?>
                </select>
            </label>
            <?php if ($contract): ?>
                <?php $u = Contracts::usage($contract); ?>
                <?php if ($u['included']): ?><?= partial('tickets/contracts/_usage', ['u' => $u, 'c' => $contract, 'compact' => false]) ?><?php endif; ?>
                <?php if ($contract['coverage']): ?><p class="muted small tk-ct-coverage"><?= nl2br(e(mb_strimwidth((string) $contract['coverage'], 0, 300, '…'))) ?></p><?php endif; ?>
                <?php if (can('tickets.contracts')): ?><a class="small" href="<?= url('/contracts/' . (int) $contract['id']) ?>">Προβολή συμβολαίου →</a><?php endif; ?>
            <?php elseif (!$contracts && $t['company_id'] && can('tickets.contracts')): ?>
                <p class="muted small">Ο πελάτης δεν έχει συμβόλαιο. <a href="<?= url('/contracts/create?company_id=' . (int) $t['company_id']) ?>">Νέο συμβόλαιο</a></p>
            <?php endif; ?>
            <label class="tk-side-field">Εξοπλισμός
                <select class="input input-sm" data-tk-field="asset_id"<?= $canLink ? '' : ' disabled' ?>>
                    <option value="">— Κανένας —</option>
                    <?php foreach ($assets as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $t['asset_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= e(Assets::label($a)) ?></option><?php endforeach; ?>
                    <?php if ($asset && !in_array((int) $asset['id'], array_map('intval', array_column($assets, 'id')), true)): ?><option value="<?= (int) $asset['id'] ?>" selected><?= e(Assets::label($asset)) ?></option><?php endif; ?>
                </select>
            </label>
            <?php if ($asset): ?>
                <?php $w = Assets::warranty($asset, $tid); ?>
                <div class="small">
                    <a href="<?= url('/equipment/' . (int) $asset['id']) ?>"><?= e(Assets::kindLabel($asset['kind'], $tid)) ?> · ιστορικό</a>
                    <?php if ($w): ?> · <span class="tk-wr is-<?= e($w[0]) ?>"><?= e($w[1]) ?></span><?php endif; ?>
                </div>
            <?php elseif ($t['company_id'] && !$assets && can('tickets.assets')): ?>
                <p class="muted small"><a href="<?= url('/equipment/create?company_id=' . (int) $t['company_id']) ?>">Καταχώριση εξοπλισμού πελάτη</a></p>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($tracking !== 'off'): ?>
    <section class="card tk-timecard" data-tk-time>
        <div class="card-body">
            <h4><?= icon('clock', 14) ?> Χρόνος εργασίας <span class="muted small tk-cl-count"><?= e(Contracts::hm((int) $total)) ?></span></h4>
            <?php if ($entries): ?>
                <ul class="tk-time-list">
                    <?php foreach ($entries as $e): $inv = $e['invoice_id'] && !$e['invoice_deleted'] && $e['invoice_status'] !== 'cancelled'; ?>
                        <li>
                            <span class="tk-time-min tabular"><?= e(Contracts::hm((int) $e['minutes'])) ?></span>
                            <span class="tk-time-meta small">
                                <?= e((string) ($e['user_name'] ?? 'Σύστημα')) ?> · <?= e(format_date($e['worked_on'], 'd/m/Y')) ?>
                                <?php if ($e['note']): ?><span class="muted"> · <?= e($e['note']) ?></span><?php endif; ?>
                                <br>
                                <?php if ($inv): ?><a class="tk-pill" href="<?= url('/crm/invoices/' . (int) $e['invoice_id']) ?>">τιμολόγιο <?= e((string) $e['invoice_number']) ?></a>
                                <?php elseif ($e['contract_id'] && !$e['billable']): ?><span class="tk-pill">τράπεζα ωρών</span>
                                <?php elseif ($e['billable']): ?><span class="tk-pill is-warn"><?= $e['contract_id'] ? 'υπέρβαση' : 'χρεώσιμο' ?> · <?= e(money($e['rate'])) ?>/ώρα</span>
                                <?php else: ?><span class="tk-pill">μη χρεώσιμο</span><?php endif; ?>
                            </span>
                            <?php if (!$inv && ((int) $e['user_id'] === $uid || $canManage)): ?>
                                <button type="button" class="btn-icon" data-tk-time-del="<?= (int) $e['id'] ?>" title="Διαγραφή" aria-label="Διαγραφή καταγραφής"><?= icon('x', 11) ?></button>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted small">Δεν έχει καταγραφεί χρόνος.</p>
            <?php endif; ?>
            <?php if ($canReply): ?>
                <details class="tk-cl-addbox">
                    <summary class="small"><?= icon('plus', 12) ?> Καταγραφή χρόνου</summary>
                    <form class="tk-time-form" data-tk-time-add>
                        <div class="tk-time-row">
                            <input class="input input-sm" name="minutes" required placeholder="λεπτά ή 1:30" aria-label="Χρόνος (λεπτά ή ώρες:λεπτά)" inputmode="numeric" title="Λεπτά (π.χ. <?= $step * 2 ?>) ή ώρες:λεπτά (π.χ. 1:30)">
                            <input class="input input-sm" type="date" name="worked_on" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" aria-label="Ημερομηνία">
                        </div>
                        <input class="input input-sm" name="note" maxlength="500" placeholder="Τι έγινε (προαιρετικό)">
                        <input type="hidden" name="billable" value="0">
                        <label class="check small"><input type="checkbox" name="billable" value="1" <?= $billDefault ? 'checked' : '' ?>> <?= $t['contract_id'] ? 'Στο συμβόλαιο / χρεώσιμο' : 'Χρεώσιμο' ?></label>
                        <button class="btn btn-sm btn-primary"><?= icon('check', 12) ?> Καταγραφή</button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

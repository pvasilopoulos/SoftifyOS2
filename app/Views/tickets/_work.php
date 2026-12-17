<?php
/**
 * Πλευρική στήλη ticket: checklist και εγκρίσεις.
 * @var array $t  @var array $approvals  @var array $checklist  @var array $templates  @var array $members  @var int $uid  @var bool $canReply  @var bool $canManage
 */
use App\Tickets\Approvals;

$done = count(array_filter($checklist, static fn ($c) => $c['done_at'] !== null));
$total = count($checklist);
$pending = array_values(array_filter($approvals, static fn ($a) => $a['status'] === 'pending'));
$tidAttr = (int) $t['id'];
?>
<?php if ($checklist || $canReply): ?>
    <section class="card tk-checklist" data-tk-checklist="<?= $tidAttr ?>">
        <div class="card-body">
            <h4>
                <?= icon('check-square', 14) ?> Checklist
                <?php if ($total): ?><span class="muted small" data-tk-cl-progress><?= $done ?>/<?= $total ?></span><?php endif; ?>
            </h4>
            <?php if ($total): ?>
                <div class="tk-cl-bar" aria-hidden="true"><span style="width:<?= (int) round($done / $total * 100) ?>%"></span></div>
                <ul class="tk-cl-list"<?= $canReply ? ' data-tk-cl-sortable' : '' ?>>
                    <?php foreach ($checklist as $c): $overdue = !$c['done_at'] && $c['due_at'] && strtotime((string) $c['due_at']) < time(); ?>
                        <li class="tk-cl-item<?= $c['done_at'] ? ' is-done' : '' ?>" data-id="<?= (int) $c['id'] ?>">
                            <?php if ($canReply): ?><span class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 12) ?></span><?php endif; ?>
                            <label class="check">
                                <input type="checkbox" data-tk-cl-toggle="<?= (int) $c['id'] ?>" <?= $c['done_at'] ? 'checked' : '' ?><?= $canReply || (int) $c['assignee_id'] === $uid ? '' : ' disabled' ?>>
                                <span><?= e($c['title']) ?></span>
                            </label>
                            <?php if ($c['assignee_name'] || $c['due_at'] || $c['done_at']): ?>
                                <span class="tk-cl-meta muted small">
                                    <?php if ($c['assignee_name']): ?><span><?= e($c['assignee_name']) ?></span><?php endif; ?>
                                    <?php if ($c['due_at']): ?><span class="<?= $overdue ? 'tk-late' : '' ?>"><?= e(format_date($c['due_at'])) ?></span><?php endif; ?>
                                    <?php if ($c['done_at']): ?><span title="<?= e(format_date($c['done_at'])) ?>">✓ <?= e((string) $c['done_name']) ?></span><?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($canReply): ?><button type="button" class="btn-icon" data-tk-cl-delete="<?= (int) $c['id'] ?>" title="Διαγραφή βήματος" aria-label="Διαγραφή βήματος"><?= icon('x', 11) ?></button><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted small">Δεν υπάρχουν βήματα.</p>
            <?php endif; ?>
            <?php if ($canReply): ?>
                <details class="tk-cl-add">
                    <summary class="btn-link small"><?= icon('plus', 12) ?> Προσθήκη βήματος</summary>
                    <form class="stack-sm" data-tk-cl-add>
                        <input class="input input-sm" name="title" maxlength="255" placeholder="π.χ. Επικοινωνία με τον προμηθευτή" aria-label="Βήμα" required>
                        <div class="tk-cl-add-row">
                            <select class="input input-sm" name="assignee_id" aria-label="Υπεύθυνος βήματος">
                                <option value="">Χωρίς υπεύθυνο</option>
                                <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                            </select>
                            <input class="input input-sm" type="datetime-local" name="due_at" aria-label="Προθεσμία βήματος">
                        </div>
                        <button class="btn btn-sm btn-ghost">Προσθήκη</button>
                    </form>
                    <?php if ($templates): ?>
                        <select class="input input-sm" data-tk-cl-template aria-label="Εφαρμογή προτύπου">
                            <option value="">+ Από πρότυπο…</option>
                            <?php foreach ($templates as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </details>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($approvals || $canReply): ?>
    <section class="card tk-approvals" data-tk-approvals="<?= $tidAttr ?>">
        <div class="card-body">
            <h4><?= icon('check', 14) ?> Εγκρίσεις<?= $pending ? ' <span class="badge">' . count($pending) . '</span>' : '' ?></h4>
            <?php if ($approvals): ?>
                <ul class="tk-ap-list">
                    <?php foreach ($approvals as $a): [$stLabel, $stIcon] = Approvals::STATUSES[$a['status']] ?? [$a['status'], 'info']; ?>
                        <li class="tk-ap is-<?= e($a['status']) ?>">
                            <div><b><?= e($a['title']) ?></b></div>
                            <div class="muted small">
                                <?= icon($stIcon, 11) ?> <?= e($stLabel) ?> · <?= e((string) $a['approver_name']) ?>
                                <?php if ($a['requester_name']): ?> · ζήτησε <?= e($a['requester_name']) ?><?php endif; ?>
                                · <span title="<?= e(format_date($a['decided_at'] ?: $a['created_at'])) ?>"><?= e(time_ago($a['decided_at'] ?: $a['created_at'])) ?></span>
                            </div>
                            <?php if ($a['comment']): ?><div class="small tk-ap-comment"><?= nl2br(e($a['comment'])) ?></div><?php endif; ?>
                            <?php if ($a['status'] === 'pending'): ?>
                                <div class="tk-ap-actions">
                                    <?php if ((int) $a['approver_id'] === $uid): ?>
                                        <button type="button" class="btn btn-sm btn-primary" data-tk-ap-decide="<?= (int) $a['id'] ?>" data-decision="approve"><?= icon('check', 13) ?> Έγκριση</button>
                                        <button type="button" class="btn btn-sm btn-ghost" data-tk-ap-decide="<?= (int) $a['id'] ?>" data-decision="reject"><?= icon('x', 13) ?> Απόρριψη</button>
                                    <?php endif; ?>
                                    <?php if ((int) $a['requested_by'] === $uid || $canManage): ?>
                                        <button type="button" class="btn btn-sm btn-ghost" data-tk-ap-cancel="<?= (int) $a['id'] ?>">Ακύρωση</button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted small">Δεν έχουν ζητηθεί εγκρίσεις.</p>
            <?php endif; ?>
            <?php if ($canReply): ?>
                <details class="tk-ap-add">
                    <summary class="btn-link small"><?= icon('plus', 12) ?> Αίτημα έγκρισης</summary>
                    <form class="stack-sm" data-tk-ap-request>
                        <input class="input input-sm" name="title" maxlength="255" placeholder="Τι χρειάζεται έγκριση; π.χ. Δωρεάν αντικατάσταση" aria-label="Θέμα έγκρισης" required>
                        <select class="input input-sm" name="approver_id" aria-label="Εγκρίνων" required>
                            <option value="">Εγκρίνων…</option>
                            <?php foreach ($members as $m): if ((int) $m['id'] === $uid) continue; ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                        </select>
                        <textarea class="input input-sm" name="comment" rows="2" maxlength="1000" placeholder="Σχόλιο (προαιρετικό)" aria-label="Σχόλιο"></textarea>
                        <button class="btn btn-sm btn-ghost">Αποστολή αιτήματος</button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

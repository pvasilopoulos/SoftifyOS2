<?php
/**
 * Διαχείριση αποθηκευμένων προβολών λίστας (όλες του οργανισμού, ανά λίστα).
 *
 * @var string $entity
 * @var array  $def, $entities, $views, $roles
 */
use App\Crm\SavedViews;

$byScope = ['tenant' => [], 'role' => [], 'user' => []];
foreach ($views as $v) {
    $byScope[$v['scope']][] = $v;
}
$titles = ['tenant' => ['Οργανισμού', 'Τις βλέπουν όλοι στον οργανισμό'], 'role' => ['Ρόλων', 'Τις βλέπουν όσοι έχουν τον ρόλο'], 'user' => ['Προσωπικές', 'Προβολές που έφτιαξαν οι χρήστες για τον εαυτό τους']];
?>
<div class="page-header">
    <div>
        <h1>Προβολές λίστας</h1>
        <p class="subtitle">Αποθηκευμένες προβολές (στήλες, φίλτρα, ταξινόμηση) ανά οργανισμό, ρόλο και χρήστη</p>
    </div>
    <div class="actions">
        <a class="btn btn-ghost" href="<?= url('/crm/record-layouts') ?>"><?= icon('layout', 16) ?> Διατάξεις σελίδας</a>
        <a class="btn btn-ghost" href="<?= url('/crm/list-views', ['entity' => $entity]) ?>"><?= icon('columns', 16) ?> Ρυθμίσεις ευρετηρίων</a>
        <a class="btn btn-primary" href="<?= url($def['url'], ['sv' => 0]) ?>"><?= icon($def['icon'], 16) ?> Άνοιγμα λίστας</a>
    </div>
</div>

<div class="lv-layout">
    <aside class="lv-side">
        <div class="card">
            <div class="card-header"><h3>Λίστα</h3></div>
            <nav class="lv-entities">
                <?php foreach ($entities as $ek => $en): ?>
                    <a class="<?= $ek === $entity ? 'active' : '' ?>" href="<?= url('/crm/saved-views', ['entity' => $ek]) ?>"><?= icon($en['icon'], 16) ?> <?= e($en['label']) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="card">
            <div class="card-body small muted sv-admin-help">
                <p><strong>Πώς φτιάχνεται μια προβολή:</strong> ανοίξτε τη λίστα, ρυθμίστε φίλτρα, στήλες και ταξινόμηση και πατήστε «Προβολές → Νέα προβολή από την τρέχουσα».</p>
                <p><strong>Κλειδωμένη:</strong> οι χρήστες δεν αλλάζουν τις στήλες και τα φίλτρα της· αν θέλουν κάτι άλλο, το αποθηκεύουν ως δική τους προβολή.</p>
                <p><strong>Προεπιλογή:</strong> ανοίγει όταν κάποιος μπαίνει στη λίστα. Σειρά: δική του επιλογή → προσωπική → ρόλου → οργανισμού.</p>
            </div>
        </div>
    </aside>

    <div class="stack" data-sv-admin data-base="<?= e(url('/crm/saved-views/' . $entity)) ?>">
        <?php foreach ($byScope as $sk => $list): ?>
            <div class="card">
                <div class="card-header"><h3><?= e($titles[$sk][0]) ?> <span class="count"><?= count($list) ?></span></h3><span class="muted small"><?= e($titles[$sk][1]) ?></span></div>
                <?php if (!$list): ?>
                    <div class="card-body muted small">Καμία προβολή.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Προβολή</th><th><?= $sk === 'user' ? 'Χρήστης' : ($sk === 'role' ? 'Ρόλος' : 'Ορατότητα') ?></th><th>Ιδιότητες</th><th>Τελευταία αλλαγή</th><th class="text-right">Ενέργειες</th></tr></thead>
                            <tbody>
                            <?php foreach ($list as $v): ?>
                                <tr data-sv-admin-row="<?= $v['id'] ?>">
                                    <td>
                                        <div class="sv-admin-name">
                                            <span class="sv-ico" style="--c:<?= e($v['color'] ?? '#64748b') ?>"><?= icon($v['icon'] ?? 'list', 14) ?></span>
                                            <div><strong><?= e($v['name']) ?></strong><?php if ($v['description']): ?><small class="muted"><?= e($v['description']) ?></small><?php endif; ?></div>
                                        </div>
                                    </td>
                                    <td><?= $sk === 'user' ? e($v['owner_name'] ?? '—') : ($sk === 'role' ? e($v['role_label'] ?? '—') : 'Όλοι') ?></td>
                                    <td>
                                        <?php if ($v['is_default']): ?><span class="badge badge-primary"><?= icon('star', 11) ?> Προεπιλογή</span><?php endif; ?>
                                        <?php if ($v['locked']): ?><span class="badge"><?= icon('lock', 11) ?> Κλειδωμένη</span><?php endif; ?>
                                        <?php if (str_contains(json_encode($v['query']), '"@')): ?><span class="badge"><?= icon('calendar', 11) ?> Κυλιόμενες ημ/νίες</span><?php endif; ?>
                                        <?php $nq = count($v['query']); if ($nq): ?><span class="badge"><?= icon('filter', 11) ?> <?= $nq ?> φίλτρ<?= $nq === 1 ? 'ο' : 'α' ?></span><?php endif; ?>
                                    </td>
                                    <td class="small muted"><?= e(date('d/m/Y H:i', strtotime((string) ($v['updated_at'] ?? $v['created_at'])))) ?><?= $v['updated_by_name'] ? ' · ' . e($v['updated_by_name']) : '' ?></td>
                                    <td class="text-right nowrap">
                                        <a class="btn btn-ghost btn-sm btn-icon" href="<?= e(SavedViews::url($v, $def['url'])) ?>" title="Άνοιγμα"><?= icon('eye', 14) ?></a>
                                        <?php if ($sk !== 'user'): ?>
                                            <button type="button" class="btn btn-ghost btn-sm btn-icon" data-sv-admin-default="<?= $v['id'] ?>" data-on="<?= $v['is_default'] ?>" title="<?= $v['is_default'] ? 'Κατάργηση προεπιλογής' : 'Ορισμός ως προεπιλογή' ?>"><?= icon('star', 14) ?></button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-ghost btn-sm btn-icon" data-sv-admin-delete="<?= $v['id'] ?>" data-name="<?= e($v['name']) ?>" title="Διαγραφή"><?= icon('trash', 14) ?></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

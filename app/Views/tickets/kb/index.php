<?php
/**
 * Γνωσιακή βάση (ομάδα): άρθρα, κατηγορίες, αναζήτηση.
 * @var array $rows  @var array $votes  @var array $f  @var array $categories  @var bool $canEdit  @var string $helpUrl  @var array $settings
 */
use App\Tickets\Kb;

$active = $f['q'] !== '' || $f['category'] || $f['status'] !== '';
$editCat = null;
foreach ($categories as $c) {
    if ((int) $c['id'] === $f['category']) {
        $editCat = $c;
    }
}
$visBadge = ['public' => 'badge-success', 'portal' => 'badge-info', 'internal' => ''];
$open = $settings['kb_public'] === '1' || $settings['portal_enabled'] === '1';
?>
<div class="page-header">
    <div>
        <h1>Γνωσιακή βάση</h1>
        <p class="subtitle">Άρθρα για την ομάδα και για τους πελάτες στο κέντρο υποστήριξης</p>
    </div>
    <div class="actions">
        <?php if ($open): ?><a class="btn btn-ghost" href="<?= url($helpUrl) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> Κέντρο υποστήριξης</a><?php endif; ?>
        <?php if ($canEdit): ?><a class="btn btn-primary" href="<?= url('/kb/create' . ($f['category'] ? '?category=' . $f['category'] : '')) ?>"><?= icon('plus', 16) ?> Νέο άρθρο</a><?php endif; ?>
    </div>
</div>

<div class="kb-layout">
    <aside class="card kb-cats">
        <a class="tk-queue<?= !$f['category'] ? ' active' : '' ?>" href="<?= url('/kb') ?>"><?= icon('book', 15) ?> <span>Όλα τα άρθρα</span></a>
        <?php foreach ($categories as $c): ?>
            <a class="tk-queue<?= $f['category'] === (int) $c['id'] ? ' active' : '' ?>" href="<?= url('/kb', ['category' => (int) $c['id']]) ?>">
                <?= icon($c['icon'] ?: 'folder', 15) ?> <span><?= e($c['name']) ?></span>
                <?php if ($c['visibility'] !== 'public'): ?><?= icon($c['visibility'] === 'internal' ? 'lock' : 'user', 12) ?><?php endif; ?>
                <em><?= (int) $c['articles'] ?></em>
            </a>
        <?php endforeach; ?>
        <?php if ($canEdit): ?>
            <details class="kb-cat-form"<?= $editCat ? '' : '' ?>>
                <summary><?= icon($editCat ? 'edit' : 'plus', 14) ?> <?= $editCat ? 'Επεξεργασία κατηγορίας' : 'Νέα κατηγορία' ?></summary>
                <form method="post" action="<?= url('/kb/categories') ?>" class="stack">
                    <?= csrf_field() ?>
                    <?php if ($editCat): ?><input type="hidden" name="id" value="<?= (int) $editCat['id'] ?>"><?php endif; ?>
                    <input class="input input-sm" name="name" value="<?= e($editCat['name'] ?? '') ?>" placeholder="Όνομα" maxlength="120" required aria-label="Όνομα κατηγορίας">
                    <input class="input input-sm" name="description" value="<?= e($editCat['description'] ?? '') ?>" placeholder="Περιγραφή (προαιρετική)" maxlength="255" aria-label="Περιγραφή">
                    <select class="input input-sm" name="visibility" aria-label="Ορατότητα">
                        <?php foreach (Kb::VISIBILITY as $k => $l): ?><option value="<?= e($k) ?>" <?= ($editCat['visibility'] ?? 'public') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                    <div class="kb-row2">
                        <input class="input input-sm" name="icon" value="<?= e($editCat['icon'] ?? '') ?>" placeholder="Εικονίδιο (π.χ. printer)" maxlength="30" aria-label="Εικονίδιο">
                        <input class="input input-sm" type="number" name="sort" value="<?= (int) ($editCat['sort'] ?? 0) ?>" aria-label="Σειρά" title="Σειρά">
                    </div>
                    <button class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Αποθήκευση</button>
                </form>
                <?php if ($editCat): ?>
                    <form method="post" action="<?= url('/kb/categories/' . (int) $editCat['id'] . '/delete') ?>" data-confirm="Διαγραφή της κατηγορίας «<?= e($editCat['name']) ?>»; Τα άρθρα της θα μείνουν χωρίς κατηγορία.">
                        <?= csrf_field() ?>
                        <button class="btn btn-ghost btn-sm danger"><?= icon('trash', 14) ?> Διαγραφή κατηγορίας</button>
                    </form>
                <?php endif; ?>
            </details>
        <?php endif; ?>
    </aside>

    <div class="card">
        <form class="toolbar" method="get" action="<?= url('/kb') ?>">
            <div class="search-box"><?= icon('search', 16) ?><input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Αναζήτηση σε τίτλους, λέξεις-κλειδιά και κείμενο…" data-autosubmit-delay></div>
            <select class="input" name="status" data-autosubmit aria-label="Κατάσταση">
                <option value="">Κάθε κατάσταση</option>
                <?php foreach (Kb::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <?php if ($f['category']): ?><input type="hidden" name="category" value="<?= (int) $f['category'] ?>"><?php endif; ?>
            <?php if ($active): ?><a class="btn btn-ghost btn-sm" href="<?= url('/kb') ?>"><?= icon('x', 14) ?> Καθαρισμός</a><?php endif; ?>
        </form>
        <?php if ($rows): ?>
            <div class="table-wrap">
                <table class="table kb-table">
                    <thead><tr><th>Άρθρο</th><th>Κατηγορία</th><th>Ορατότητα</th><th>Κατάσταση</th><th class="text-right">Προβολές</th><th class="text-right" title="Σας βοήθησε; Ναι / Όχι">Βοήθησε</th><th>Ενημέρωση</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): $v = $votes[(int) $r['id']] ?? null; ?>
                            <tr>
                                <td><a href="<?= url('/kb/' . (int) $r['id']) ?>"><b><?= e($r['title']) ?></b></a><?= $v && (int) $v['pinned'] ? ' ' . icon('pin', 12) : '' ?>
                                    <?php if ($r['excerpt']): ?><div class="muted small kb-excerpt"><?= e(mb_strimwidth((string) $r['excerpt'], 0, 140, '…')) ?></div><?php endif; ?></td>
                                <td class="small"><?= e($r['category_name'] ?: '—') ?></td>
                                <td><span class="badge <?= $visBadge[$r['visibility']] ?? '' ?>"><?= e(Kb::VISIBILITY[$r['visibility']] ?? $r['visibility']) ?></span></td>
                                <td class="small"><?= e(Kb::STATUSES[$r['status']] ?? $r['status']) ?></td>
                                <td class="text-right tabular"><?= (int) $r['views'] ?></td>
                                <td class="text-right tabular small"><?= $v ? (int) $v['helpful_yes'] . ' / ' . (int) $v['helpful_no'] : '—' ?></td>
                                <td class="small"><?= e(time_ago((string) $r['updated_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty"><?= icon('book', 32) ?><p><?= $active ? 'Κανένα άρθρο με αυτά τα φίλτρα.' : 'Δεν υπάρχουν ακόμη άρθρα. Γράψτε οδηγίες και λύσεις για συχνά προβλήματα· οι πελάτες τις βρίσκουν στο κέντρο υποστήριξης και το SoftiAI τις χρησιμοποιεί στις προτάσεις απαντήσεων.' ?></p></div>
        <?php endif; ?>
    </div>
</div>

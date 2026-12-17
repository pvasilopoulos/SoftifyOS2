<?php
/** Άρθρο γνωσιακής βάσης (ομάδα). Το body_html είναι καθαρισμένο στην αποθήκευση. @var array $a  @var bool $canEdit  @var ?string $author  @var ?string $editor  @var string $helpUrl */
use App\Tickets\Kb;

$public = $a['status'] === 'published' && $a['visibility'] !== 'internal';
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/kb' . ($a['category_id'] ? '?category=' . (int) $a['category_id'] : '')) ?>"><?= icon('back', 14) ?> Γνωσιακή βάση<?= $a['category_name'] ? ' · ' . e($a['category_name']) : '' ?></a>
        <h1><?= e($a['title']) ?></h1>
        <p class="subtitle">
            <span class="badge"><?= e(Kb::STATUSES[$a['status']] ?? $a['status']) ?></span>
            <span class="badge"><?= e(Kb::VISIBILITY[$a['visibility']] ?? $a['visibility']) ?></span>
            <?= (int) $a['views'] ?> προβολές · βοήθησε <?= (int) $a['helpful_yes'] ?> / δεν βοήθησε <?= (int) $a['helpful_no'] ?>
        </p>
    </div>
    <div class="actions">
        <?php if ($public): ?><a class="btn btn-ghost" href="<?= url($helpUrl . '/a/' . rawurlencode((string) $a['slug'])) ?>" target="_blank" rel="noopener"><?= icon('external', 15) ?> Όπως το βλέπει ο πελάτης</a><?php endif; ?>
        <?php if ($canEdit): ?>
            <a class="btn btn-primary" href="<?= url('/kb/' . (int) $a['id'] . '/edit') ?>"><?= icon('edit', 15) ?> Επεξεργασία</a>
            <form method="post" action="<?= url('/kb/' . (int) $a['id'] . '/delete') ?>" data-confirm="Διαγραφή του άρθρου «<?= e($a['title']) ?>»;">
                <?= csrf_field() ?>
                <button class="btn btn-ghost danger" aria-label="Διαγραφή"><?= icon('trash', 15) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
<div class="kb-show">
    <article class="card card-body kb-prose"><?= $a['body_html'] ?></article>
    <aside class="card card-body kb-meta small">
        <dl>
            <dt>Δημιουργία</dt><dd><?= e(format_date((string) $a['created_at'])) ?><?= $author ? ' · ' . e($author) : '' ?></dd>
            <dt>Τελευταία αλλαγή</dt><dd><?= e(format_date((string) ($a['updated_at'] ?: $a['created_at']))) ?><?= $editor ? ' · ' . e($editor) : '' ?></dd>
            <?php if ($a['published_at']): ?><dt>Δημοσίευση</dt><dd><?= e(format_date((string) $a['published_at'])) ?></dd><?php endif; ?>
            <?php if ($a['keywords']): ?><dt>Λέξεις-κλειδιά</dt><dd><?= e($a['keywords']) ?></dd><?php endif; ?>
            <dt>Διεύθυνση</dt><dd><code><?= e($helpUrl . '/a/' . $a['slug']) ?></code></dd>
        </dl>
    </aside>
</div>

<?php
/**
 * Άρθρο γνωσιακής βάσης. Το body_html είναι καθαρισμένο στην αποθήκευση (HtmlSanitizer, allowlist) — δεν περιέχει scripts / on* / iframes.
 * @var array $a  @var array $related  @var ?string $vote  @var string $base  @var bool $portalOn  @var ?array $customer  @var array $s
 */
?>
<nav class="hc-crumbs"><a href="<?= url($base) ?>">Αρχική</a>
    <?php if ($a['category_id']): ?><span>›</span> <a href="<?= url($base . '/c/' . (int) $a['category_id']) ?>"><?= e($a['category_name']) ?></a><?php endif; ?>
</nav>
<div class="hc-article-layout">
    <article class="hc-article card">
        <h1><?= e($a['title']) ?></h1>
        <p class="muted small">Ενημερώθηκε <?= e(format_date((string) ($a['updated_at'] ?: $a['created_at']))) ?></p>
        <div class="hc-prose"><?= $a['body_html'] ?></div>
        <div class="hc-feedback" id="feedback">
            <?php if ($vote): ?>
                <span><?= icon('check', 15) ?> Ευχαριστούμε για την απάντησή σας!</span>
            <?php else: ?>
                <span>Σας βοήθησε αυτό το άρθρο;</span>
            <?php endif; ?>
            <form method="post" action="<?= url($base . '/a/' . rawurlencode((string) $a['slug']) . '/vote') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-sm <?= $vote === 'y' ? 'btn-primary' : 'btn-ghost' ?>" name="helpful" value="1">Ναι</button>
                <button class="btn btn-sm <?= $vote === 'n' ? 'btn-primary' : 'btn-ghost' ?>" name="helpful" value="0">Όχι</button>
            </form>
        </div>
    </article>
    <aside class="stack">
        <?php if ($related): ?>
            <section class="card hc-side">
                <h3>Σχετικά άρθρα</h3>
                <ul><?php foreach ($related as $r): ?><li><a href="<?= url($base . '/a/' . rawurlencode((string) $r['slug'])) ?>"><?= e($r['title']) ?></a></li><?php endforeach; ?></ul>
            </section>
        <?php endif; ?>
        <?= partial('portal/_contact', ['base' => $base, 'portalOn' => $portalOn, 'customer' => $customer, 's' => $s]) ?>
    </aside>
</div>

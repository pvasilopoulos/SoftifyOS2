<?php /** Λίστα άρθρων. @var array $rows  @var string $base */ ?>
<ul class="hc-list">
    <?php foreach ($rows as $r): ?>
        <li>
            <a href="<?= url($base . '/a/' . rawurlencode((string) $r['slug'])) ?>">
                <b><?= icon('file', 15) ?> <?= e($r['title']) ?></b>
                <?php if (!empty($r['excerpt'])): ?><span><?= e(mb_strimwidth((string) $r['excerpt'], 0, 180, '…')) ?></span><?php endif; ?>
                <?php if (!empty($r['category_name'])): ?><small><?= e($r['category_name']) ?></small><?php endif; ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

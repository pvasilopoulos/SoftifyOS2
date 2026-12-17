<?php
/**
 * Φόρμα ιστοσελίδας: αυτόνομη σελίδα ή ενσωμάτωση σε iframe (?embed=1, χωρίς κεφαλίδα). Χωρίς scripts.
 * @var string $content  @var array $org  @var bool $embed
 */
$__color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($org['color'] ?? '')) ? $org['color'] : '#6366f1';
?>
<!DOCTYPE html>
<html lang="el" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title ?? '') ?> · <?= e($org['name']) ?></title>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/portal.css') ?>">
    <style>:root { --primary: <?= e($__color) ?>; --primary-600: <?= e($__color) ?>; --hc-brand: <?= e($__color) ?>; }</style>
</head>
<body class="hc-body<?= $embed ? ' hc-embed' : '' ?>">
<?php if (!$embed): ?>
    <header class="hc-top"><div class="hc-wrap hc-top-inner"><span class="hc-brand"><span class="hc-logo"><?= e(mb_strtoupper(mb_substr((string) $org['name'], 0, 1))) ?></span><span><b><?= e($org['name']) ?></b></span></span></div></header>
<?php endif; ?>
<main class="hc-wrap hc-main hc-narrow"><?= $content ?></main>
</body>
</html>

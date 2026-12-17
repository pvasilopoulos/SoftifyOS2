<?php
/**
 * Δημόσιο κέντρο υποστήριξης οργανισμού (/help/{org}). Χωρίς scripts της εφαρμογής· μόνο εναλλαγή θέματος.
 * @var string $content  @var array $org  @var string $base  @var ?array $customer  @var array $s  @var bool $kbOpen  @var bool $portalOn
 */
use App\Core\Session;

$__color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($org['color'] ?? '')) ? $org['color'] : '#6366f1';
$__title = (string) ($s['portal_title'] ?? 'Κέντρο υποστήριξης');
?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="<?= $customer ? 'noindex, nofollow' : 'index, follow' ?>">
    <title><?= e($title ?? '') ?> · <?= e($org['name']) ?></title>
    <script>(function (d) { d.dataset.theme = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); })(document.documentElement);</script>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='<?= rawurlencode($__color) ?>'/><text x='50%' y='56%' text-anchor='middle' dominant-baseline='middle' font-family='Arial' font-weight='700' font-size='18' fill='white'><?= e(mb_strtoupper(mb_substr((string) $org['name'], 0, 1))) ?></text></svg>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/portal.css') ?>">
    <style>:root { --primary: <?= e($__color) ?>; --primary-600: <?= e($__color) ?>; --hc-brand: <?= e($__color) ?>; }</style>
</head>
<body class="hc-body">
<header class="hc-top">
    <div class="hc-wrap hc-top-inner">
        <a class="hc-brand" href="<?= url($base) ?>">
            <span class="hc-logo"><?= e(mb_strtoupper(mb_substr((string) $org['name'], 0, 1))) ?></span>
            <span><b><?= e($org['name']) ?></b><small><?= e($__title) ?></small></span>
        </a>
        <nav class="hc-nav" aria-label="Κέντρο υποστήριξης">
            <?php if ($kbOpen): ?><a href="<?= url($base) ?>"><?= icon('book', 15) ?> <span>Γνωσιακή βάση</span></a><?php endif; ?>
            <?php if ($portalOn): ?>
                <?php if ($customer): ?>
                    <a href="<?= url($base . '/tickets') ?>"><?= icon('inbox', 15) ?> <span>Τα αιτήματά μου</span></a>
                    <?php if (($s['portal_new_tickets'] ?? '1') === '1'): ?><a class="btn btn-primary btn-sm" href="<?= url($base . '/tickets/new') ?>" aria-label="Νέο αίτημα"><?= icon('plus', 14) ?> <span>Νέο αίτημα</span></a><?php endif; ?>
                    <form method="post" action="<?= url($base . '/logout') ?>" class="hc-logout">
                        <?= csrf_field() ?>
                        <button class="btn-icon" title="Αποσύνδεση (<?= e($customer['email']) ?>)" aria-label="Αποσύνδεση"><?= icon('logout', 16) ?></button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-ghost btn-sm" href="<?= url($base . '/login') ?>" aria-label="Σύνδεση πελάτη"><?= icon('user', 14) ?> <span>Σύνδεση πελάτη</span></a>
                <?php endif; ?>
            <?php endif; ?>
            <button class="btn-icon" type="button" data-hc-theme aria-label="Εναλλαγή θέματος"><span class="theme-light"><?= icon('moon', 16) ?></span><span class="theme-dark"><?= icon('sun', 16) ?></span></button>
        </nav>
    </div>
</header>
<main class="hc-wrap hc-main">
    <?php if ($__m = Session::getFlash('portal_ok')): ?><div class="alert alert-success"><?= icon('check', 16) ?> <?= e($__m) ?></div><?php endif; ?>
    <?php if ($__m = Session::getFlash('portal_error')): ?><div class="alert alert-danger"><?= icon('alert', 16) ?> <?= e($__m) ?></div><?php endif; ?>
    <?= $content ?>
</main>
<footer class="hc-wrap hc-foot">© <?= date('Y') ?> <?= e($org['name']) ?></footer>
<script>
document.querySelectorAll('[data-hc-theme]').forEach(function (b) {
    b.addEventListener('click', function () {
        var d = document.documentElement, t = d.dataset.theme === 'dark' ? 'light' : 'dark';
        d.dataset.theme = t; localStorage.setItem('theme', t);
    });
});
</script>
</body>
</html>

<?php
use App\Core\Session;

$appName = setting('app_name', 'SoftifyOS');
$__login = App\Core\Branding::loginTexts();
?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? '') ?> · <?= e($appName) ?></title>
    <script>(function (d, def) { d.dataset.theme = localStorage.getItem('theme') || (def === 'light' || def === 'dark' ? def : (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')); })(document.documentElement, <?= json_encode(App\Core\Branding::defaultTheme()) ?>);</script>
<?php if ($__fav = App\Core\Branding::faviconUrl()): ?>
    <link rel="icon" href="<?= e($__fav) ?>">
<?php else: ?>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='<?= rawurlencode(App\Core\Branding::color(0)) ?>'/><text x='50%' y='56%' text-anchor='middle' dominant-baseline='middle' font-family='Arial' font-weight='700' font-size='18' fill='white'><?= e(mb_strtoupper(mb_substr($appName, 0, 1))) ?></text></svg>">
<?php endif; ?>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php if ($__brandCss = App\Core\Branding::css(0)): ?>
    <style id="brand-css"><?= $__brandCss ?></style>
<?php endif; ?>
</head>
<body class="auth-body">
<div class="auth-page">
    <section class="auth-hero" aria-hidden="true">
        <div class="brand brand-lg"><?php if ($__logo = App\Core\Branding::logoUrl(null, true)): ?><span class="brand-logo has-img"><img src="<?= e($__logo) ?>" alt=""></span><?php else: ?><span class="brand-logo"><?= e(mb_strtoupper(mb_substr($appName, 0, 1))) ?></span><?php endif; ?><span class="brand-name"><?= e($appName) ?></span></div>
        <div class="auth-hero-inner">
            <span class="auth-eyebrow">Όλη η επιχείρηση σε ένα σημείο</span>
            <h1><?= e($__login['title'] !== '' ? $__login['title'] : 'Πελάτες, ομάδα και δεδομένα, μαζί και με ασφάλεια.') ?></h1>
            <p class="auth-lead"><?= e($__login['subtitle'] !== '' ? $__login['subtitle'] : 'Πωλήσεις, δραστηριότητες, τιμολόγηση και επικοινωνία της ομάδας, με τη βοήθεια του SoftiAI.') ?></p>
            <ul class="auth-features">
                <li><?= icon('briefcase') ?><strong>CRM &amp; πωλήσεις</strong><span>Πελάτες, ευκαιρίες, εργασίες και ημερολόγιο.</span></li>
                <li><?= icon('sparkles') ?><strong>SoftiAI</strong><span>Συνόψεις, προτάσεις και αναζήτηση στο διαδίκτυο.</span></li>
                <li><?= icon('message') ?><strong>Μηνύματα ομάδας</strong><span>Συνομιλίες, κανάλια και αρχεία σε πραγματικό χρόνο.</span></li>
                <li><?= icon('shield') ?><strong>Ασφάλεια</strong><span>Ρόλοι, δικαιώματα, 2FA και καταγραφή ενεργειών.</span></li>
            </ul>
        </div>
        <div class="auth-hero-foot">© <?= date('Y') ?> <?= e($appName) ?></div>
    </section>
    <section class="auth-main">
        <div class="auth-card">
            <div class="brand brand-lg"><?php if ($__logo = App\Core\Branding::logoUrl(null, true)): ?><span class="brand-logo has-img"><img src="<?= e($__logo) ?>" alt=""></span><?php else: ?><span class="brand-logo"><?= e(mb_strtoupper(mb_substr($appName, 0, 1))) ?></span><?php endif; ?><span class="brand-name"><?= e($appName) ?></span></div>
            <?php if ($__m = App\Core\SecurityPolicy::maintenance()): ?>
                <div class="alert alert-warning"><?= icon('alert', 16) ?> <?= e($__m['message'] !== '' ? $__m['message'] : 'Η εφαρμογή είναι σε συντήρηση. Δοκιμάστε ξανά σε λίγο.') ?></div>
            <?php endif; ?>
            <?php if ($msg = Session::getFlash('login_error')): ?>
                <div class="alert alert-danger"><?= icon('alert', 16) ?> <?= e($msg) ?></div>
            <?php endif; ?>
            <?php if ($msg = Session::getFlash('login_info')): ?>
                <div class="alert alert-info"><?= icon('check', 16) ?> <?= e($msg) ?></div>
            <?php endif; ?>
            <?= $content ?>
        </div>
        <button class="btn-icon auth-theme" data-theme-toggle aria-label="Εναλλαγή θέματος">
            <span class="theme-light"><?= icon('moon') ?></span>
            <span class="theme-dark"><?= icon('sun') ?></span>
        </button>
    </section>
</div>
<script>window.APP = {base: <?= json_encode(App\Core\App::$basePath) ?>, csrf: '', nav: [], toasts: []};</script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>

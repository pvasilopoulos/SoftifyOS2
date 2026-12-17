<?php
use App\Core\Session;

$appName = setting('app_name', 'SoftifyOS');
?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? '') ?> · <?= e($appName) ?></title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="auth-body">
<div class="auth-page">
    <section class="auth-hero" aria-hidden="true">
        <div class="brand brand-lg"><span class="brand-logo">S</span><span class="brand-name"><?= e($appName) ?></span></div>
        <div class="auth-hero-inner">
            <span class="auth-eyebrow">Όλη η επιχείρηση σε ένα σημείο</span>
            <h1>Πελάτες, ομάδα και δεδομένα, μαζί και με ασφάλεια.</h1>
            <p class="auth-lead">Πωλήσεις, δραστηριότητες, τιμολόγηση και επικοινωνία της ομάδας, με τη βοήθεια του SoftiAI.</p>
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
            <div class="brand brand-lg"><span class="brand-logo">S</span><span class="brand-name"><?= e($appName) ?></span></div>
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

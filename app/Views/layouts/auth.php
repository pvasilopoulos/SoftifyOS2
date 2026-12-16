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
    <section class="auth-hero">
        <div class="auth-hero-inner">
            <div class="brand brand-lg"><span class="brand-logo">S</span><span class="brand-name"><?= e($appName) ?></span></div>
            <h1>Διαχείριση χρηστών,<br>χωρίς συμβιβασμούς.</h1>
            <ul class="auth-features">
                <li><?= icon('shield') ?> Ρόλοι με ιεραρχία και κληρονομιά</li>
                <li><?= icon('key') ?> Ατομικά δικαιώματα allow / deny με λήξη</li>
                <li><?= icon('lock') ?> Έλεγχος δύο βημάτων (TOTP)</li>
                <li><?= icon('activity') ?> Πλήρης καταγραφή κάθε ενέργειας</li>
            </ul>
        </div>
    </section>
    <section class="auth-main">
        <div class="auth-card">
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

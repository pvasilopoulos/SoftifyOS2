<?php $standalone = $standalone ?? true; ?>
<?php if ($standalone): ?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($code) ?> · <?= e($title) ?></title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || 'light';</script>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="auth-body">
<?php endif; ?>
<div class="error-page">
    <div class="error-code"><?= e($code) ?></div>
    <h1><?= e($title) ?></h1>
    <?php if (!empty($message)): ?><p class="muted"><?= e($message) ?></p><?php endif; ?>
    <?php if (!empty($detail)): ?><pre class="error-detail"><?= e($detail) ?></pre><?php endif; ?>
    <div class="error-actions">
        <a class="btn btn-ghost" href="javascript:history.back()"><?= icon('back', 16) ?> Πίσω</a>
        <a class="btn btn-primary" href="<?= url('/') ?>"><?= icon('home', 16) ?> Αρχική</a>
    </div>
</div>
<?php if ($standalone): ?>
</body>
</html>
<?php endif; ?>

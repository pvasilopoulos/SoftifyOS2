<?php
/** @var array $me */
$appName = setting('app_name', 'SoftifyOS');
?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#6366f1">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Επισκέψεις">
    <title>Επισκέψεις · <?= e($appName) ?></title>
    <link rel="manifest" href="<?= url('/field/manifest') ?>">
    <link rel="icon" href="<?= asset('field/icon.svg') ?>">
    <link rel="apple-touch-icon" href="<?= asset('field/icon.svg') ?>">
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('field/field.css') ?>">
</head>
<body class="fx-body">
<div class="fx" data-fx
     data-base="<?= e(rtrim(url('/'), '/')) ?>"
     data-user="<?= (int) $me['id'] ?>"
     data-sw="<?= e(url('/field/sw')) ?>"
     data-scope="<?= e(url('/field')) ?>">
    <header class="fx-top">
        <a class="fx-icon-btn" href="<?= url('/') ?>" aria-label="Πίσω στην εφαρμογή" title="Πίσω στην εφαρμογή"><?= icon('home', 20) ?></a>
        <div class="fx-day">
            <button type="button" class="fx-icon-btn" data-fx-day="-1" aria-label="Προηγούμενη ημέρα">‹</button>
            <button type="button" class="fx-date" data-fx-today><span data-fx-date-label>Σήμερα</span><small data-fx-date-sub></small></button>
            <button type="button" class="fx-icon-btn" data-fx-day="1" aria-label="Επόμενη ημέρα">›</button>
        </div>
        <button type="button" class="fx-net" data-fx-net title="Κατάσταση σύνδεσης"><i></i><span>Online</span></button>
    </header>

    <div class="fx-banner" data-fx-banner hidden></div>

    <section class="fx-summary" data-fx-summary>
        <div class="fx-progress"><i data-fx-bar style="width:0"></i></div>
        <div class="fx-stats">
            <span><b data-fx-done>0</b> / <b data-fx-total>0</b> ολοκληρώθηκαν</span>
            <span class="fx-me"><?= e($me['name']) ?></span>
        </div>
    </section>

    <main class="fx-list" data-fx-list aria-live="polite">
        <div class="fx-skel"></div><div class="fx-skel"></div><div class="fx-skel"></div>
    </main>

    <button type="button" class="fx-fab" data-fx-adhoc><?= icon('plus', 20) ?> <span>Επίσκεψη</span></button>
</div>

<!-- Λεπτομέρειες επίσκεψης -->
<div class="fx-sheet" data-fx-sheet hidden role="dialog" aria-modal="true" aria-labelledby="fx-sheet-title">
    <div class="fx-sheet-inner">
        <header class="fx-sheet-head">
            <button type="button" class="fx-icon-btn" data-fx-close aria-label="Κλείσιμο">‹</button>
            <h2 id="fx-sheet-title" data-fx-sheet-title></h2>
        </header>
        <div class="fx-sheet-body" data-fx-sheet-body></div>
    </div>
</div>

<!-- Επίσκεψη εκτός προγράμματος -->
<div class="fx-sheet" data-fx-places hidden role="dialog" aria-modal="true" aria-label="Νέα επίσκεψη">
    <div class="fx-sheet-inner">
        <header class="fx-sheet-head">
            <button type="button" class="fx-icon-btn" data-fx-close aria-label="Κλείσιμο">‹</button>
            <h2>Επίσκεψη εκτός προγράμματος</h2>
        </header>
        <div class="fx-sheet-body">
            <input type="search" class="input fx-search" placeholder="Πελάτης, υποκατάστημα ή διεύθυνση…" data-fx-places-q autocomplete="off">
            <ul class="fx-places" data-fx-places-list></ul>
        </div>
    </div>
</div>

<!-- Υπογραφή -->
<div class="fx-sheet" data-fx-sign hidden role="dialog" aria-modal="true" aria-label="Υπογραφή πελάτη">
    <div class="fx-sheet-inner">
        <header class="fx-sheet-head">
            <button type="button" class="fx-icon-btn" data-fx-close aria-label="Κλείσιμο">‹</button>
            <h2>Υπογραφή πελάτη</h2>
        </header>
        <div class="fx-sheet-body">
            <input class="input" placeholder="Ονοματεπώνυμο υπογράφοντος" data-fx-signer maxlength="150">
            <canvas class="fx-pad" data-fx-pad aria-label="Περιοχή υπογραφής"></canvas>
            <div class="fx-row">
                <button type="button" class="btn btn-ghost" data-fx-pad-clear>Καθαρισμός</button>
                <button type="button" class="btn btn-primary" data-fx-pad-save>Αποθήκευση υπογραφής</button>
            </div>
        </div>
    </div>
</div>

<div class="fx-toast" data-fx-toast hidden></div>
<script src="<?= asset('field/field.js') ?>"></script>
</body>
</html>

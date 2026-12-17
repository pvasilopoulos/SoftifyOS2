<?php
/** @var array $cron, array $db, array $biggest, array $dirs, ?int $disk, array $php, array $mail, array $errors */
$ago = static function (int $ts): string {
    $d = time() - $ts;
    return $d < 90 ? 'μόλις τώρα' : ($d < 5400 ? round($d / 60) . ' λεπτά πριν' : ($d < 172800 ? round($d / 3600) . ' ώρες πριν' : round($d / 86400) . ' ημέρες πριν'));
};
$filesTotal = array_sum(array_column($dirs, 'size'));
?>
<div class="page-header">
    <div>
        <h1><?= icon('activity', 22) ?> Κατάσταση συστήματος</h1>
        <p class="subtitle">Εργασίες παρασκηνίου, χώρος βάσης και αρχείων, περιβάλλον PHP και πρόσφατα σφάλματα.</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="<?= url('/settings/status') ?>"><?= icon('refresh', 16) ?> Ανανέωση</a></div>
</div>

<div class="ms-grid st-tiles">
    <div class="ms-tile"><span class="ms-dot <?= $cron['late'] ? 'warn' : 'on' ?>"></span><div><strong>Cron</strong><small><?= $cron['at'] ? 'Τελευταία εκτέλεση ' . e($ago($cron['at'])) : 'Δεν έχει τρέξει ποτέ' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot on"></span><div><strong>Βάση δεδομένων</strong><small><?= e(format_bytes((int) $db['size'])) ?> · <?= (int) $db['tables'] ?> πίνακες</small></div></div>
    <div class="ms-tile"><span class="ms-dot on"></span><div><strong>Αρχεία</strong><small><?= e(format_bytes($filesTotal)) ?><?= $disk !== null ? ' · ελεύθερα ' . e(format_bytes($disk)) : '' ?></small></div></div>
    <div class="ms-tile"><span class="ms-dot <?= $mail['failed'] ? 'warn' : ($mail['driver'] === 'Απενεργοποιημένο' ? '' : 'on') ?>"></span><div><strong>Email</strong><small><?= e($mail['driver']) ?> · 7 ημ.: <?= $mail['sent'] ?> στάλθηκαν<?= $mail['failed'] ? ', ' . $mail['failed'] . ' απέτυχαν' : '' ?></small></div></div>
</div>

<?php if ($cron['late']): ?>
    <div class="alert alert-warning" style="display:block;margin:16px 0">
        <?= icon('alert', 14) ?> Το cron δεν έχει τρέξει τα τελευταία 15 λεπτά. Χωρίς αυτό δεν στέλνονται υπενθυμίσεις και σύνοψη email.
        Ορίστε στο Plesk (Scheduled Tasks) εκτέλεση κάθε 5 λεπτά: <code>php <?= e(str_replace('\\', '/', BASE_PATH)) ?>/scripts/cron.php</code>
    </div>
<?php endif; ?>

<div class="st-grid">
    <div class="card">
        <div class="card-header"><h3><?= icon('database', 16) ?> Βάση δεδομένων</h3><span class="muted"><?= e($db['version']) ?></span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Μεγαλύτεροι πίνακες</th><th style="text-align:right">Γραμμές (περίπου)</th><th style="text-align:right">Μέγεθος</th></tr></thead>
                <tbody>
                    <?php foreach ($biggest as $t): ?>
                        <tr><td><code><?= e($t['name']) ?></code></td><td style="text-align:right"><?= number_format((int) $t['rows'], 0, ',', '.') ?></td><td style="text-align:right"><?= e(format_bytes((int) $t['size'])) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('folder', 16) ?> Αποθηκευτικός χώρος</h3></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Φάκελος</th><th style="text-align:right">Αρχεία</th><th style="text-align:right">Μέγεθος</th></tr></thead>
                <tbody>
                    <?php foreach ($dirs as $d): ?>
                        <tr>
                            <td><?= e($d['label']) ?><div class="muted"><code><?= e($d['path']) ?></code></div></td>
                            <td style="text-align:right"><?= $d['missing'] ? '—' : number_format($d['count'], 0, ',', '.') ?></td>
                            <td style="text-align:right"><?= $d['missing'] ? '—' : e(format_bytes($d['size'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('code', 16) ?> PHP</h3><span class="muted"><?= e($php['version']) ?> · <?= e($php['sapi']) ?></span></div>
        <div class="card-body stack">
            <dl class="st-dl">
                <dt>Όριο μνήμης</dt><dd><?= e((string) $php['memory']) ?></dd>
                <dt>Μέγιστο ανέβασμα</dt><dd><?= e((string) $php['upload']) ?> (POST <?= e((string) $php['post']) ?>)</dd>
            </dl>
            <div class="st-ext">
                <?php foreach ($php['ext'] as [$name, $ok]): ?>
                    <span class="badge <?= $ok ? 'st-ok' : 'st-miss' ?>" title="<?= $ok ? 'Διαθέσιμο' : 'Λείπει' ?>"><?= icon($ok ? 'check' : 'x', 12) ?> <?= e($name) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><?= icon('alert', 16) ?> Πρόσφατα σφάλματα</h3><span class="muted">storage/logs/app.log</span></div>
        <?php if (!$errors): ?>
            <div class="empty"><?= icon('check', 28) ?><p>Δεν υπάρχουν καταγεγραμμένα σφάλματα.</p></div>
        <?php else: ?>
            <ul class="st-errors">
                <?php foreach ($errors as $er): ?>
                    <li><small><?= $er['at'] ? e(date('d/m/Y H:i', $er['at'])) : '' ?></small><span><?= e($er['msg']) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

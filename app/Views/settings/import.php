<?php
/** @var ?array $pending, array $diff */
$labels = [
    'app_name' => 'Όνομα εφαρμογής', 'allow_registration' => 'Ελεύθερη εγγραφή', 'registration_approval' => 'Έγκριση νέων εγγραφών',
    'default_role' => 'Προεπιλεγμένος ρόλος', 'session_idle_minutes' => 'Λήξη συνεδρίας (λεπτά αδράνειας)', 'password_min_length' => 'Ελάχιστο μήκος κωδικού',
    'login_max_attempts' => 'Μέγιστες αποτυχημένες συνδέσεις', 'lockout_minutes' => 'Κλείδωμα (λεπτά)', 'audit_retention_days' => 'Διατήρηση καταγραφής (ημέρες)',
    'allow_tenant_signup' => 'Δημιουργία οργανισμού από χρήστες', 'webhooks_allow_private' => 'Webhooks σε ιδιωτικό δίκτυο',
];
$fmt = static fn (string $v) => $v === '' ? '—' : ($v === '1' ? 'Ναι' : ($v === '0' ? 'Όχι' : $v));
?>
<div class="page-header">
    <div>
        <h1><?= icon('upload', 22) ?> Εισαγωγή ρυθμίσεων</h1>
        <p class="subtitle">Φορτώστε αρχείο από την «Εξαγωγή» ρυθμίσεων (π.χ. από άλλη εγκατάσταση). Πριν εφαρμοστεί κάτι, βλέπετε τι αλλάζει και διαλέγετε.</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="<?= url('/settings/export') ?>"><?= icon('download', 16) ?> Εξαγωγή τρεχουσών</a></div>
</div>

<?php if (!$pending): ?>
    <form method="post" action="<?= url('/settings/import') ?>" enctype="multipart/form-data" class="card">
        <?= csrf_field() ?>
        <div class="card-body stack">
            <div class="field">
                <label for="file">Αρχείο ρυθμίσεων (.json)</label>
                <input class="input" type="file" id="file" name="file" accept=".json,application/json" required>
                <div class="help">Εισάγονται μόνο οι γενικές ρυθμίσεις συστήματος. Μυστικά (κλειδιά, κωδικοί) δεν περιέχονται στην εξαγωγή και δεν εισάγονται.</div>
            </div>
        </div>
        <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('eye', 16) ?> Προεπισκόπηση αλλαγών</button></div>
    </form>
<?php else: ?>
    <form method="post" action="<?= url('/settings/import/apply') ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header">
            <h3><?= icon('file', 16) ?> <?= e($pending['file']) ?></h3>
            <?php if ($pending['exported']): ?><span class="muted">εξαγωγή <?= e(format_date($pending['exported'], 'd/m/Y H:i')) ?></span><?php endif; ?>
        </div>
        <?php if (!$diff): ?>
            <div class="empty"><?= icon('check', 28) ?><p>Το αρχείο δεν διαφέρει από τις τρέχουσες ρυθμίσεις.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table si-table">
                    <thead><tr><th style="width:36px"></th><th>Ρύθμιση</th><th>Τώρα</th><th>Από το αρχείο</th></tr></thead>
                    <tbody>
                        <?php foreach ($diff as $k => $d): ?>
                            <tr>
                                <td><input type="checkbox" name="keys[]" value="<?= e($k) ?>" checked aria-label="Εφαρμογή: <?= e($labels[$k] ?? $k) ?>"></td>
                                <td><strong><?= e($labels[$k] ?? $k) ?></strong><div class="muted"><code><?= e($k) ?></code></div></td>
                                <td class="si-from"><?= e($fmt($d['from'])) ?></td>
                                <td class="si-to"><?= e($fmt($d['to'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($pending['ignored']): ?>
            <p class="muted si-ignored"><?= icon('info', 14) ?> <?= count($pending['ignored']) === 1 ? 'Αγνοείται 1 άγνωστο κλειδί' : 'Αγνοούνται ' . count($pending['ignored']) . ' άγνωστα κλειδιά' ?>: <?= e(implode(', ', $pending['ignored'])) ?></p>
        <?php endif; ?>
        <div class="card-footer">
            <?php if ($diff): ?><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Εφαρμογή επιλεγμένων</button><?php endif; ?>
            <button class="btn btn-ghost" type="submit" name="cancel" value="1" formnovalidate>Άκυρο</button>
        </div>
    </form>
<?php endif; ?>

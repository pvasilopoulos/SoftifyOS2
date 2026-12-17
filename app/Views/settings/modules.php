<?php
/** @var array $disabled, ?array $org */
use App\Core\Modules;
?>
<div class="page-header">
    <div>
        <h1><?= icon('layers', 22) ?> Ενότητες εφαρμογής</h1>
        <p class="subtitle">Ενεργοποιήστε μόνο ό,τι χρησιμοποιεί ο οργανισμός <?= $org ? '«' . e($org['name']) . '»' : '' ?>. Μια ανενεργή ενότητα κρύβεται από μενού, αναζήτηση και κουμπιά, και οι σελίδες της δεν ανοίγουν. Τα δεδομένα της δεν διαγράφονται.</p>
    </div>
</div>

<form method="post" action="<?= url('/settings/modules') ?>" class="card">
    <?= csrf_field() ?>
    <div class="card-body md-list">
        <?php foreach (Modules::ALL as $k => [$label, $desc, $ic]): ?>
            <label class="switch-row md-row">
                <span class="md-ic"><?= icon($ic, 18) ?></span>
                <span><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></span>
                <span class="switch"><input type="checkbox" name="on[]" value="<?= $k ?>" <?= in_array($k, $disabled, true) ? '' : 'checked' ?>><i></i></span>
            </label>
        <?php endforeach; ?>
    </div>
    <div class="card-footer"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Αποθήκευση</button></div>
</form>

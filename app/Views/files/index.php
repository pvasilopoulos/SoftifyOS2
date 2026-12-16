<?php
/** @var string $scope @var array $users */
$tid = (int) App\Core\Tenant::id();
?>
<div class="page-header">
    <div>
        <h1>Αρχεία</h1>
        <p class="subtitle"><?= $scope === 'org'
            ? 'Γενικά αρχεία του οργανισμού (πολιτικές, πρότυπα, συμβάσεις κ.ά.), οργανωμένα σε φακέλους'
            : 'Όλα τα αρχεία πελατών, επαφών, ευκαιριών, υποκαταστημάτων, προσφορών και τιμολογίων που βλέπετε' ?></p>
    </div>
</div>

<div class="fb-scope" role="tablist">
    <a href="<?= url('/files') ?>" class="<?= $scope === 'all' ? 'active' : '' ?>" role="tab" aria-selected="<?= $scope === 'all' ? 'true' : 'false' ?>"><?= icon('paperclip', 15) ?> Όλα τα αρχεία</a>
    <a href="<?= url('/files', ['scope' => 'org']) ?>" class="<?= $scope === 'org' ? 'active' : '' ?>" role="tab" aria-selected="<?= $scope === 'org' ? 'true' : 'false' ?>"><?= icon('briefcase', 15) ?> Αρχεία οργανισμού</a>
</div>

<div class="card fb-card">
    <?= $scope === 'org'
        ? partial('files/_browser', ['type' => 'org', 'id' => $tid])
        : partial('files/_browser', ['all' => true, 'users' => $users]) ?>
</div>

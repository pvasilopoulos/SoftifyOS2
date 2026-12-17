<?php /** «Δεν βρήκατε απάντηση;» @var string $base  @var bool $portalOn  @var ?array $customer  @var array $s */
if (!$portalOn || ($customer && $s['portal_new_tickets'] !== '1')) {
    return;
}
?>
<div class="hc-contact">
    <div><b>Δεν βρήκατε αυτό που ψάχνετε;</b><span>Στείλτε μας αίτημα και θα σας απαντήσουμε.</span></div>
    <a class="btn btn-primary" href="<?= url($base . ($customer ? '/tickets/new' : '/login')) ?>"><?= icon('send', 15) ?> <?= $customer ? 'Νέο αίτημα' : 'Σύνδεση για αίτημα' ?></a>
</div>

<?php
/** Κεφαλίδα σελίδας ρυθμίσεων tickets. @var string $section  @var ?string $actions */
use App\Controllers\TicketSettingsController as S;
[$ic, $label, $desc] = S::SECTIONS[$section];
?>
<div class="page-header"<?= \App\Core\Session::getFlash('_errors') ? ' data-tks-errors' : '' ?>>
    <div>
        <a class="back-link" href="<?= url('/settings') ?>"><?= icon('back', 14) ?> Ρυθμίσεις</a>
        <h1>Tickets · <?= e($label) ?></h1>
        <p class="subtitle"><?= e($desc) ?></p>
    </div>
    <?php if (!empty($actions)): ?><div class="actions"><?= $actions ?></div><?php endif; ?>
</div>

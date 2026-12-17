<?php
/** Μενού ενοτήτων των ρυθμίσεων tickets. @var string $section */
use App\Controllers\TicketSettingsController as S;
?>
<nav class="tks-nav card" aria-label="Ρυθμίσεις tickets">
    <?php foreach (S::SECTIONS as $k => [$ic, $label, $desc]): if (!in_array($k, S::READY, true)) continue; ?>
        <a class="tk-queue<?= $section === $k ? ' active' : '' ?>" href="<?= url('/settings/tickets' . ($k !== '' ? '/' . $k : '')) ?>" title="<?= e($desc) ?>"><?= icon($ic, 15) ?> <span><?= e($label) ?></span></a>
    <?php endforeach; ?>
    <div class="tk-queues-title">Σχετικά</div>
    <a class="tk-queue" href="<?= url('/tickets') ?>"><?= icon('inbox', 15) ?> <span>Tickets</span></a>
    <a class="tk-queue" href="<?= url('/settings/notifications') ?>"><?= icon('bell', 15) ?> <span>Ειδοποιήσεις</span></a>
    <a class="tk-queue" href="<?= url('/roles') ?>"><?= icon('key', 15) ?> <span>Ρόλοι & δικαιώματα</span></a>
</nav>

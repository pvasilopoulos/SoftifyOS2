<?php
/** Μενού ενοτήτων των ρυθμίσεων tickets. @var string $section */
use App\Controllers\TicketSettingsController as S;
?>
<label class="tks-nav-pick">
    <span class="tk-sr">Ενότητα ρυθμίσεων tickets</span>
    <select class="input" data-tks-jump aria-label="Ενότητα ρυθμίσεων tickets">
        <?php foreach (S::SECTIONS as $k => [$ic, $label]): if (!in_array($k, S::READY, true)) continue; ?>
            <option value="<?= e(url('/settings/tickets' . ($k !== '' ? '/' . $k : ''))) ?>" <?= $section === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
        <optgroup label="Σχετικά">
            <option value="<?= e(url('/tickets')) ?>">Tickets</option>
            <option value="<?= e(url('/settings/notifications')) ?>">Ειδοποιήσεις</option>
            <option value="<?= e(url('/roles')) ?>">Ρόλοι & δικαιώματα</option>
        </optgroup>
    </select>
</label>
<nav class="tks-nav card" aria-label="Ρυθμίσεις tickets">
    <?php foreach (S::SECTIONS as $k => [$ic, $label, $desc]): if (!in_array($k, S::READY, true)) continue; ?>
        <a class="tk-queue<?= $section === $k ? ' active' : '' ?>" href="<?= url('/settings/tickets' . ($k !== '' ? '/' . $k : '')) ?>" title="<?= e($desc) ?>"><?= icon($ic, 15) ?> <span><?= e($label) ?></span></a>
    <?php endforeach; ?>
    <div class="tk-queues-title">Σχετικά</div>
    <a class="tk-queue" href="<?= url('/tickets') ?>"><?= icon('inbox', 15) ?> <span>Tickets</span></a>
    <a class="tk-queue" href="<?= url('/settings/notifications') ?>"><?= icon('bell', 15) ?> <span>Ειδοποιήσεις</span></a>
    <a class="tk-queue" href="<?= url('/roles') ?>"><?= icon('key', 15) ?> <span>Ρόλοι & δικαιώματα</span></a>
</nav>

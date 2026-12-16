<?php
use App\Dashboard\Widgets;

$key = (string) $w['key'];
$def = Widgets::ALL[$key];
$size = (int) ($w['size'] ?? $def[5]);
$size = isset(Widgets::SIZES[$size]) ? $size : $def[5];
?>
<section class="card dw dw--<?= e($key) ?>" data-dw data-key="<?= e($key) ?>" data-size="<?= $size ?>" style="--span:<?= $size ?>"
         data-settings="<?= e(json_encode((object) ($w['settings'] ?? []), JSON_UNESCAPED_UNICODE)) ?>"<?= $edit ? ' draggable="true"' : '' ?>>
    <header class="dw-head">
        <?php if ($edit): ?><span class="dw-grip" title="Σύρετε για μετακίνηση" aria-hidden="true">⋮⋮</span><?php endif; ?>
        <span class="dw-icon"><?= icon($def[2], 15) ?></span>
        <h3 data-dw-title><?= e(Widgets::title($w)) ?></h3>
        <?php if ($edit): ?>
            <div class="dw-tools">
                <select data-dw-size aria-label="Μέγεθος" title="Πλάτος">
                    <?php foreach (Widgets::SIZES as $s => $label): ?><option value="<?= $s ?>"<?= $s === $size ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="btn-icon" data-dw-up title="Μετακίνηση πάνω" aria-label="Μετακίνηση πάνω">↑</button>
                <button type="button" class="btn-icon" data-dw-down title="Μετακίνηση κάτω" aria-label="Μετακίνηση κάτω">↓</button>
                <button type="button" class="btn-icon" data-dw-settings title="Ρυθμίσεις" aria-label="Ρυθμίσεις"><?= icon('settings', 14) ?></button>
                <button type="button" class="btn-icon" data-dw-remove title="Αφαίρεση" aria-label="Αφαίρεση"><?= icon('x', 14) ?></button>
            </div>
        <?php endif; ?>
    </header>
    <div class="dw-body" data-dw-body><?= Widgets::render($w) ?></div>
</section>

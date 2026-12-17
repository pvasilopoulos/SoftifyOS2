<?php
/**
 * Πρόσθετα πεδία (φόρμα νέου ticket ή πλευρική στήλη ticket). Η εμφάνιση ανανεώνεται ζωντανά από το 58-tickets.js.
 * @var list<array{f: array, v: ?string, visible: bool}> $rows  @var string $mode create|show  @var bool $disabled
 */
use App\Tickets\Fields;

$mode ??= 'show';
$disabled ??= false;
if (!$rows) {
    return;
}
$defs = [];
foreach ($rows as $r) {
    $defs[$r['f']['key']] = ['type' => $r['f']['type'], 'show' => $r['f']['show'], 'depts' => $r['f']['depts'], 'types' => $r['f']['types']];
}
$dis = $disabled ? ' disabled' : '';
?>
<div class="tk-cf <?= $mode === 'create' ? 'form-grid' : 'form-grid form-grid-1' ?>" data-tk-cf="<?= e($mode) ?>">
    <script type="application/json" data-tk-cf-defs><?= json_encode($defs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <?php foreach ($rows as $r):
        $f = $r['f'];
        $k = (string) $f['key'];
        $v = $r['v'];
        $id = 'cf-' . $k;
        $name = 'cf[' . $k . ']';
        $req = in_array($f['required'], $mode === 'create' ? ['create', 'always'] : ['close', 'always', 'create'], true);
        $wide = in_array($f['type'], ['textarea', 'multi'], true) && $mode === 'create';
        ?>
        <div class="field<?= $wide ? ' span-2' : '' ?>" data-cf-key="<?= e($k) ?>"<?= $r['visible'] ? '' : ' hidden' ?>>
            <?php if ($f['type'] === 'checkbox'): ?>
                <input type="hidden" name="<?= e($name) ?>" value="">
                <label class="check"><input type="checkbox" id="<?= e($id) ?>" name="<?= e($name) ?>" value="1" <?= $v === '1' ? 'checked' : '' ?><?= $dis ?>> <?= e($f['label']) ?><?= $req ? ' <span class="req">*</span>' : '' ?></label>
            <?php else: ?>
                <label for="<?= e($id) ?>"><?= e($f['label']) ?><?= $req ? ' <span class="req" title="' . e(Fields::REQUIRED[$f['required']]) . '">*</span>' : '' ?></label>
                <?php if ($f['type'] === 'select'): ?>
                    <select class="input<?= $mode === 'show' ? ' input-sm' : '' ?><?= invalid('cf_' . $k) ?>" id="<?= e($id) ?>" name="<?= e($name) ?>"<?= $dis ?>>
                        <option value="">—</option>
                        <?php foreach ($f['opts'] as $o): ?><option value="<?= e($o) ?>" <?= $v === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
                    </select>
                <?php elseif ($f['type'] === 'multi'): $sel = Fields::multi($v); ?>
                    <input type="hidden" name="cf_present[]" value="<?= e($k) ?>">
                    <div class="tk-cf-multi" id="<?= e($id) ?>" role="group" aria-label="<?= e($f['label']) ?>">
                        <?php foreach ($f['opts'] as $o): ?>
                            <label class="check"><input type="checkbox" name="<?= e($name) ?>[]" value="<?= e($o) ?>" <?= in_array($o, $sel, true) ? 'checked' : '' ?><?= $dis ?>> <?= e($o) ?></label>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($f['type'] === 'textarea'): ?>
                    <textarea class="input<?= invalid('cf_' . $k) ?>" id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= $mode === 'show' ? 2 : 3 ?>" maxlength="5000"<?= $dis ?>><?= e((string) $v) ?></textarea>
                <?php else:
                    $type = ['number' => 'text', 'date' => 'date', 'url' => 'url', 'email' => 'email'][$f['type']] ?? 'text';
                    ?>
                    <input class="input<?= $mode === 'show' ? ' input-sm' : '' ?><?= invalid('cf_' . $k) ?>" id="<?= e($id) ?>" type="<?= $type ?>" name="<?= e($name) ?>" value="<?= e((string) $v) ?>"<?= $f['type'] === 'number' ? ' inputmode="decimal"' : '' ?> maxlength="<?= $f['type'] === 'url' ? 1000 : 500 ?>"<?= $dis ?>>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($f['help']): ?><small class="muted"><?= e($f['help']) ?></small><?php endif; ?>
            <?= field_error('cf_' . $k) ?>
        </div>
    <?php endforeach; ?>
</div>

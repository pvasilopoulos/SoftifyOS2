<?php
/**
 * Επεξεργαστής κειμένου (contenteditable) που γράφει HTML σε κρυφό textarea. Ο server καθαρίζει το HTML (HtmlSanitizer).
 * @var string $name  @var string $value  @var string $placeholder  @var ?int $max  (μέγιστο μήκος HTML, π.χ. άρθρα γνωσιακής βάσης)
 * @var ?bool $rich  πλήρης γραμμή εργαλείων: επικεφαλίδες, χρώματα, πίνακες, code, checklist, αναίρεση, πλήρης οθόνη, πρόχειρο, μετρητής
 * @var ?string $extra  πρόσθετα κουμπιά στο τέλος της γραμμής
 */
$id = 'rte-' . substr(md5($name . mt_rand()), 0, 6);
$rich = !empty($rich);
$colors = ['#111827' => 'Μαύρο', '#dc2626' => 'Κόκκινο', '#ea580c' => 'Πορτοκαλί', '#16a34a' => 'Πράσινο', '#2563eb' => 'Μπλε', '#7c3aed' => 'Μωβ', '#6b7280' => 'Γκρι'];
$marks = ['#fef08a' => 'Κίτρινο', '#bbf7d0' => 'Πράσινο', '#bfdbfe' => 'Μπλε', '#fecaca' => 'Κόκκινο', '#e9d5ff' => 'Μωβ'];
?>
<div class="tk-rte<?= $rich ? ' tk-rte-rich' : '' ?>" data-tk-rte<?= $rich ? ' data-tk-rte-rich' : '' ?> data-max="<?= (int) ($max ?? App\Crm\HtmlSanitizer::MAX) ?>">
    <div class="tk-rte-bar" role="toolbar" aria-label="Μορφοποίηση">
        <?php if ($rich): ?>
            <button type="button" data-cmd="undo" title="Αναίρεση (Ctrl+Z)" aria-label="Αναίρεση">↶</button>
            <button type="button" data-cmd="redo" title="Επανάληψη (Ctrl+Y)" aria-label="Επανάληψη">↷</button>
            <span class="sep"></span>
            <select class="tk-rte-block" data-rx="block" aria-label="Μορφή παραγράφου" title="Μορφή παραγράφου">
                <option value="p">Κείμενο</option>
                <option value="h2">Επικεφαλίδα</option>
                <option value="h3">Υπότιτλος</option>
                <option value="pre">Κώδικας</option>
            </select>
            <span class="sep"></span>
        <?php endif; ?>
        <button type="button" data-cmd="bold" title="Έντονα (Ctrl+B)" aria-label="Έντονα"><b>B</b></button>
        <button type="button" data-cmd="italic" title="Πλάγια (Ctrl+I)" aria-label="Πλάγια"><i>I</i></button>
        <button type="button" data-cmd="underline" title="Υπογράμμιση (Ctrl+U)" aria-label="Υπογράμμιση"><u>U</u></button>
        <?php if ($rich): ?>
            <button type="button" data-cmd="strikeThrough" title="Διαγραφή (Ctrl+Shift+X)" aria-label="Διαγραμμένο"><s>S</s></button>
            <div class="tk-rte-menu">
                <button type="button" data-rx="color" aria-haspopup="true" aria-expanded="false" title="Χρώμα κειμένου" aria-label="Χρώμα κειμένου"><span class="tk-rte-a">A</span></button>
                <div class="tk-rte-pop tk-rte-swatches" hidden>
                    <span class="tk-rte-pop-label">Χρώμα</span>
                    <?php foreach ($colors as $c => $l): ?><button type="button" data-color="<?= e($c) ?>" style="--sw: <?= e($c) ?>" title="<?= e($l) ?>" aria-label="<?= e($l) ?>"></button><?php endforeach; ?>
                    <span class="tk-rte-pop-label">Επισήμανση</span>
                    <?php foreach ($marks as $c => $l): ?><button type="button" data-mark="<?= e($c) ?>" style="--sw: <?= e($c) ?>" title="<?= e($l) ?>" aria-label="Επισήμανση <?= e($l) ?>"></button><?php endforeach; ?>
                    <button type="button" class="tk-rte-pop-wide" data-mark="" ><?= icon('x', 12) ?> Χωρίς χρώμα</button>
                </div>
            </div>
        <?php endif; ?>
        <span class="sep"></span>
        <button type="button" data-cmd="insertUnorderedList" title="Λίστα" aria-label="Λίστα"><?= icon('list', 14) ?></button>
        <button type="button" data-cmd="insertOrderedList" title="Αριθμημένη λίστα" aria-label="Αριθμημένη λίστα">1.</button>
        <?php if ($rich): ?>
            <button type="button" data-rx="checklist" title="Λίστα ελέγχου" aria-label="Λίστα ελέγχου"><?= icon('check-square', 14) ?></button>
        <?php endif; ?>
        <button type="button" data-cmd="formatBlock" data-arg="blockquote" title="Παράθεση" aria-label="Παράθεση">❝</button>
        <?php if ($rich): ?>
            <button type="button" data-rx="code" title="Κώδικας μέσα στη γραμμή" aria-label="Κώδικας"><?= icon('code', 14) ?></button>
            <button type="button" data-rx="table" title="Πίνακας 3×3" aria-label="Εισαγωγή πίνακα"><?= icon('grid', 14) ?></button>
            <button type="button" data-rx="hr" title="Οριζόντια γραμμή" aria-label="Οριζόντια γραμμή">―</button>
        <?php endif; ?>
        <button type="button" data-cmd="createLink" title="Σύνδεσμος (Ctrl+K)" aria-label="Σύνδεσμος"><?= icon('link', 14) ?></button>
        <?php if ($rich): ?>
            <button type="button" data-rx="image" title="Εικόνα μέσα στο κείμενο" aria-label="Εισαγωγή εικόνας"><?= icon('image', 14) ?></button>
            <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden data-rx-image-file>
        <?php endif; ?>
        <button type="button" data-cmd="removeFormat" title="Καθαρισμός μορφοποίησης" aria-label="Καθαρισμός μορφοποίησης"><?= icon('x', 13) ?></button>
        <?= $extra ?? '' ?>
        <?php if ($rich): ?>
            <span class="tk-rte-grow"></span>
            <button type="button" data-rx="full" title="Πλήρης οθόνη (Esc για έξοδο)" aria-label="Πλήρης οθόνη" aria-pressed="false"><?= icon('external', 14) ?></button>
        <?php endif; ?>
    </div>
    <div class="tk-rte-area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= e($label ?? ($placeholder ?? 'Κείμενο')) ?>" id="<?= e($id) ?>" data-placeholder="<?= e($placeholder ?? '') ?>"><?= App\Crm\HtmlSanitizer::clean((string) ($value ?? ''), (int) ($max ?? App\Crm\HtmlSanitizer::MAX)) ?></div>
    <textarea name="<?= e($name) ?>" hidden data-tk-rte-value><?= e((string) ($value ?? '')) ?></textarea>
</div>

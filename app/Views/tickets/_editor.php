<?php
/**
 * Απλός επεξεργαστής κειμένου (contenteditable) που γράφει HTML σε κρυφό textarea. Ο server καθαρίζει το HTML.
 * @var string $name  @var string $value  @var string $placeholder  @var ?int $max  (μέγιστο μήκος HTML, π.χ. άρθρα γνωσιακής βάσης)
 */
$id = 'rte-' . substr(md5($name . mt_rand()), 0, 6);
?>
<div class="tk-rte" data-tk-rte>
    <div class="tk-rte-bar" role="toolbar" aria-label="Μορφοποίηση">
        <button type="button" data-cmd="bold" title="Έντονα (Ctrl+B)" aria-label="Έντονα"><b>B</b></button>
        <button type="button" data-cmd="italic" title="Πλάγια (Ctrl+I)" aria-label="Πλάγια"><i>I</i></button>
        <button type="button" data-cmd="underline" title="Υπογράμμιση (Ctrl+U)" aria-label="Υπογράμμιση"><u>U</u></button>
        <span class="sep"></span>
        <button type="button" data-cmd="insertUnorderedList" title="Λίστα" aria-label="Λίστα"><?= icon('list', 14) ?></button>
        <button type="button" data-cmd="insertOrderedList" title="Αριθμημένη λίστα" aria-label="Αριθμημένη λίστα">1.</button>
        <button type="button" data-cmd="formatBlock" data-arg="blockquote" title="Παράθεση" aria-label="Παράθεση">❝</button>
        <button type="button" data-cmd="createLink" title="Σύνδεσμος" aria-label="Σύνδεσμος"><?= icon('link', 14) ?></button>
        <button type="button" data-cmd="removeFormat" title="Καθαρισμός μορφοποίησης" aria-label="Καθαρισμός μορφοποίησης"><?= icon('x', 13) ?></button>
        <?= $extra ?? '' ?>
    </div>
    <div class="tk-rte-area" contenteditable="true" role="textbox" aria-multiline="true" id="<?= e($id) ?>" data-placeholder="<?= e($placeholder ?? '') ?>"><?= App\Crm\HtmlSanitizer::clean((string) ($value ?? ''), (int) ($max ?? App\Crm\HtmlSanitizer::MAX)) ?></div>
    <textarea name="<?= e($name) ?>" hidden data-tk-rte-value><?= e((string) ($value ?? '')) ?></textarea>
</div>

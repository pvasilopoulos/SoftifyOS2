<?php
/** Νέο / επεξεργασία άρθρου. @var ?array $a  @var array $categories  @var array $preset */
use App\Tickets\Kb;

$o = static fn (string $k, mixed $def = '') => old($k, $a[$k] ?? $def);
$headings = '<span class="sep"></span><button type="button" data-cmd="formatBlock" data-arg="h2" title="Επικεφαλίδα" aria-label="Επικεφαλίδα">H2</button>'
    . '<button type="button" data-cmd="formatBlock" data-arg="h3" title="Υπότιτλος" aria-label="Υπότιτλος">H3</button>'
    . '<button type="button" data-cmd="formatBlock" data-arg="p" title="Κανονικό κείμενο" aria-label="Κανονικό κείμενο">¶</button>';
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($a ? '/kb/' . (int) $a['id'] : '/kb') ?>"><?= icon('back', 14) ?> <?= $a ? e($a['title']) : 'Γνωσιακή βάση' ?></a>
        <h1><?= $a ? 'Επεξεργασία άρθρου' : 'Νέο άρθρο' ?></h1>
    </div>
</div>
<form method="post" action="<?= url($a ? '/kb/' . (int) $a['id'] : '/kb') ?>" class="kb-edit">
    <?= csrf_field() ?>
    <div class="card card-body stack">
        <div class="field">
            <label for="kb-title">Τίτλος <span class="req">*</span></label>
            <input class="input<?= invalid('title') ?>" id="kb-title" name="title" value="<?= e((string) $o('title')) ?>" maxlength="200" required>
            <?= field_error('title') ?>
        </div>
        <div class="field">
            <label>Κείμενο <span class="req">*</span></label>
            <?= partial('tickets/_editor', ['name' => 'body_html', 'value' => (string) $o('body_html'), 'max' => Kb::MAX_HTML, 'extra' => $headings,
                'placeholder' => 'Βήματα, οδηγίες, λύση… Χρησιμοποιήστε επικεφαλίδες και λίστες για να διαβάζεται εύκολα.']) ?>
            <?= field_error('body_html') ?>
        </div>
        <div class="field">
            <label for="kb-excerpt">Σύντομη περιγραφή</label>
            <input class="input" id="kb-excerpt" name="excerpt" value="<?= e((string) $o('excerpt')) ?>" maxlength="300" placeholder="Εμφανίζεται στα αποτελέσματα αναζήτησης· αν μείνει κενό, παίρνει την αρχή του κειμένου.">
        </div>
    </div>
    <aside class="card card-body stack kb-side">
        <div class="field">
            <label for="kb-status">Κατάσταση</label>
            <select class="input" id="kb-status" name="status">
                <?php foreach (Kb::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $o('status', 'draft') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="kb-vis">Ορατότητα</label>
            <select class="input" id="kb-vis" name="visibility">
                <?php foreach (Kb::VISIBILITY as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $o('visibility', 'public') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <small class="muted">Δημόσιο: όλοι στο κέντρο υποστήριξης · Πελάτες πύλης: μόνο συνδεδεμένοι πελάτες · Μόνο η ομάδα: εσωτερικές οδηγίες.</small>
        </div>
        <div class="field">
            <label for="kb-cat">Κατηγορία</label>
            <select class="input" id="kb-cat" name="category_id">
                <option value="">—</option>
                <?php $cur = (int) $o('category_id', $preset['category_id'] ?? 0);
                foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cur === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="kb-keywords">Λέξεις-κλειδιά</label>
            <input class="input<?= invalid('keywords') ?>" id="kb-keywords" name="keywords" value="<?= e((string) $o('keywords')) ?>" maxlength="255" placeholder="π.χ. εκτυπωτής, χαρτί, μπλοκάρισμα">
        </div>
        <div class="field">
            <label for="kb-slug">Διεύθυνση (slug)</label>
            <input class="input<?= invalid('slug') ?>" id="kb-slug" name="slug" value="<?= e((string) $o('slug')) ?>" maxlength="120" placeholder="Αυτόματα από τον τίτλο">
        </div>
        <label class="check"><input type="hidden" name="pinned" value="0"><input type="checkbox" name="pinned" value="1" <?= (string) $o('pinned', '0') === '1' || ($o('pinned') === true) ? 'checked' : '' ?>> Καρφιτσωμένο στην αρχική</label>
        <button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button>
    </aside>
</form>

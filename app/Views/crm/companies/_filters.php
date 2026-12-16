<?php
/**
 * Φίλτρα πελατών (μέσα σε φόρμα GET): αναζήτηση, κλάδος, υπεύθυνος, πόλη, ετικέτα, ανά σελίδα και φίλτρα πεδίων.
 * Κοινά για τη λίστα πελατών και τη μαζική ενημέρωση από ΑΑΔΕ/ΓΕΜΗ.
 *
 * @var array $lv, $cities, $allTags; ?int $perPage (null = χωρίς «ανά σελίδα»)
 */
use App\Crm\ListViews;

$f = static fn (string $k) => ListViews::showFilter($lv, $k);
$perPage ??= null;
?>
        <?php if ($f('q')): ?>
            <div class="search-box">
                <?= icon('search', 16) ?>
                <input class="input" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Επωνυμία, ΑΦΜ, email, πόλη…" data-autosubmit-delay>
            </div>
        <?php endif; ?>
        <?php if ($f('industry')): ?>
            <select class="input" name="industry" data-autosubmit><?= list_options('industry', (int) ($_GET['industry'] ?? 0), 'Όλοι οι κλάδοι') ?></select>
        <?php endif; ?>
        <?php if ($f('owner')): ?>
            <select class="input" name="owner" data-autosubmit>
                <option value="">Όλοι οι υπεύθυνοι</option>
                <option value="me" <?= ($_GET['owner'] ?? '') === 'me' ? 'selected' : '' ?>>Δικές μου</option>
                <option value="none" <?= ($_GET['owner'] ?? '') === 'none' ? 'selected' : '' ?>>Χωρίς υπεύθυνο</option>
                <?php foreach (tenant_members() as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= (string) ($_GET['owner'] ?? '') === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($cities && $f('city')): ?>
            <select class="input" name="city" data-autosubmit>
                <option value="">Όλες οι πόλεις</option>
                <?php foreach ($cities as $city): ?>
                    <option <?= ($_GET['city'] ?? '') === $city ? 'selected' : '' ?>><?= e($city) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($allTags && $f('tag')): ?>
            <select class="input" name="tag" data-autosubmit>
                <option value="">Όλες οι ετικέτες</option>
                <?php foreach ($allTags as $t): ?>
                    <option <?= ($_GET['tag'] ?? '') === $t['name'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($perPage !== null && $f('per_page')): ?>
            <select class="input input-narrow" name="per_page" data-autosubmit title="Εγγραφές ανά σελίδα">
                <?php foreach (ListViews::PER_PAGE as $n): ?><option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?> / σελ.</option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?= partial('crm/list_views/_field_filters', ['entity' => 'companies', 'lv' => $lv]) ?>

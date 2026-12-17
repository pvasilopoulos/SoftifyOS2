<?php
/**
 * @var array $entries, string $scope, string $q, bool $platform, bool $org, string $tenantName
 */
$fmt = static function (mixed $v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    if (is_bool($v)) {
        return $v ? 'Ναι' : 'Όχι';
    }
    $s = (string) $v;
    return mb_strlen($s) > 140 ? mb_substr($s, 0, 140) . '…' : $s;
};
$same = static fn ($a, $b) => (string) (is_bool($a) ? (int) $a : $a) === (string) (is_bool($b) ? (int) $b : $b);
?>
<div class="page-header">
    <div>
        <h1><?= icon('clock', 22) ?> Ιστορικό ρυθμίσεων</h1>
        <p class="subtitle">Κάθε αλλαγή ρύθμισης, ποιος την έκανε και πότε. Με «Επαναφορά» επιστρέφει η προηγούμενη τιμή (και καταγράφεται κι αυτό).</p>
    </div>
</div>

<form method="get" class="filters sh-filters">
    <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Αναζήτηση ρύθμισης…" aria-label="Αναζήτηση ρύθμισης">
    <?php if ($platform && $org): ?>
        <select class="input" name="scope" aria-label="Εύρος" onchange="this.form.requestSubmit()">
            <option value="">Όλες</option>
            <option value="platform" <?= $scope === 'platform' ? 'selected' : '' ?>>Πλατφόρμα</option>
            <option value="org" <?= $scope === 'org' ? 'selected' : '' ?>>Οργανισμός<?= $tenantName !== '' ? ': ' . e($tenantName) : '' ?></option>
        </select>
    <?php endif; ?>
    <button class="btn btn-ghost" type="submit"><?= icon('search', 16) ?> Αναζήτηση</button>
</form>

<div class="card">
    <?php if (!$entries): ?>
        <div class="empty"><?= icon('clock', 28) ?><p>Δεν βρέθηκαν αλλαγές ρυθμίσεων.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table sh-table">
                <thead><tr><th>Πότε</th><th>Ρύθμιση</th><th>Από</th><th>Σε</th><th>Ποιος</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($entries as $c): $isCurrent = $same($c['current'], $c['from']); ?>
                    <tr>
                        <td class="nowrap"><span title="<?= e(format_date($c['at'], 'd/m/Y H:i:s')) ?>"><?= e(format_date($c['at'], 'd/m/Y H:i')) ?></span></td>
                        <td>
                            <strong><?= e($c['label']) ?></strong>
                            <span class="badge sh-scope"><?= $c['table'] === 'settings' ? 'Πλατφόρμα' : 'Οργανισμός' ?></span>
                            <div class="muted sh-key"><code><?= e($c['key']) ?></code></div>
                        </td>
                        <td class="sh-val"><?= e($fmt($c['from'])) ?></td>
                        <td class="sh-val"><?= e($fmt($c['to'])) ?></td>
                        <td class="nowrap"><?= e($c['user'] ?? 'Σύστημα') ?></td>
                        <td class="nowrap" style="text-align:right">
                            <?php if ($c['restorable'] && !$isCurrent): ?>
                                <form method="post" action="<?= url('/settings/history/' . (int) $c['audit_id'] . '/restore') ?>" data-confirm="Επαναφορά της ρύθμισης «<?= e($c['label']) ?>» στην τιμή «<?= e($fmt($c['from'])) ?>»;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="key" value="<?= e($c['key']) ?>">
                                    <input type="hidden" name="table" value="<?= e($c['table']) ?>">
                                    <input type="hidden" name="q" value="<?= e($q) ?>">
                                    <button class="btn btn-ghost btn-sm" type="submit"><?= icon('refresh', 14) ?> Επαναφορά</button>
                                </form>
                            <?php elseif ($c['restorable'] && $isCurrent): ?>
                                <span class="muted sh-note">Ισχύει τώρα</span>
                            <?php else: ?>
                                <span class="muted sh-note" title="Μυστικές τιμές και ορισμένες ρυθμίσεις αλλάζουν μόνο από τη σελίδα τους.">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

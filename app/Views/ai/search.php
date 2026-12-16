<?php
/** @var string $q, array $rows, ?string $explain, array $chips, ?string $error */
$examples = [
    'Πελάτες στην Αττική χωρίς επίσκεψη 90 ημέρες',
    'Οι πελάτες μου με ανοιχτές ευκαιρίες πάνω από 5.000 €',
    'Νέοι πελάτες του τελευταίου μήνα',
    'Πελάτες χωρίς καμία επαφή εδώ και 6 μήνες',
];
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/companies') ?>"><?= icon('back', 14) ?> Πελάτες</a>
        <h1><?= icon('sparkles', 22) ?> Αναζήτηση με SoftiAI</h1>
        <p class="subtitle">Γράψτε τι ψάχνετε όπως θα το λέγατε σε συνάδελφο. Το AI το μετατρέπει σε φίλτρα, που βλέπετε πριν από τα αποτελέσματα.</p>
    </div>
</div>

<form class="card ai-search" method="get" action="<?= url('/ai/search') ?>" data-ai-search>
    <div class="ai-search-box">
        <?= icon('sparkles', 18) ?>
        <input class="input" name="q" value="<?= e($q) ?>" maxlength="300" placeholder="π.χ. πελάτες στη Θεσσαλονίκη χωρίς δραστηριότητα 2 μήνες" autofocus aria-label="Αναζήτηση με φυσική γλώσσα">
        <button class="btn btn-primary" type="submit"><span class="ai-btn-label">Αναζήτηση</span></button>
    </div>
    <?php if ($q === ''): ?>
        <div class="ai-examples">
            <?php foreach ($examples as $ex): ?>
                <a href="<?= e(url('/ai/search', ['q' => $ex])) ?>" class="chip"><?= e($ex) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</form>

<?php if ($error): ?>
    <div class="alert alert-danger" style="margin-top:16px"><?= e($error) ?></div>
<?php elseif ($q !== ''): ?>
    <div class="ai-understood">
        <span class="muted"><?= icon('sparkles', 14) ?> <?= e($explain ?: 'Φίλτρα') ?></span>
        <div class="ai-chips">
            <?php foreach ($chips ?: ['Χωρίς φίλτρα'] as $c): ?><span class="chip"><?= e($c) ?></span><?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3><?= count($rows) ?><?= count($rows) >= 200 ? '+' : '' ?> πελάτες</h3></div>
        <?php if (!$rows): ?>
            <div class="card-body muted">Δεν βρέθηκαν πελάτες με αυτά τα κριτήρια.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Πελάτης</th><th>Περιοχή</th><th>Υπεύθυνος</th><th>Τελευταία δραστηριότητα</th><th class="num">Ανοιχτές ευκαιρίες</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r):
                        $days = $r['last_activity'] ? (int) floor((time() - strtotime((string) $r['last_activity'])) / 86400) : null; ?>
                        <tr>
                            <td><a href="<?= url('/crm/companies/' . (int) $r['id']) ?>"><strong><?= e($r['name']) ?></strong></a></td>
                            <td><?= e(trim(($r['city'] ?: '') . ($r['region_id'] ? ' · ' . (App\Crm\Lists::label($r['region_id']) ?? '') : ''), ' ·') ?: '—') ?></td>
                            <td><?= e($r['owner_name'] ?: '—') ?></td>
                            <td><?= $r['last_activity'] ? e(date('d/m/Y', strtotime((string) $r['last_activity']))) . ' <span class="muted">(' . ($days === 0 ? 'σήμερα' : $days . ' ημ.') . ')</span>' : '<span class="muted">ποτέ</span>' ?></td>
                            <td class="num"><?= (float) $r['open_value'] > 0 ? e(money_short($r['open_value'])) : '<span class="muted">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

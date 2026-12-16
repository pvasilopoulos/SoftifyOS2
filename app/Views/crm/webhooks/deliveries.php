<?php
/** @var array $hook, $deliveries, $stats */
$pretty = static function (?string $raw): string {
    $decoded = json_decode((string) $raw, true);
    return $decoded !== null ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $raw;
};
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url("/crm/webhooks/{$hook['id']}/edit") ?>"><?= icon('back', 14) ?> <?= e($hook['name']) ?></a>
        <h1>Αποστολές</h1>
        <p class="subtitle mono adm-ellipsis"><?= e($hook['url']) ?></p>
    </div>
    <div class="actions">
        <form method="post" action="<?= url("/crm/webhooks/{$hook['id']}/test") ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="_back" value="deliveries">
            <button class="btn btn-primary"><?= icon('send', 16) ?> Αποστολή test</button>
        </form>
    </div>
</div>

<div class="adm-kpis">
    <div class="adm-kpi" style="--c:var(--primary)"><span><?= icon('send', 18) ?></span><div><strong><?= (int) $stats['total'] ?></strong><small>Αποστολές (έως 200)</small></div></div>
    <div class="adm-kpi" style="--c:var(--success)"><span><?= icon('check', 18) ?></span><div><strong><?= (int) $stats['ok'] ?></strong><small>Επιτυχείς (2xx)</small></div></div>
    <div class="adm-kpi" style="--c:var(--danger)"><span><?= icon('alert', 18) ?></span><div><strong><?= (int) $stats['fail'] ?></strong><small>Αποτυχίες</small></div></div>
    <div class="adm-kpi" style="--c:var(--info)"><span><?= icon('clock', 18) ?></span><div><strong><?= $stats['avg'] !== null ? (int) $stats['avg'] . ' ms' : '—' ?></strong><small>Μέσος χρόνος</small></div></div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table adm-table">
            <thead>
            <tr>
                <th class="col-check"></th>
                <th>Συμβάν</th>
                <th>Κατάσταση</th>
                <th class="hide-mobile text-right">Διάρκεια</th>
                <th>Χρόνος</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($deliveries as $d):
                $code = $d['status_code'] !== null ? (int) $d['status_code'] : null;
                $ok = $code !== null && $code >= 200 && $code < 300;
                $cls = $ok ? 'badge-success' : ($code !== null && $code < 500 ? 'badge-warning' : 'badge-danger');
                ?>
                <tr>
                    <td class="col-check"><button type="button" class="btn-icon" data-toggle-next title="Λεπτομέρειες"><?= icon('chevron', 15) ?></button></td>
                    <td>
                        <span class="mono"><?= e($d['event']) ?></span>
                        <div class="small muted"><?= e($d['event'] === 'ping' ? 'Δοκιμαστική αποστολή' : App\Crm\Events::label($d['event'])) ?></div>
                    </td>
                    <td>
                        <span class="badge <?= $cls ?> mono"><?= $code !== null ? $code : 'ERR' ?></span>
                        <?php if ($d['error']): ?><div class="small text-danger adm-ellipsis" title="<?= e($d['error']) ?>"><?= e($d['error']) ?></div><?php endif; ?>
                    </td>
                    <td class="hide-mobile text-right mono small"><?= $d['duration_ms'] !== null ? (int) $d['duration_ms'] . ' ms' : '—' ?></td>
                    <td class="nowrap" title="<?= e(format_date($d['created_at'], 'd/m/Y H:i:s')) ?>"><?= e(time_ago($d['created_at'])) ?></td>
                    <td class="text-right">
                        <form method="post" action="<?= url("/crm/webhooks/{$hook['id']}/deliveries/{$d['id']}/redeliver") ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-ghost btn-sm" data-confirm="Να σταλεί ξανά το ίδιο payload (<?= e($d['event']) ?>);"><?= icon('refresh', 14) ?> Επανάληψη</button>
                        </form>
                    </td>
                </tr>
                <tr class="detail-row" hidden>
                    <td colspan="6">
                        <div class="adm-delivery">
                            <div>
                                <div class="adm-code-label">Αίτημα · <span class="mono">#<?= (int) $d['id'] ?></span></div>
                                <pre class="json"><?= e($pretty($d['payload'])) ?></pre>
                            </div>
                            <div>
                                <div class="adm-code-label">Απάντηση<?= $code !== null ? ' · HTTP ' . $code : '' ?></div>
                                <?php if ($d['error']): ?><div class="alert alert-danger"><?= icon('alert', 14) ?><div><?= e($d['error']) ?></div></div><?php endif; ?>
                                <pre class="json"><?= $d['response'] !== null && $d['response'] !== '' ? e($pretty($d['response'])) : '<span class="muted">(κενή απάντηση)</span>' ?></pre>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$deliveries): ?>
        <div class="empty"><?= icon('send', 32) ?><h3>Καμία αποστολή ακόμη</h3><p>Στείλτε ένα test για να ελέγξετε τη σύνδεση.</p></div>
    <?php endif; ?>
</div>

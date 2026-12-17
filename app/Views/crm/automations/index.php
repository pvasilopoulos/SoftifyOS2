<?php
/** @var array $rules, $templates, $stats, $labels */
use App\Crm\Automations;
use App\Crm\Events;

$opSymbols = ['eq' => '=', 'neq' => '≠', 'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤', 'contains' => 'περιέχει', 'empty' => 'είναι κενό', 'not_empty' => 'δεν είναι κενό', 'changed' => 'άλλαξε'];
$entityIcons = ['contact' => 'users', 'company' => 'building', 'deal' => 'target', 'activity' => 'check-square', 'quote' => 'file', 'invoice' => 'receipt'];
$valueLabel = static function (string $type, mixed $v) use ($labels): string {
    $v = (string) $v;
    return match (true) {
        $type === 'user'                 => $labels['user'][(int) $v] ?? "#{$v}",
        str_starts_with($type, 'list:')  => App\Crm\Lists::label($v) ?? "#{$v}",
        $type === 'stage'                => $labels['stage'][(int) $v] ?? "#{$v}",
        $type === 'pipeline'             => $labels['pipeline'][(int) $v] ?? "#{$v}",
        $type === 'lifecycle'            => lifecycle_options()[$v][0] ?? $v,
        $type === 'priority'             => ['low' => 'Χαμηλή', 'normal' => 'Κανονική', 'high' => 'Υψηλή'][$v] ?? $v,
        $type === 'activity_type'        => activity_types()[$v][0] ?? $v,
        $type === 'bool'                 => $v === '1' ? 'Ναι' : 'Όχι',
        $type === 'number'               => number_el($v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2),
        default                          => $v === '' ? '—' : $v,
    };
};
$describeCondition = static function (string $entity, array $c) use ($opSymbols, $valueLabel): string {
    [$label, $type] = Automations::fields($entity)[$c['field'] ?? ''] ?? [$c['field'] ?? '?', 'text'];
    $op = $c['op'] ?? 'eq';
    $text = $label . ' ' . ($opSymbols[$op] ?? $op);
    if (!in_array($op, ['empty', 'not_empty', 'changed'], true)) {
        $text .= ' ' . $valueLabel($type, $c['value'] ?? '');
    }
    return $text;
};
$describeAction = static function (array $a, string $entity = '') use ($valueLabel, $labels): string {
    $types = App\Controllers\Crm\AutomationController::UPDATABLE_TYPES;
    return match ($a['type'] ?? '') {
        'create_task'    => (activity_types()[$a['activity_type'] ?? 'task'][0] ?? 'Εργασία') . ': «' . ($a['subject'] ?? '') . '» σε ' . (int) ($a['days'] ?? 0) . ' ημ.',
        'assign_owner'   => ($a['mode'] ?? 'user') === 'round_robin'
            ? 'Κυκλική ανάθεση' . (!empty($a['team_id']) ? ' · ' . ($labels['team'][(int) $a['team_id']] ?? 'ομάδα') : ' · όλα τα μέλη')
            : 'Ανάθεση σε ' . ($labels['user'][(int) ($a['user_id'] ?? 0)] ?? '—'),
        'add_tag'        => 'Ετικέτα «' . ($a['tag'] ?? '') . '»',
        'update_field', 'update_contact' => ($a['type'] === 'update_contact' ? 'Επαφή: ' : '') . ($types[$a['field'] ?? ''][0] ?? ($a['field'] ?? '')) . ' → ' . $valueLabel($types[$a['field'] ?? ''][1] ?? 'text', $a['value'] ?? ''),
        'add_note'       => 'Σημείωση «' . ($a['subject'] ?? '') . '»',
        'notify'         => 'Ειδοποίηση «' . ($a['title'] ?? '') . '» → ' . implode(', ', array_map(static fn ($w) => match (true) {
            $w === 'owner' => 'υπεύθυνος', $w === 'creator' => 'αυτός που το προκάλεσε', $w === 'all' => 'όλα τα μέλη',
            str_starts_with((string) $w, 'user:') => $labels['user'][(int) substr((string) $w, 5)] ?? 'μέλος',
            str_starts_with((string) $w, 'team:') => 'ομάδα ' . ($labels['team'][(int) substr((string) $w, 5)] ?? ''),
            default => '?',
        }, (array) ($a['to'] ?? []))),
        'set_field'      => ((($a['target'] ?? 'self') !== 'self') ? (App\Crm\FieldWriter::ENTITY_LABELS[$a['target']] ?? '') . ': ' : '') . (App\Crm\FieldWriter::targets(($a['target'] ?? 'self') === 'self' ? $entity : $a['target'])[$a['field'] ?? '']['label'] ?? ($a['field'] ?? '')) . ' → ' . mb_substr((string) ($a['value'] ?? ''), 0, 60),
        'php'            => 'PHP: ' . (App\Actions\Registry::get((string) ($a['key'] ?? ''))?->label() ?? ($a['key'] ?? '?')),
        'webhook'        => 'Webhook → ' . (parse_url((string) ($a['url'] ?? ''), PHP_URL_HOST) ?: '?'),
        default          => Automations::ACTIONS[$a['type'] ?? ''] ?? '?',
    };
};
?>
<div class="page-header">
    <div>
        <h1>Αυτοματισμοί</h1>
        <p class="subtitle">Όταν συμβαίνει κάτι στο CRM και ισχύουν οι συνθήκες, εκτελούνται αυτόματα ενέργειες.</p>
    </div>
    <div class="actions">
        <a class="btn btn-primary btn-icon-only" href="<?= url('/crm/automations/create') ?>" title="Νέος αυτοματισμός" aria-label="Νέος αυτοματισμός"><?= icon('plus', 16) ?></a>
    </div>
</div>

<div class="adm-kpis">
    <div class="adm-kpi" style="--c:var(--success)"><span><?= icon('zap', 18) ?></span><div><strong><?= (int) $stats['active'] ?> / <?= count($rules) ?></strong><small>Ενεργοί κανόνες</small></div></div>
    <div class="adm-kpi" style="--c:var(--primary)"><span><?= icon('activity', 18) ?></span><div><strong><?= number_el($stats['runs']) ?></strong><small>Συνολικές εκτελέσεις</small></div></div>
    <div class="adm-kpi" style="--c:<?= $stats['failed'] ? 'var(--danger)' : 'var(--muted)' ?>"><span><?= icon('alert', 18) ?></span><div><strong><?= number_el($stats['failed']) ?></strong><small>Αποτυχίες (7 ημέρες)</small></div></div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table adm-table">
            <thead>
            <tr>
                <th>Κανόνας</th>
                <th>Όταν</th>
                <th class="hide-mobile">Αν / Τότε</th>
                <th>Ενεργός</th>
                <th class="hide-mobile text-right">Εκτελέσεις</th>
                <th class="hide-mobile">Τελευταία</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rules as $r): $rid = (int) $r['id']; $entity = Events::EVENTS[$r['trigger_event']][1] ?? 'deal'; ?>
                <tr class="<?= (int) $r['active'] === 1 ? '' : 'adm-inactive' ?>">
                    <td>
                        <a href="<?= url("/crm/automations/{$rid}/edit") ?>"><strong><?= e($r['name']) ?></strong></a>
                        <?php if ($r['description']): ?><div class="small muted adm-ellipsis"><?= e($r['description']) ?></div><?php endif; ?>
                        <?php if ((int) $r['recent_failures'] > 0): ?>
                            <a class="badge badge-danger" href="<?= url("/crm/automations/{$rid}/logs") ?>"><?= icon('alert', 11) ?> <?= (int) $r['recent_failures'] ?> αποτυχίες</a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="adm-trigger"><?= icon($entityIcons[$entity] ?? 'zap', 14) ?> <?= e(Events::label($r['trigger_event'])) ?></span>
                        <div class="small muted mono"><?= e($r['trigger_event']) ?></div>
                    </td>
                    <td class="hide-mobile">
                        <ul class="adm-summary">
                            <?php foreach ($r['conditions'] as $c): ?>
                                <li class="is-if"><span>ΑΝ</span><?= e($describeCondition($entity, $c)) ?></li>
                            <?php endforeach; ?>
                            <?php foreach ($r['actions'] as $a): ?>
                                <li class="is-then"><span>ΤΟΤΕ</span><?= e($describeAction($a, App\Crm\Events::EVENTS[$r['trigger_event']][1] ?? '')) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </td>
                    <td>
                        <form method="post" action="<?= url("/crm/automations/{$rid}/toggle") ?>" data-ajax-switch>
                            <?= csrf_field() ?>
                            <label class="switch" title="Ενεργοποίηση / απενεργοποίηση">
                                <input type="checkbox" <?= (int) $r['active'] === 1 ? 'checked' : '' ?> aria-label="Ενεργός"><i></i>
                            </label>
                            <noscript><button class="btn btn-sm">Εναλλαγή</button></noscript>
                        </form>
                    </td>
                    <td class="hide-mobile text-right"><?= number_el($r['run_count']) ?></td>
                    <td class="hide-mobile muted nowrap" title="<?= e(format_date($r['last_run_at'])) ?>"><?= e(time_ago($r['last_run_at'])) ?></td>
                    <td class="text-right">
                        <div class="dropdown" data-dropdown>
                            <button type="button" class="btn-icon" data-dropdown-toggle aria-label="Ενέργειες"><?= icon('more', 18) ?></button>
                            <div class="dropdown-menu">
                                <a href="<?= url("/crm/automations/{$rid}/edit") ?>"><?= icon('edit', 15) ?> Επεξεργασία</a>
                                <a href="<?= url("/crm/automations/{$rid}/logs") ?>"><?= icon('clock', 15) ?> Ιστορικό εκτελέσεων</a>
                                <form method="post" action="<?= url("/crm/automations/{$rid}/duplicate") ?>">
                                    <?= csrf_field() ?>
                                    <button><?= icon('copy', 15) ?> Αντίγραφο</button>
                                </form>
                                <form method="post" action="<?= url("/crm/automations/{$rid}/delete") ?>">
                                    <?= csrf_field() ?>
                                    <button class="danger" data-confirm="Να διαγραφεί ο αυτοματισμός «<?= e($r['name']) ?>» και το ιστορικό του;"><?= icon('trash', 15) ?> Διαγραφή</button>
                                </form>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$rules): ?>
        <div class="empty">
            <?= icon('zap', 32) ?>
            <h3>Δεν υπάρχουν αυτοματισμοί</h3>
            <p>Ξεκινήστε από ένα πρότυπο παρακάτω ή δημιουργήστε δικό σας κανόνα.</p>
        </div>
    <?php endif; ?>
</div>

<h2 class="adm-section-title"><?= icon('star', 18) ?> Πρότυπα</h2>
<p class="muted small adm-section-sub">Έτοιμες συνταγές με ένα κλικ — ανοίγουν στον builder για να τις προσαρμόσετε πριν την αποθήκευση.</p>
<div class="adm-templates">
    <?php foreach ($templates as $key => $t): ?>
        <a class="card adm-template" href="<?= url('/crm/automations/create', ['template' => $key]) ?>" style="--c:<?= e($t['color']) ?>">
            <span class="adm-template-icon"><?= icon($t['icon'], 20) ?></span>
            <strong><?= e($t['name']) ?></strong>
            <span class="small muted"><?= e($t['description']) ?></span>
            <span class="adm-template-foot">
                <span class="badge badge-muted"><?= e(Events::label($t['trigger_event'])) ?></span>
                <span class="adm-template-cta">Χρήση <?= icon('back', 14) ?></span>
            </span>
        </a>
    <?php endforeach; ?>
</div>

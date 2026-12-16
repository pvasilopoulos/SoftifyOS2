<?php
/**
 * @var array $pipelines, $stages, $kinds, $fields, $lists, $listUsage, $tags, $teams, $teamMembers, $members
 */
$fieldCount = array_sum(array_map('count', $fields));
?>
<div class="page-header">
    <div>
        <h1>Παραμετροποίηση CRM</h1>
        <p class="subtitle">Pipelines, προσαρμοσμένα πεδία, λίστες, ετικέτες και ομάδες · <span class="scope-pill"><?= icon('building', 12) ?> <?= e(tenant()['name'] ?? '') ?></span></p>
    </div>
    <div class="actions">
        <?php if (can('crm.automations.manage')): ?>
            <a class="btn btn-ghost" href="<?= url('/crm/automations') ?>"><?= icon('zap', 16) ?> Αυτοματισμοί</a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= url('/crm/list-views') ?>"><?= icon('columns', 16) ?> Ευρετήρια & φίλτρα</a>
        <?php if (can('crm.webhooks.manage')): ?>
            <a class="btn btn-ghost" href="<?= url('/crm/webhooks') ?>"><?= icon('webhook', 16) ?> Webhooks & API</a>
        <?php endif; ?>
    </div>
</div>

<div class="tabs" data-tabs>
    <button data-tab="pipelines"><?= icon('columns', 15) ?> Pipelines <span class="count"><?= count($pipelines) ?></span></button>
    <button data-tab="fields"><?= icon('list', 15) ?> Πεδία <span class="count"><?= $fieldCount ?></span></button>
    <button data-tab="lists"><?= icon('filter', 15) ?> Λίστες</button>
    <button data-tab="tags"><?= icon('tag', 15) ?> Ετικέτες <span class="count"><?= count($tags) ?></span></button>
    <button data-tab="teams"><?= icon('users', 15) ?> Ομάδες <span class="count"><?= count($teams) ?></span></button>
</div>

<?php include __DIR__ . '/_pipelines.php'; ?>
<?php include __DIR__ . '/_fields.php'; ?>
<?php include __DIR__ . '/_lists.php'; ?>
<?php include __DIR__ . '/_tags.php'; ?>
<?php include __DIR__ . '/_teams.php'; ?>

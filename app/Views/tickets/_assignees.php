<?php
/**
 * Επιλογή υπευθύνων (πολλαπλή, με κύριο υπεύθυνο).
 * mode=form: γράφει κρυφά πεδία assignee_id + assignee_ids[] στη φόρμα· mode=live: αποθηκεύει αμέσως στο $url.
 * @var string $mode  @var list<int> $selected  @var ?int $primary  @var bool $editable  @var bool $selfOnly  @var ?string $url
 */
$selected = array_values(array_map('intval', $selected ?? []));
$data = [
    'members' => array_map(static fn ($m) => [
        'id' => (int) $m['id'], 'name' => (string) $m['name'], 'color' => avatar_color((string) ($m['email'] ?? $m['name'])), 'ini' => initials((string) $m['name']),
    ], tenant_members()),
    'selected' => $selected,
    'primary' => $primary ?? ($selected[0] ?? null),
    'me' => (int) App\Core\Auth::id(),
];
?>
<div class="tk-asg" data-tk-asg data-mode="<?= e($mode) ?>"<?= !empty($url) ? ' data-url="' . e(url($url)) . '"' : '' ?>
     data-editable="<?= !empty($editable) ? '1' : '0' ?>" data-self-only="<?= !empty($selfOnly) ? '1' : '0' ?>">
    <script type="application/json" data-tk-asg-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <div class="tk-asg-chips" data-tk-asg-chips></div>
    <?php if ($mode === 'form'): ?><div data-tk-asg-inputs></div><?php endif; ?>
</div>

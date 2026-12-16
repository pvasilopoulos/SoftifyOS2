<?php
/** @var array $history  audit_logs rows με user_name */
$labels = [
    'first_name' => 'Όνομα', 'last_name' => 'Επώνυμο', 'email' => 'Email', 'phone' => 'Τηλέφωνο', 'mobile' => 'Κινητό',
    'job_title' => 'Θέση', 'company_id' => 'Πελάτης', 'lifecycle' => 'Κύκλος ζωής', 'lead_score' => 'Lead score',
    'source_id' => 'Πηγή', 'owner_id' => 'Υπεύθυνος', 'city' => 'Πόλη', 'address' => 'Διεύθυνση', 'notes' => 'Σημειώσεις',
    'name' => 'Επωνυμία', 'vat_number' => 'ΑΦΜ', 'industry_id' => 'Κλάδος', 'website' => 'Website', 'title' => 'Τίτλος',
    'amount' => 'Ποσό', 'stage_id' => 'Στάδιο', 'pipeline_id' => 'Pipeline', 'expected_close' => 'Αναμ. κλείσιμο',
    'status' => 'Κατάσταση', 'probability' => 'Πιθανότητα', 'priority' => 'Προτεραιότητα', 'contact_id' => 'Επαφή',
    'tax_office' => 'ΔΟΥ', 'postal_code' => 'ΤΚ', 'country' => 'Χώρα', 'employees' => 'Εργαζόμενοι', 'annual_revenue' => 'Ετήσιος τζίρος',
    'description' => 'Περιγραφή', 'currency' => 'Νόμισμα', 'lost_reason' => 'Λόγος απώλειας', 'lost_reason_id' => 'Λόγος απώλειας', 'lost_note' => 'Σημείωση απώλειας', 'tags' => 'Ετικέτες',
];
?>
<div class="card">
    <div class="card-header"><h3>Ιστορικό αλλαγών</h3></div>
    <?php if ($history): ?>
        <ul class="timeline card-body">
            <?php foreach ($history as $h): $meta = $h['meta'] ? json_decode($h['meta'], true) : []; ?>
                <li>
                    <span class="tl-icon tone-<?= str_contains($h['action'], 'deleted') ? 'danger' : (str_contains($h['action'], 'created') ? 'success' : 'primary') ?>"><?= icon(str_contains($h['action'], 'created') ? 'plus' : 'edit', 14) ?></span>
                    <div class="tl-body">
                        <div><strong><?= e($h['user_name'] ?? 'Σύστημα') ?></strong> · <?= e($h['description']) ?></div>
                        <?php if (!empty($meta['changes'])): ?>
                            <ul class="change-list">
                                <?php foreach ($meta['changes'] as $field => $ch): ?>
                                    <li><span class="muted"><?= e($labels[$field] ?? (str_starts_with($field, 'cf.') ? substr($field, 3) : $field)) ?>:</span>
                                        <del><?= e(is_scalar($ch['from'] ?? null) ? $ch['from'] : '—') ?></del> → <ins><?= e(is_scalar($ch['to'] ?? null) ? $ch['to'] : '—') ?></ins></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <small class="muted" title="<?= e(format_date($h['created_at'])) ?>"><?= e(time_ago($h['created_at'])) ?></small>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <div class="empty small"><p class="muted">Δεν υπάρχει ιστορικό.</p></div>
    <?php endif; ?>
</div>

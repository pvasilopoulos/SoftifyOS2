<?php
/**
 * Ticket, φάση 6: SoftiAI (σύνοψη, ταξινόμηση, ερώτηση στη γνώση). Τα αποτελέσματα αποδίδονται από το 58-tickets.js.
 * @var array $t  @var array $ai  @var bool $canEditFields
 */
use App\Tickets\Ai;

$sent = $t['sentiment'] && isset(Ai::SENTIMENTS[$t['sentiment']]) ? $t['sentiment'] : null;
$state = json_encode(['summary' => $ai['summary'], 'classify' => $ai['classify'], 'canApply' => $canEditFields], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<section class="card tk-ai" data-tk-ai>
    <script type="application/json" data-tk-ai-state><?= $state ?></script>
    <div class="card-body">
        <h4>
            <?= icon('sparkles', 14) ?> SoftiAI
            <span class="tk-sentiment is-<?= e((string) $sent) ?>" data-tk-ai-sentiment<?= $sent ? '' : ' hidden' ?> title="Διάθεση πελάτη (εκτίμηση AI)"><?= e($sent ? Ai::SENTIMENTS[$sent] : '') ?></span>
        </h4>
        <div class="tk-ai-actions">
            <button type="button" class="btn btn-sm btn-ghost" data-tk-ai-run="summary"><?= icon('file', 13) ?> Σύνοψη</button>
            <button type="button" class="btn btn-sm btn-ghost" data-tk-ai-run="classify"><?= icon('tag', 13) ?> Ταξινόμηση</button>
        </div>
        <div class="tk-ai-out" data-tk-ai-out aria-live="polite"></div>
        <form class="tk-ai-ask" data-tk-ai-ask>
            <input class="input input-sm" name="question" maxlength="1000" placeholder="Ρωτήστε τη γνώση… (π.χ. πώς λύθηκε παρόμοιο;)" aria-label="Ερώτηση στο SoftiAI" required>
            <button class="btn btn-sm btn-ghost btn-icon-only" title="Ερώτηση" aria-label="Ερώτηση"><?= icon('send', 13) ?></button>
        </form>
        <div class="tk-ai-out" data-tk-ai-answer aria-live="polite"></div>
        <p class="muted small tk-ai-note">Οι προτάσεις του AI ελέγχονται πριν χρησιμοποιηθούν.</p>
    </div>
</section>

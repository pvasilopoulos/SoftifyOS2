<?php
/** Αξιολόγηση εξυπηρέτησης. @var array $s  @var ?array $t  @var string $token  @var bool $expired  @var string $scale  @var bool $withComment  @var int $pre  @var bool $thanks  @var string $base */
use App\Tickets\Csat;

$opts = $scale === '2' ? [5 => ['Ικανοποιημένος', 'check'], 1 => ['Μη ικανοποιημένος', 'x']] : array_map(static fn ($l) => [$l, 'star'], Csat::LABELS);
?>
<div class="hc-narrow">
    <section class="card hc-box">
        <?php if ($thanks): ?>
            <div class="hc-done">
                <span class="hc-done-ic"><?= icon('check', 26) ?></span>
                <h1>Ευχαριστούμε!</h1>
                <p>Η αξιολόγησή σας καταχωρίστηκε.</p>
            </div>
        <?php elseif ($expired): ?>
            <h1>Αξιολόγηση</h1>
            <div class="alert alert-warning"><?= icon('alert', 16) ?> Ο σύνδεσμος αξιολόγησης έχει λήξει.</div>
        <?php else: ?>
            <h1>Πώς σας εξυπηρετήσαμε;</h1>
            <?php if ($t): ?><p class="muted">Αίτημα <?= e($t['number']) ?> · <?= e($t['subject']) ?></p><?php endif; ?>
            <form method="post" action="<?= url($base . '/survey/' . rawurlencode($token)) ?>" class="stack">
                <?= csrf_field() ?>
                <fieldset class="hc-rating<?= $scale === '2' ? ' is-binary' : '' ?>">
                    <legend class="sr-only">Βαθμολογία</legend>
                    <?php foreach ($opts as $val => [$label, $ic]): ?>
                        <label class="hc-rate">
                            <input type="radio" name="score" value="<?= (int) $val ?>" <?= $pre === (int) $val ? 'checked' : '' ?> required>
                            <span><?= $scale === '2' ? icon($ic, 22) : '<b>' . (int) $val . '</b>' . icon('star', 16) ?><small><?= e($label) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <?= field_error('score') ?>
                <?php if ($withComment): ?>
                    <div class="field">
                        <label for="hc-comment">Θέλετε να μας πείτε κάτι ακόμη; (προαιρετικό)</label>
                        <textarea class="input" id="hc-comment" name="comment" rows="4" maxlength="1000"><?= e((string) ($s['comment'] ?? '')) ?></textarea>
                    </div>
                <?php endif; ?>
                <div><button class="btn btn-primary"><?= icon('send', 15) ?> Υποβολή</button></div>
            </form>
        <?php endif; ?>
    </section>
</div>

<?php
/**
 * Αίτημα πελάτη: συνομιλία (μόνο μηνύματα πελάτη και απαντήσεις που στάλθηκαν), απάντηση, κλείσιμο, αξιολόγηση.
 * Τα body_html των μηνυμάτων είναι καθαρισμένα από το Tickets::addMessage (HtmlSanitizer).
 * @var array $t  @var array $messages  @var ?array $status  @var bool $canReply  @var bool $canClose  @var ?array $survey  @var ?string $surveyUrl  @var bool $attachments  @var string $base  @var array $s
 */
use App\Tickets\Csat;

$last = count($messages) - 1;
?>
<nav class="hc-crumbs"><a href="<?= url($base . '/tickets') ?>">Τα αιτήματά μου</a> <span>›</span> <?= e($t['number']) ?></nav>
<div class="hc-head hc-head-row">
    <div>
        <h1><?= e($t['subject']) ?></h1>
        <p class="muted small"><?= e($t['number']) ?> · Άνοιξε <?= e(format_date((string) $t['created_at'])) ?><?php if (!empty($handlers)): ?> · Το χειρίζ<?= count($handlers) > 1 ? 'ονται' : 'εται' ?>: <?= e(implode(', ', $handlers)) ?><?php endif; ?></p>
    </div>
    <span class="hc-status hc-status-<?= e($t['status_category']) ?>"><?= e($status['name'] ?? '') ?></span>
</div>

<?php if ($survey && $survey['answered_at']): ?>
    <div class="alert alert-info"><?= icon('star', 16) ?> Η αξιολόγησή σας: <b><?= e(Csat::label((int) $survey['score'], $s['csat_scale'])) ?></b>. Ευχαριστούμε!<?php if ($surveyUrl): ?> <a href="<?= url($surveyUrl) ?>">Αλλαγή</a><?php endif; ?></div>
<?php elseif ($surveyUrl): ?>
    <div class="hc-contact"><div><b>Πώς σας εξυπηρετήσαμε;</b><span>Η γνώμη σας μας βοηθά να γινόμαστε καλύτεροι.</span></div><a class="btn btn-primary" href="<?= url($surveyUrl) ?>"><?= icon('star', 15) ?> Αξιολόγηση</a></div>
<?php endif; ?>

<div class="hc-thread">
    <?php foreach ($messages as $i => $m): $mine = $m['kind'] === 'customer'; ?>
        <article class="hc-msg<?= $mine ? ' is-mine' : '' ?>"<?= $i === $last ? ' id="last"' : '' ?>>
            <header>
                <b><?= e($mine ? ($m['from_name'] ?: $m['from_email'] ?: 'Εσείς') : ($m['user_name'] ?: 'Υποστήριξη')) ?></b>
                <?php if (!$mine): ?><span class="badge">Υποστήριξη</span><?php endif; ?>
                <small class="muted"><?= e(format_date((string) $m['created_at'])) ?></small>
            </header>
            <div class="hc-prose"><?= $m['body_html'] ?></div>
            <?php if ($m['files']): ?>
                <div class="hc-files">
                    <?php foreach ($m['files'] as $f): if ($f['inline_cid']) continue; ?>
                        <a href="<?= url($base . '/files/' . (int) $f['id']) ?>"><?= icon('paperclip', 13) ?> <?= e($f['name']) ?> <small class="muted"><?= e(format_bytes((int) $f['size'])) ?></small></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>

<?php if ($canReply): ?>
    <section class="card hc-box">
        <h3>Απάντηση</h3>
        <form method="post" action="<?= url($base . '/tickets/' . rawurlencode((string) $t['number']) . '/reply') ?>" enctype="multipart/form-data" class="stack">
            <?= csrf_field() ?>
            <textarea class="input<?= invalid('message') ?>" name="message" rows="5" maxlength="20000" aria-label="Το μήνυμά σας" required><?= e((string) old('message', '')) ?></textarea>
            <?= field_error('message') ?>
            <?php if ($attachments): ?><input class="input" type="file" name="files[]" multiple aria-label="Συνημμένα"><?= field_error('files') ?><?php endif; ?>
            <div class="hc-row">
                <button class="btn btn-primary"><?= icon('send', 15) ?> Αποστολή</button>
                <?php if (in_array($t['status_category'], ['solved'], true)): ?><span class="muted small">Με την απάντησή σας το αίτημα ανοίγει ξανά.</span><?php endif; ?>
            </div>
        </form>
        <?php if ($canClose): ?>
            <form method="post" action="<?= url($base . '/tickets/' . rawurlencode((string) $t['number']) . '/close') ?>" class="hc-close">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm"><?= icon('check', 14) ?> Το θέμα λύθηκε· κλείσιμο αιτήματος</button>
            </form>
        <?php endif; ?>
    </section>
<?php else: ?>
    <p class="muted hc-empty">Το αίτημα έχει κλείσει. Για κάτι νέο, <a href="<?= url($base . '/tickets/new') ?>">ανοίξτε νέο αίτημα</a>.</p>
<?php endif; ?>

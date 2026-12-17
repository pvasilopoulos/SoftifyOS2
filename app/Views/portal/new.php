<?php /** Νέο αίτημα από την πύλη. @var array $categories  @var array $fieldRows  @var bool $attachments  @var string $base */ ?>
<nav class="hc-crumbs"><a href="<?= url($base . '/tickets') ?>">Τα αιτήματά μου</a> <span>›</span> Νέο αίτημα</nav>
<div class="hc-narrow hc-wide">
    <section class="card hc-box">
        <h1>Νέο αίτημα</h1>
        <form method="post" action="<?= url($base . '/tickets') ?>" enctype="multipart/form-data" class="stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="hc-subject">Θέμα <span class="req">*</span></label>
                <input class="input<?= invalid('subject') ?>" id="hc-subject" name="subject" value="<?= e((string) old('subject', '')) ?>" maxlength="200" required>
                <?= field_error('subject') ?>
            </div>
            <?php if ($categories): ?>
                <div class="field">
                    <label for="hc-cat">Κατηγορία</label>
                    <select class="input" id="hc-cat" name="category_id">
                        <option value="">—</option>
                        <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (string) old('category_id', '') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="field">
                <label for="hc-message">Περιγραφή <span class="req">*</span></label>
                <textarea class="input<?= invalid('message') ?>" id="hc-message" name="message" rows="8" maxlength="20000" required><?= e((string) old('message', '')) ?></textarea>
                <?= field_error('message') ?>
            </div>
            <?php if ($fieldRows): ?><?= partial('tickets/_custom_fields', ['rows' => $fieldRows, 'mode' => 'create']) ?><?php endif; ?>
            <?php if ($attachments): ?>
                <div class="field">
                    <label for="hc-files"><?= icon('paperclip', 14) ?> Συνημμένα (έως 5)</label>
                    <input class="input" type="file" id="hc-files" name="files[]" multiple>
                    <?= field_error('files') ?>
                </div>
            <?php endif; ?>
            <div><button class="btn btn-primary"><?= icon('send', 15) ?> Υποβολή αιτήματος</button></div>
        </form>
    </section>
</div>

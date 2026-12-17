<?php
/**
 * Φόρμα ιστοσελίδας. Anti-spam: κρυφό πεδίο «website», υπογεγραμμένο token με χρόνο (_ft), όρια ανά IP.
 * @var array $form  @var string $base  @var string $token  @var array $categories  @var array $fieldRows  @var bool $embed  @var array $old  @var array $errors  @var bool $done
 */
$o = static fn (string $k) => (string) ($old[$k] ?? '');
$err = static fn (string $k) => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
$inv = static fn (string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$action = url($base . '/form/' . $form['public_key']) . ($embed ? '?embed=1' : '');
?>
<section class="card hc-box">
    <?php if ($done): ?>
        <div class="hc-done">
            <span class="hc-done-ic"><?= icon('check', 26) ?></span>
            <h1>Ευχαριστούμε!</h1>
            <p><?= nl2br(e($form['success_message'] ?: 'Λάβαμε το μήνυμά σας και θα επικοινωνήσουμε μαζί σας σύντομα.')) ?></p>
            <a class="btn btn-ghost btn-sm" href="<?= e($action) ?>">Νέο μήνυμα</a>
        </div>
    <?php else: ?>
        <h1><?= e($form['title'] ?: $form['name']) ?></h1>
        <?php if ($form['intro']): ?><p class="muted hc-form-intro"><?= nl2br(e($form['intro'])) ?></p><?php endif; ?>
        <?php if (isset($errors['_form'])): ?><div class="alert alert-warning"><?= icon('alert', 16) ?> <?= e($errors['_form']) ?></div><?php endif; ?>
        <form method="post" action="<?= e($action) ?>" class="stack" novalidate>
            <input type="hidden" name="_ft" value="<?= e($token) ?>">
            <div class="hc-hp" aria-hidden="true"><label>Ιστοσελίδα <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="form-grid">
                <div class="field">
                    <label for="wf-name">Ονοματεπώνυμο <span class="req">*</span></label>
                    <input class="input<?= $inv('name') ?>" id="wf-name" name="name" value="<?= e($o('name')) ?>" maxlength="190" autocomplete="name" required>
                    <?= $err('name') ?>
                </div>
                <div class="field">
                    <label for="wf-email">Email <span class="req">*</span></label>
                    <input class="input<?= $inv('email') ?>" type="email" id="wf-email" name="email" value="<?= e($o('email')) ?>" maxlength="190" autocomplete="email" required>
                    <?= $err('email') ?>
                </div>
                <?php if ((int) $form['ask_phone']): ?>
                    <div class="field"><label for="wf-phone">Τηλέφωνο</label><input class="input" type="tel" id="wf-phone" name="phone" value="<?= e($o('phone')) ?>" maxlength="40" autocomplete="tel"></div>
                <?php endif; ?>
                <?php if ((int) $form['ask_company']): ?>
                    <div class="field"><label for="wf-company">Εταιρεία</label><input class="input" id="wf-company" name="company" value="<?= e($o('company')) ?>" maxlength="190" autocomplete="organization"></div>
                <?php endif; ?>
                <?php if ($categories): ?>
                    <div class="field">
                        <label for="wf-cat">Θέμα αιτήματος</label>
                        <select class="input" id="wf-cat" name="category_id">
                            <option value="">—</option>
                            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $o('category_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="field span-2">
                    <label for="wf-subject">Θέμα <span class="req">*</span></label>
                    <input class="input<?= $inv('subject') ?>" id="wf-subject" name="subject" value="<?= e($o('subject')) ?>" maxlength="200" required>
                    <?= $err('subject') ?>
                </div>
                <div class="field span-2">
                    <label for="wf-message">Μήνυμα <span class="req">*</span></label>
                    <textarea class="input<?= $inv('message') ?>" id="wf-message" name="message" rows="6" maxlength="20000" required><?= e($o('message')) ?></textarea>
                    <?= $err('message') ?>
                </div>
            </div>
            <?php if ($fieldRows): ?><?= partial('tickets/_custom_fields', ['rows' => $fieldRows, 'mode' => 'create']) ?><?php endif; ?>
            <div><button class="btn btn-primary"><?= icon('send', 15) ?> Αποστολή</button></div>
            <p class="muted small">Τα στοιχεία σας χρησιμοποιούνται μόνο για την απάντηση στο αίτημά σας.</p>
        </form>
    <?php endif; ?>
</section>

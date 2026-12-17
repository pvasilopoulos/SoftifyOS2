<?php
/**
 * Φόρμα συμβολαίου υποστήριξης.
 * @var array $c  @var array $policies  @var string $defaultRate
 */
use App\Tickets\Contracts;

$id = (int) ($c['id'] ?? 0);
$v = static fn (string $k) => (string) old($k, $c[$k] ?? '');
$companyId = (int) old('company_id', $c['company_id'] ?? 0);
$companyName = $companyId === (int) ($c['company_id'] ?? 0) ? ($c['company_name'] ?? null) : ($companyId ? (string) db()->value('SELECT name FROM crm_companies WHERE id = ? AND tenant_id = ?', [$companyId, \App\Core\Tenant::id()]) : null);
$num = static fn ($x) => $x === '' || $x === null ? '' : rtrim(rtrim(number_format((float) $x, 2, ',', ''), '0'), ',');
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= url($id ? '/contracts/' . $id : '/contracts') ?>"><?= icon('back', 14) ?> <?= $id ? e($c['name']) : 'Συμβόλαια' ?></a>
        <h1><?= $id ? 'Επεξεργασία συμβολαίου' : 'Νέο συμβόλαιο' ?></h1>
    </div>
</div>

<form method="post" action="<?= url($id ? '/contracts/' . $id : '/contracts') ?>" class="grid grid-3-1">
    <?= csrf_field() ?>
    <div class="stack">
        <section class="card">
            <div class="card-header"><h3>Στοιχεία</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label>Πελάτης <span class="req">*</span></label>
                    <?= lookup_field('company_id', 'companies', $companyId ?: null, $companyName, ['placeholder' => 'Αναζήτηση πελάτη…']) ?>
                    <?= field_error('company_id') ?>
                </div>
                <div class="field">
                    <label for="ct-name">Όνομα <span class="req">*</span></label>
                    <input class="input<?= invalid('name') ?>" id="ct-name" name="name" value="<?= e($v('name')) ?>" required maxlength="190" placeholder="π.χ. Υποστήριξη IT 2026">
                    <?= field_error('name') ?>
                </div>
                <div class="field">
                    <label for="ct-start">Έναρξη</label>
                    <input class="input<?= invalid('starts_on') ?>" type="date" id="ct-start" name="starts_on" value="<?= e($v('starts_on')) ?>">
                    <?= field_error('starts_on') ?>
                </div>
                <div class="field">
                    <label for="ct-end">Λήξη <span class="muted small">(κενό = αόριστη)</span></label>
                    <input class="input<?= invalid('ends_on') ?>" type="date" id="ct-end" name="ends_on" value="<?= e($v('ends_on')) ?>">
                    <?= field_error('ends_on') ?>
                </div>
                <div class="field span-2">
                    <label for="ct-cov">Τι καλύπτει</label>
                    <textarea class="input" id="ct-cov" name="coverage" rows="3" maxlength="5000" placeholder="π.χ. Απομακρυσμένη υποστήριξη, 2 επισκέψεις τον μήνα, εξαιρούνται ανταλλακτικά"><?= e($v('coverage')) ?></textarea>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Τράπεζα ωρών & τιμές</h3></div>
            <div class="card-body form-grid">
                <div class="field">
                    <label for="ct-hours">Ώρες που περιλαμβάνονται</label>
                    <input class="input<?= invalid('hours_included') ?>" id="ct-hours" name="hours_included" value="<?= e(old('hours_included', $num($c['hours_included'] ?? ''))) ?>" inputmode="decimal" placeholder="0">
                    <small class="muted">0 = χωρίς τράπεζα· όλος ο χρόνος χρεώνεται με την τιμή ώρας.</small>
                    <?= field_error('hours_included') ?>
                </div>
                <div class="field">
                    <label for="ct-period">Ανανέωση ωρών</label>
                    <select class="input" id="ct-period" name="period">
                        <?php foreach (Contracts::PERIODS as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('period') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="ct-rate">Τιμή ώρας (€)</label>
                    <input class="input<?= invalid('hourly_rate') ?>" id="ct-rate" name="hourly_rate" value="<?= e(old('hourly_rate', (float) ($c['hourly_rate'] ?? 0) > 0 ? $num($c['hourly_rate']) : '')) ?>" inputmode="decimal" placeholder="<?= e($num($defaultRate)) ?: '0' ?>">
                    <small class="muted">Κενό = η τιμή του οργανισμού (<?= e(money($defaultRate)) ?>).</small>
                </div>
                <div class="field">
                    <label for="ct-over">Τιμή υπέρβασης (€)</label>
                    <input class="input<?= invalid('overage_rate') ?>" id="ct-over" name="overage_rate" value="<?= e(old('overage_rate', (float) ($c['overage_rate'] ?? 0) > 0 ? $num($c['overage_rate']) : '')) ?>" inputmode="decimal" placeholder="ίδια με την τιμή ώρας">
                </div>
                <div class="field">
                    <label for="ct-exh">Όταν τελειώσουν οι ώρες</label>
                    <select class="input" id="ct-exh" name="on_exhausted">
                        <?php foreach (Contracts::ON_EXHAUSTED as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('on_exhausted') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="ct-alert">Ειδοποίηση στο</label>
                    <span class="st-num"><input class="input<?= invalid('alert_percent') ?>" type="number" id="ct-alert" name="alert_percent" value="<?= e($v('alert_percent')) ?>" min="0" max="100"><span class="st-unit">%</span></span>
                    <small class="muted">των ωρών της περιόδου (0 = χωρίς ειδοποίηση).</small>
                    <?= field_error('alert_percent') ?>
                </div>
            </div>
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card-body stack">
                <div class="field">
                    <label for="ct-status">Κατάσταση</label>
                    <select class="input" id="ct-status" name="status">
                        <?php foreach (Contracts::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $v('status') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="ct-sla">SLA συμβολαίου</label>
                    <select class="input" id="ct-sla" name="sla_policy_id">
                        <option value="">— Οι γενικές πολιτικές —</option>
                        <?php foreach ($policies as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $v('sla_policy_id') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
                    </select>
                    <small class="muted">Υπερισχύει για τα tickets του συμβολαίου.</small>
                </div>
                <div class="field">
                    <label for="ct-notes">Σημειώσεις</label>
                    <textarea class="input" id="ct-notes" name="notes" rows="4" maxlength="5000"><?= e($v('notes')) ?></textarea>
                </div>
                <button class="btn btn-primary"><?= icon('check', 16) ?> Αποθήκευση</button>
            </div>
        </section>
    </div>
</form>

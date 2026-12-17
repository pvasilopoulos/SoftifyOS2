<?php
/**
 * @var array $depts  @var array $members  @var array $open  @var array $hours  @var array $mailboxes  @var string $section
 */
use App\Tickets\Assign;

$users = tenant_members();
$boxByDept = [];
foreach ($mailboxes as $b) {
    $boxByDept[(int) $b['department_id']][] = $b['address'];
}
$tops = array_values(array_filter($depts, static fn ($d) => !$d['parent_id']));
$ordered = [];
foreach ($tops as $d) {
    $ordered[] = $d;
    foreach ($depts as $c) {
        if ((int) $c['parent_id'] === (int) $d['id']) {
            $ordered[] = $c;
        }
    }
}
$form = static function (?array $d) use ($users, $members, $hours, $tops): string {
    $id = (int) ($d['id'] ?? 0);
    $m = $members[$id] ?? [];
    $val = static fn (string $k, string $def = '') => e((string) ($d[$k] ?? $def));
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/departments' . ($id ? '/' . $id : '')) ?>" class="form-grid tks-dept-form">
        <?= csrf_field() ?>
        <div class="field span-2"><label>Όνομα <span class="req">*</span></label><input class="input" name="name" value="<?= $val('name') ?>" required maxlength="120"></div>
        <div class="field"><label>Χρώμα</label><input class="input" type="color" name="color" value="<?= $val('color', '#6366f1') ?>"></div>
        <div class="field">
            <label>Υπο-ομάδα του</label>
            <select class="input" name="parent_id">
                <option value="">— Κύριο τμήμα —</option>
                <?php foreach ($tops as $p): if ((int) $p['id'] === $id) continue; ?>
                    <option value="<?= (int) $p['id'] ?>" <?= (int) ($d['parent_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field span-2"><label>Περιγραφή</label><input class="input" name="description" value="<?= $val('description') ?>" maxlength="500"></div>
        <div class="field">
            <label>Υπεύθυνος τμήματος</label>
            <select class="input" name="manager_id">
                <option value="">—</option>
                <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) ($d['manager_id'] ?? 0) === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?>
            </select>
            <small class="muted">Βλέπει τα tickets των υπο-ομάδων και δέχεται κλιμακώσεις.</small>
        </div>
        <div class="field">
            <label>Ορατότητα</label>
            <select class="input" name="visibility">
                <option value="department" <?= ($d['visibility'] ?? 'department') === 'department' ? 'selected' : '' ?>>Μόνο τα μέλη του τμήματος</option>
                <option value="all" <?= ($d['visibility'] ?? '') === 'all' ? 'selected' : '' ?>>Όλοι με δικαίωμα tickets</option>
            </select>
        </div>
        <div class="field span-2">
            <label>Μέλη <small class="muted">(★ = επικεφαλής ομάδας)</small></label>
            <div class="tks-members">
                <?php foreach ($users as $u): $uid = (int) $u['id']; ?>
                    <span class="tks-member">
                        <label class="check"><input type="checkbox" name="members[]" value="<?= $uid ?>" <?= isset($m[$uid]) ? 'checked' : '' ?>> <?= e($u['name']) ?></label>
                        <label class="tks-lead" title="Επικεφαλής"><input type="checkbox" name="leads[]" value="<?= $uid ?>" <?= ($m[$uid] ?? '') === 'lead' ? 'checked' : '' ?>>★</label>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field">
            <label>Αυτόματη ανάθεση</label>
            <select class="input" name="assign_mode">
                <?php foreach (Assign::MODES as $k => $l): ?><option value="<?= e($k) ?>" <?= ($d['assign_mode'] ?? 'manual') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field"><label>Όριο ανοιχτών ανά μέλος</label><input class="input" type="number" name="max_open" min="0" max="1000" value="<?= $val('max_open', '0') ?>"><small class="muted">0 = χωρίς όριο</small></div>
        <div class="field"><label>Επανανάθεση χωρίς απάντηση μετά από</label><div class="st-num"><input class="input" type="number" name="reassign_minutes" min="0" max="10080" value="<?= $val('reassign_minutes', '0') ?>"><span class="st-unit">λεπτά</span></div></div>
        <div class="field">
            <label>Ωράριο</label>
            <select class="input" name="hours_id">
                <option value="">Το προεπιλεγμένο του οργανισμού</option>
                <?php foreach ($hours as $h): ?><option value="<?= (int) $h['id'] ?>" <?= (int) ($d['hours_id'] ?? 0) === (int) $h['id'] ? 'selected' : '' ?>><?= e($h['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <label class="check span-2"><input type="checkbox" name="only_available" value="1" <?= !empty($d['only_available']) ? 'checked' : '' ?>> Αυτόματη ανάθεση μόνο σε διαθέσιμα μέλη εντός βάρδιας</label>
        <div class="field"><label>Όνομα αποστολέα email</label><input class="input" name="email_name" value="<?= $val('email_name') ?>" maxlength="120" placeholder="π.χ. Υποστήριξη Softify"></div>
        <div class="field span-2">
            <label>Υπογραφή email τμήματος</label>
            <textarea class="input" name="signature" data-tk-vars rows="4" maxlength="5000" placeholder="Μπαίνει κάτω από τις απαντήσεις, αν ο συνεργάτης δεν έχει δική του. Μεταβλητές: {agent.name}, {ticket.department}, {org.name}"><?= $val('signature') ?></textarea>
        </div>
        <label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" <?= ($d['active'] ?? 1) ? 'checked' : '' ?>> Ενεργό</label>
        <div class="span-2 tks-form-actions">
            <button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button>
        </div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<button type="button" class="btn btn-primary" data-tks-toggle="#tks-new-dept">' . icon('plus', 16) . ' Νέο τμήμα</button>']) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card" id="tks-new-dept" hidden>
            <div class="card-header"><h3>Νέο τμήμα</h3></div>
            <div class="card-body"><?= $form(null) ?></div>
        </section>
        <section class="card">
            <div class="table-wrap">
                <table class="table" data-tks-sortable="<?= e(url('/settings/tickets/lists/departments/sort')) ?>">
                    <thead><tr><th></th><th>Τμήμα</th><th>Μέλη</th><th>Ανάθεση</th><th>Mailbox</th><th>Ανοιχτά</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($ordered as $d): $did = (int) $d['id']; ?>
                            <tr data-id="<?= $did ?>" class="<?= $d['active'] ? '' : 'muted' ?>">
                                <td class="tks-drag" title="Σύρετε για σειρά"><?= icon('drag', 14) ?></td>
                                <td>
                                    <?= $d['parent_id'] ? '<span class="muted">↳</span> ' : '' ?><span class="tk-badge" style="--c:<?= e($d['color']) ?>"><?= e($d['name']) ?></span>
                                    <?= $d['visibility'] === 'all' ? '<span class="muted small"> · ορατό σε όλους</span>' : '' ?>
                                    <?= !$d['active'] ? '<span class="badge">Ανενεργό</span>' : '' ?>
                                    <?php if ($d['manager_name']): ?><div class="muted small">Υπεύθυνος: <?= e($d['manager_name']) ?></div><?php endif; ?>
                                </td>
                                <td><?= count($members[$did] ?? []) ?></td>
                                <td class="small"><?= e(Assign::MODES[$d['assign_mode']] ?? $d['assign_mode']) ?></td>
                                <td class="small"><?= e(implode(', ', $boxByDept[$did] ?? [])) ?: '<span class="muted">—</span>' ?></td>
                                <td><?= (int) ($open[$did] ?? 0) ?></td>
                                <td class="tks-actions">
                                    <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-dept-<?= $did ?>"><?= icon('edit', 14) ?></button>
                                    <form method="post" action="<?= url('/settings/tickets/departments/' . $did . '/delete') ?>" data-confirm="Να διαγραφεί το τμήμα «<?= e($d['name']) ?>»; (Αν έχει tickets, θα απενεργοποιηθεί.)"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" title="Διαγραφή"><?= icon('trash', 14) ?></button></form>
                                </td>
                            </tr>
                            <tr id="tks-dept-<?= $did ?>" hidden class="tks-edit-row"><td colspan="7"><?= $form($d) ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <p class="muted small"><?= icon('info', 13) ?> Τα μέλη ενός τμήματος βλέπουν τα tickets του. Χρήστες με δικαίωμα «Όλα τα tickets» τα βλέπουν όλα. Τα κοινόχρηστα mailbox ορίζονται στην ενότητα <a href="<?= url('/settings/tickets/email') ?>">Email & mailbox</a>.</p>
    </div>
</div>

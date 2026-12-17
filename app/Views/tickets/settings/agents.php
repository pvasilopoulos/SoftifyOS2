<?php
/** @var array $rows  @var string $section */
use App\Tickets\Assign;
use App\Tickets\Hours;

$users = tenant_members();
?>
<?= partial('tickets/settings/_head', ['section' => $section]) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <section class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Συνεργάτης</th><th>Κατάσταση</th><th>Τμήματα</th><th>Δεξιότητες</th><th>Ανοιχτά</th><th title="Τελευταίες 30 ημέρες· ticket με πολλούς υπευθύνους μετράει σε όλους">Επιλυμένα 30 ημ.</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): $u = $r['user']; $a = $r['agent']; $uid = (int) $u['id']; $shift = json_decode((string) ($a['shift'] ?? ''), true) ?: []; ?>
                            <tr>
                                <td><b><?= e($u['name']) ?></b><div class="muted small"><?= e($u['email'] ?? '') ?></div></td>
                                <td>
                                    <span class="tk-badge" style="--c:<?= $a['status'] === 'available' ? '#10b981' : ($a['status'] === 'away' ? '#f59e0b' : '#94a3b8') ?>"><?= e(Assign::STATUSES[$a['status']] ?? $a['status']) ?></span>
                                    <?php if ($a['away_until']): ?><div class="muted small">έως <?= e(format_date($a['away_until'])) ?></div><?php endif; ?>
                                </td>
                                <td class="small"><?= e(implode(', ', $r['departments'])) ?: '<span class="muted">—</span>' ?></td>
                                <td class="small"><?= e((string) ($a['skills'] ?? '')) ?: '<span class="muted">—</span>' ?></td>
                                <td><?= (int) $r['open'] ?><?= (int) ($a['max_open'] ?? 0) ? ' / ' . (int) $a['max_open'] : '' ?></td>
                                <td class="small"><?php $st = $r['stats'] ?? null; ?><?= $st ? (int) $st['resolved'] . ($st['avg_resolution_min'] !== null ? '<div class="muted">μ.ό. ' . e(\App\Tickets\Sla::span((int) $st['avg_resolution_min'])) . '</div>' : '') : '<span class="muted">0</span>' ?></td>
                                <td><button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-agent-<?= $uid ?>"><?= icon('edit', 14) ?></button></td>
                            </tr>
                            <tr id="tks-agent-<?= $uid ?>" hidden class="tks-edit-row">
                                <td colspan="7">
                                    <form method="post" action="<?= url('/settings/tickets/agents/' . $uid) ?>" class="form-grid">
                                        <?= csrf_field() ?>
                                        <div class="field">
                                            <label>Διαθεσιμότητα</label>
                                            <select class="input" name="status">
                                                <?php foreach (Assign::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $a['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="field"><label>Απών έως</label><input class="input" type="datetime-local" name="away_until" value="<?= $a['away_until'] ? e(date('Y-m-d\TH:i', strtotime((string) $a['away_until']))) : '' ?>"></div>
                                        <div class="field">
                                            <label>Αναπληρωτής</label>
                                            <select class="input" name="backup_id">
                                                <option value="">—</option>
                                                <?php foreach ($users as $o): if ((int) $o['id'] === $uid) continue; ?><option value="<?= (int) $o['id'] ?>" <?= (int) ($a['backup_id'] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="field"><label>Όριο ανοιχτών</label><input class="input" type="number" name="max_open" min="0" max="1000" value="<?= (int) ($a['max_open'] ?? 0) ?>"><small class="muted">0 = όριο τμήματος</small></div>
                                        <div class="field span-2"><label>Δεξιότητες</label><input class="input" name="skills" value="<?= e((string) ($a['skills'] ?? '')) ?>" placeholder="π.χ. δίκτυα, erp, αγγλικά (ταιριάζουν με κατηγορία, τύπο, γλώσσα)"></div>
                                        <label class="check span-2"><input type="checkbox" name="handover" value="1"> Όταν γίνει «Απών / Εκτός βάρδιας», τα ανοιχτά του tickets περνούν στον αναπληρωτή (ή μένουν χωρίς υπεύθυνο)</label>
                                        <div class="field span-2">
                                            <label>Βάρδια <small class="muted">(κενό = πάντα σε βάρδια)</small></label>
                                            <div class="tks-shift">
                                                <?php foreach (Hours::DAYS as $d => $dl): $s = $shift[(string) $d] ?? ['', '']; ?>
                                                    <span><b><?= e(mb_substr($dl, 0, 3)) ?></b><input class="input input-sm" type="time" name="shift_from_<?= $d ?>" value="<?= e((string) $s[0]) ?>" aria-label="<?= e($dl) ?> από"><input class="input input-sm" type="time" name="shift_to_<?= $d ?>" value="<?= e((string) $s[1]) ?>" aria-label="<?= e($dl) ?> έως"></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <div class="field span-2"><label>Προσωπική υπογραφή email</label><textarea class="input" name="signature" data-tk-vars rows="3" maxlength="5000"><?= e((string) ($a['signature'] ?? '')) ?></textarea></div>
                                        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

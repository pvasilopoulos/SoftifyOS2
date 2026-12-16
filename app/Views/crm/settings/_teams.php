<?php
/** @var array $teams, $teamMembers, $members */
?>
<div data-panel="teams" hidden>
    <div class="grid grid-3-1">
        <div class="stack">
            <?php foreach ($teams as $team): $tmid = (int) $team['id']; $current = $teamMembers[$tmid] ?? []; ?>
                <div class="card adm-team" style="--c:<?= e($team['color']) ?>">
                    <div class="card-header">
                        <form class="adm-inline" method="post" action="<?= url("/crm/settings/teams/{$tmid}") ?>" data-inline-save>
                            <?= csrf_field() ?>
                            <input type="color" class="adm-color" name="color" value="<?= e($team['color']) ?>" aria-label="Χρώμα ομάδας">
                            <input class="input adm-title-input" name="name" value="<?= e($team['name']) ?>" maxlength="100" required aria-label="Όνομα ομάδας">
                        </form>
                        <div class="adm-head-meta">
                            <span class="avatar-stack">
                                <?php foreach (array_slice($current, 0, 5) as $m): ?><?= avatar($m, 'avatar-sm') ?><?php endforeach; ?>
                                <?php if (count($current) > 5): ?><span class="avatar avatar-sm avatar-more">+<?= count($current) - 5 ?></span><?php endif; ?>
                            </span>
                            <form method="post" action="<?= url("/crm/settings/teams/{$tmid}/delete") ?>">
                                <?= csrf_field() ?>
                                <button class="btn-icon danger" title="Διαγραφή ομάδας" data-confirm="Να διαγραφεί η ομάδα «<?= e($team['name']) ?>»; Τα μέλη της θα χάσουν την ορατότητα ομάδας μεταξύ τους."><?= icon('trash', 15) ?></button>
                            </form>
                        </div>
                    </div>
                    <form method="post" action="<?= url("/crm/settings/teams/{$tmid}/members") ?>" data-team-form>
                        <?= csrf_field() ?>
                        <div class="adm-members">
                            <?php foreach ($members as $m): $uid = (int) $m['id']; $in = isset($current[$uid]); $lead = $in && (int) $current[$uid]['is_lead'] === 1; ?>
                                <div class="adm-member<?= $in ? ' is-in' : '' ?>">
                                    <label class="check adm-member-main">
                                        <input type="checkbox" name="members[]" value="<?= $uid ?>" <?= $in ? 'checked' : '' ?> data-member>
                                        <?= avatar($m, 'avatar-sm') ?>
                                        <span><strong><?= e($m['name']) ?></strong><small><?= e($m['email']) ?></small></span>
                                    </label>
                                    <label class="check small adm-lead" title="Επικεφαλής ομάδας">
                                        <input type="checkbox" name="leads[]" value="<?= $uid ?>" <?= $lead ? 'checked' : '' ?> <?= $in ? '' : 'disabled' ?> data-lead>
                                        <?= icon('star', 13) ?> Επικεφαλής
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <?php if (!$members): ?><p class="muted small">Ο οργανισμός δεν έχει ενεργά μέλη.</p><?php endif; ?>
                        </div>
                        <div class="card-footer adm-footer">
                            <span class="muted small" data-member-count><?= count($current) ?> μέλη</span>
                            <button class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Αποθήκευση μελών</button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
            <?php if (!$teams): ?>
                <div class="card"><div class="empty"><?= icon('users', 32) ?><h3>Δεν υπάρχουν ομάδες</h3><p>Δημιουργήστε ομάδες πωλήσεων για ορατότητα ανά ομάδα και κυκλική ανάθεση leads.</p></div></div>
            <?php endif; ?>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header"><h3>Νέα ομάδα</h3></div>
                <form class="card-body stack" method="post" action="<?= url('/crm/settings/teams') ?>">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label for="team-name">Όνομα <span class="req">*</span></label>
                        <input class="input" id="team-name" name="name" maxlength="100" required placeholder="π.χ. Πωλήσεις Βορείου Ελλάδας">
                    </div>
                    <div class="field">
                        <label for="team-color">Χρώμα</label>
                        <div class="color-field"><input type="color" id="team-color" name="color" value="#6366f1"></div>
                    </div>
                    <button class="btn btn-primary btn-block"><?= icon('plus', 16) ?> Δημιουργία ομάδας</button>
                </form>
            </div>
            <div class="card adm-explain">
                <div class="card-header"><h3><?= icon('eye', 16) ?> Πώς λειτουργούν οι ομάδες</h3></div>
                <div class="card-body">
                    <ul class="adm-steps">
                        <li><span class="badge badge-success">crm.scope.all</span> Βλέπει όλες τις εγγραφές του οργανισμού.</li>
                        <li><span class="badge badge-info">crm.scope.team</span> Βλέπει τις δικές του εγγραφές <strong>και</strong> όσες έχουν υπεύθυνο μέλος οποιασδήποτε ομάδας στην οποία ανήκει.</li>
                        <li><span class="badge badge-muted">χωρίς δικαίωμα</span> Βλέπει μόνο εγγραφές όπου είναι υπεύθυνος (ή ανάθεση/δημιουργός για δραστηριότητες).</li>
                    </ul>
                    <p class="small muted">Εγγραφές χωρίς υπεύθυνο είναι ορατές σε όλους. Ο «Επικεφαλής» είναι ενδεικτικός ρόλος για αναφορές· η ορατότητα ορίζεται από τα δικαιώματα του ρόλου.
                        Οι ομάδες χρησιμοποιούνται επίσης στην <strong>κυκλική ανάθεση</strong> υπευθύνου των αυτοματισμών.</p>
                </div>
            </div>
        </div>
    </div>
</div>

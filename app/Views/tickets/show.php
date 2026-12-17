<?php
/**
 * @var array $t  @var array $messages  @var array $files  @var array $events  @var ?array $company  @var ?array $contact
 * @var array $followers  @var array $history  @var array $children  @var ?array $parent  @var ?array $problem  @var array $links  @var bool $following
 * @var array $customFields  @var array $approvals  @var array $checklist  @var array $checklistTemplates  @var ?array $allowedStatuses
 * @var array $timeEntries  @var ?array $contract  @var array $contracts  @var array $assets  @var ?array $asset  @var ?array $ai
 */
use App\Tickets\Approvals;
use App\Tickets\Links;
use App\Tickets\Lists;
use App\Tickets\Setup;
use App\Tickets\Tickets;

$uid = (int) App\Core\Auth::id();
$tid = (int) $t['tenant_id'];
$members = tenant_members();
$memberName = array_column($members, 'name', 'id');
$canManage = can('tickets.manage');
$canReply = can('tickets.reply');
$mine = !$t['assignee_id'] || App\Tickets\Assignees::has($t, $uid);
$canEditFields = $canManage || ($mine && $canReply);
$canAssign = $canManage || can('tickets.assign');
$closed = in_array($t['status_category'], ['solved', 'closed'], true);
$tracking = Setup::get('time_tracking', $tid);
$lastId = $messages ? (int) end($messages)['id'] : 0;

// Χρονολόγιο: μηνύματα + σημαντικά γεγονότα
$skipEvents = ['created', 'replied'];
$timeline = [];
foreach ($messages as $m) {
    $timeline[] = ['at' => $m['created_at'], 'k' => 'm', 'id' => (int) $m['id'], 'm' => $m];
}
foreach ($events as $ev) {
    if (!in_array($ev['action'], $skipEvents, true)) {
        $timeline[] = ['at' => $ev['created_at'], 'k' => 'e', 'id' => (int) $ev['id'], 'e' => $ev];
    }
}
usort($timeline, static fn ($a, $b) => [$a['at'], $a['k'] === 'e' ? 1 : 0, $a['id']] <=> [$b['at'], $b['k'] === 'e' ? 1 : 0, $b['id']]);

$eventText = static function (array $ev) use ($memberName): string {
    $who = $ev['user_name'] ? e($ev['user_name']) : 'Σύστημα';
    $f = $ev['field'];
    if ($ev['action'] === 'field' && $f) {
        $to = (string) ($ev['to_value'] ?? '');
        return $who . ' άλλαξε <b>' . e($f) . '</b>' . ($ev['from_value'] !== null && $ev['from_value'] !== '' ? ' από «' . e((string) $ev['from_value']) . '»' : '') . ' σε «' . e($to !== '' ? $to : '—') . '»';
    }
    if ($ev['action'] === 'changed' && $f) {
        $label = Tickets::FIELDS[$f][0] ?? ($f === 'assignees' ? 'Υπευθύνους' : $f);
        $to = (string) ($ev['to_value'] ?? '');
        return $who . ' άλλαξε <b>' . e($label) . '</b>' . ($ev['from_value'] !== null && $ev['from_value'] !== '' ? ' από «' . e((string) $ev['from_value']) . '»' : '') . ' σε «' . e($to !== '' ? $to : '—') . '»';
    }
    return $who . ' · ' . e(match ($ev['action']) {
        'auto_assigned'       => 'Αυτόματη ανάθεση σε ' . ($ev['to_value'] ?? ''),
        'merged_into'         => 'Συγχωνεύθηκε στο ' . $ev['to_value'],
        'merged_from'         => 'Συγχωνεύθηκε εδώ το ' . $ev['to_value'],
        'split'               => 'Διαιρέθηκε: νέο ticket ' . $ev['to_value'],
        'linked'              => 'Σύνδεση με ' . $ev['to_value'],
        'mail_failed'         => 'Αποτυχία αποστολής email: ' . $ev['to_value'],
        'mail_bounced'        => 'Το email επιστράφηκε: ' . $ev['to_value'],
        'send_cancelled'      => 'Ακυρώθηκε προγραμματισμένη αποστολή',
        'note_deleted'        => 'Διαγράφηκε σημείωση',
        'attachments_skipped' => 'Δεν αποθηκεύτηκαν συνημμένα: ' . $ev['to_value'],
        'reopened'            => 'Άνοιξε ξανά',
        'sla_breached'        => 'Παραβίαση SLA (' . $ev['to_value'] . ')',
        'sla_warning'         => 'Κίνδυνος παραβίασης SLA (' . $ev['to_value'] . ')',
        'escalated', 'sla_escalated' => 'Κλιμάκωση SLA: ' . $ev['to_value'],
        'sla_policy'          => 'Πολιτική SLA: ' . $ev['to_value'],
        'sla_paused'          => 'Παύση SLA (' . $ev['to_value'] . ')',
        'sla_resumed'         => 'Συνέχιση SLA μετά από ' . \App\Tickets\Sla::span((int) ceil((int) $ev['to_value'] / 60)) . ' εργάσιμου χρόνου',
        'rule'                => 'Αυτοματισμός: ' . $ev['to_value'],
        'rule_error'          => 'Σφάλμα · ' . $ev['to_value'],
        'macro'               => 'Macro: ' . $ev['to_value'],
        'approval_requested'  => 'Αίτημα έγκρισης: ' . $ev['to_value'],
        'approval_approved'   => 'Εγκρίθηκε: ' . $ev['to_value'],
        'approval_rejected'   => 'Απορρίφθηκε: ' . $ev['to_value'],
        'approval_cancelled'  => 'Ακυρώθηκε η έγκριση: ' . $ev['to_value'],
        'checklist_done'      => 'Ολοκλήρωσε το βήμα «' . $ev['to_value'] . '»',
        'checklist_undone'    => 'Άνοιξε ξανά το βήμα «' . $ev['to_value'] . '»',
        'checklist_template'  => 'Checklist από πρότυπο: ' . $ev['to_value'],
        'time_logged'         => 'Κατέγραψε χρόνο ' . $ev['to_value'],
        'time_deleted'        => 'Διέγραψε χρόνο ' . $ev['from_value'],
        'invoiced'            => 'Ο χρόνος τιμολογήθηκε (' . $ev['to_value'] . ')',
        'ai_classified'       => 'Αυτόματη ταξινόμηση SoftiAI: ' . $ev['to_value'],
        'csat_sent'           => 'Στάλθηκε αίτημα αξιολόγησης στον πελάτη',
        'csat'                => 'Ο πελάτης αξιολόγησε την εξυπηρέτηση: ' . $ev['to_value'] . '/5',
        'portal_closed'       => 'Ο πελάτης σημείωσε το αίτημα ως επιλυμένο (πύλη)',
        default               => $ev['action'] . ($ev['to_value'] ? ': ' . $ev['to_value'] : ''),
    });
};
$fieldSelect = static function (string $field, string $list, bool $allowEmpty = false) use ($t, $canEditFields): string {
    return '<select class="input input-sm" data-tk-field="' . e($field) . '"' . ($canEditFields ? '' : ' disabled') . '>' . Lists::options($list, $t[$field], $allowEmpty) . '</select>';
};
$due = !$closed ? ($t['next_response_due'] ?: ($t['resolution_due'] ?: $t['due_at'])) : null;
$replyTo = $t['requester_email'] ?: '';
?>
<div class="tk-show" data-tk-show="<?= (int) $t['id'] ?>" data-tk-channel="<?= e((string) $t['channel']) ?>" data-last="<?= $lastId ?>" data-updated="<?= e((string) $t['updated_at']) ?>">
    <div class="page-header tk-head">
        <div>
            <a class="back-link" href="<?= url('/tickets') ?>"><?= icon('back', 14) ?> Tickets</a>
            <h1>
                <span class="tk-number"><?= e($t['number']) ?></span>
                <?php if ($t['confidential']): ?><span title="Εμπιστευτικό"><?= icon('lock', 16) ?></span><?php endif; ?>
                <span data-tk-subject><?= e($t['subject']) ?></span>
                <?php if ($canEditFields): ?><button type="button" class="btn-icon" data-tk-edit-subject title="Αλλαγή θέματος" aria-label="Αλλαγή θέματος"><?= icon('edit', 14) ?></button><?php endif; ?>
            </h1>
            <p class="subtitle">
                <?= Lists::badge('statuses', $t['status_id']) ?> <?= Lists::badge('priorities', $t['priority_id']) ?>
                · <?= e(Lists::CHANNELS[$t['channel']][0] ?? $t['channel']) ?> · άνοιξε <?= e(format_date($t['created_at'])) ?>
                <?php if ($t['merged_into_id']): ?> · <b>Συγχωνευμένο</b><?php endif; ?>
            </p>
        </div>
        <div class="actions">
            <div class="tk-presence" data-tk-presence aria-live="polite"></div>
            <button type="button" class="btn btn-ghost" data-tk-follow="<?= $following ? '1' : '0' ?>"><?= icon($following ? 'bell-off' : 'bell', 16) ?> <span><?= $following ? 'Δεν ακολουθώ' : 'Ακολουθώ' ?></span></button>
            <?php if (!$t['assignee_id'] && $canReply): ?>
                <button type="button" class="btn btn-ghost" data-tk-take data-uid="<?= $uid ?>"><?= icon('user-check', 16) ?> Ανάληψη</button>
            <?php endif; ?>
            <div class="dropdown" data-dropdown>
                <button type="button" class="btn btn-ghost btn-icon-only" data-dropdown-toggle aria-label="Περισσότερα"><?= icon('more', 16) ?></button>
                <div class="dropdown-menu dropdown-menu-right">
                    <?php if (can('tickets.create')): ?><a href="<?= e(url('/tickets/create', ['parent_id' => $t['id'], 'company_id' => $t['company_id'], 'contact_id' => $t['contact_id']])) ?>"><?= icon('plus', 14) ?> Νέο θυγατρικό ticket</a><?php endif; ?>
                    <?php if ($canReply): ?><button type="button" data-tk-link-open><?= icon('link', 14) ?> Σύνδεση με ticket</button><?php endif; ?>
                    <?php if ($canManage): ?>
                        <button type="button" data-tk-merge-open><?= icon('layers', 14) ?> Συγχώνευση σε άλλο…</button>
                        <form method="post" action="<?= url('/tickets/' . (int) $t['id'] . '/delete') ?>" data-confirm="Να διαγραφεί το ticket <?= e($t['number']) ?>;"><?= csrf_field() ?><button class="danger"><?= icon('trash', 14) ?> Διαγραφή</button></form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="tk-pane-switch segmented" role="tablist" aria-label="Προβολή ticket" data-tk-panes>
        <button type="button" role="tab" class="active" aria-selected="true" data-tk-pane="main"><?= icon('message', 15) ?> Συνομιλία</button>
        <button type="button" role="tab" aria-selected="false" data-tk-pane="side"><?= icon('info', 15) ?> Στοιχεία</button>
    </div>

    <div class="tk-show-grid" data-tk-grid>
        <div class="tk-main">
            <?php if ($parent || $problem): ?>
                <div class="tk-relation-note card">
                    <?php if ($parent): ?><span><?= icon('layers', 14) ?> Θυγατρικό του <a href="<?= url('/tickets/' . (int) $parent['id']) ?>"><?= e($parent['number'] . ' · ' . $parent['subject']) ?></a></span><?php endif; ?>
                    <?php if ($problem): ?><span><?= icon('alert', 14) ?> Βλάβη του προβλήματος <a href="<?= url('/tickets/' . (int) $problem['id']) ?>"><?= e($problem['number'] . ' · ' . $problem['subject']) ?></a></span><?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="tk-thread" data-tk-thread>
                <?php foreach ($timeline as $it): ?>
                    <?php if ($it['k'] === 'e'): ?>
                        <div class="tk-event"><?= icon('activity', 12) ?> <span><?= $eventText($it['e']) ?></span> <time class="muted" title="<?= e(format_date($it['e']['created_at'])) ?>"><?= e(time_ago($it['e']['created_at'])) ?></time></div>
                        <?php continue; ?>
                    <?php endif; ?>
                    <?php
                    $m = $it['m'];
                    $kind = $m['kind'];
                    // Μήνυμα πελάτη που πέρασε ένας agent: δείχνει τον πελάτη και σημειώνει ποιος το καταχώρισε
                    $author = $kind === 'customer'
                        ? ($m['from_name'] ?: ($m['from_email'] ?: ($t['requester_name'] ?: ($m['user_name'] ?: 'Πελάτης'))))
                        : ($m['user_name'] ?: ($m['from_name'] ?: ($m['from_email'] ?: ($kind === 'system' ? 'Σύστημα' : 'Πελάτης'))));
                    $enteredBy = $kind === 'customer' && $m['user_name'] && $m['user_name'] !== $author ? $m['user_name'] : null;
                    $mf = $files[(int) $m['id']] ?? [];
                    $kindLabel = ['reply' => 'Απάντηση', 'note' => 'Εσωτερική σημείωση', 'customer' => 'Πελάτης', 'forward' => 'Προώθηση', 'system' => 'Αυτόματο μήνυμα'][$kind] ?? $kind;
                    ?>
                    <article class="tk-msg tk-msg-<?= e($kind) ?>" id="m<?= (int) $m['id'] ?>" data-msg="<?= (int) $m['id'] ?>">
                        <header>
                            <?= avatar(['name' => $author]) ?>
                            <div class="tk-msg-who">
                                <b><?= e($author) ?></b>
                                <?php if ($kind === 'customer' && $m['from_email'] && $m['from_email'] !== $author): ?><span class="muted small">&lt;<?= e($m['from_email']) ?>&gt;</span><?php endif; ?>
                                <span class="tk-kind"><?= e($kindLabel) ?></span>
                                <?php if ($enteredBy): ?><span class="muted small">· καταχώριση: <?= e($enteredBy) ?></span><?php endif; ?>
                                <?php if ($m['to_list'] && in_array($kind, ['reply', 'forward', 'system'], true)): ?>
                                    <div class="muted small">Προς: <?= e($m['to_list']) ?><?= $m['cc_list'] ? ' · Κοιν.: ' . e($m['cc_list']) : '' ?><?= $m['bcc_list'] ? ' · Κρυφή κοιν.: ' . e($m['bcc_list']) : '' ?></div>
                                <?php elseif ($kind === 'customer' && $m['cc_list']): ?>
                                    <div class="muted small">Κοιν.: <?= e($m['cc_list']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="tk-msg-side">
                                <?php if ($m['time_spent_min']): ?><span class="tk-pill" title="Χρόνος εργασίας"><?= icon('clock', 11) ?> <?= (int) $m['time_spent_min'] ?>′</span><?php endif; ?>
                                <?php if ($m['mail_status'] === 'failed'): ?>
                                    <span class="tk-pill tk-pill-bad" title="<?= e((string) $m['mail_error']) ?>"><?= icon('alert', 11) ?> Δεν στάλθηκε</span>
                                    <?php if ($canReply): ?><button type="button" class="btn btn-ghost btn-sm" data-tk-resend="<?= (int) $m['id'] ?>"><?= icon('refresh', 12) ?> Ξανά</button><?php endif; ?>
                                <?php elseif ($m['mail_status'] === 'scheduled'): ?>
                                    <span class="tk-pill" title="Προγραμματισμένη αποστολή"><?= icon('clock', 11) ?> <?= e(format_date($m['scheduled_at'])) ?></span>
                                    <?php if ($canReply): ?>
                                        <button type="button" class="btn btn-ghost btn-sm" data-tk-resend="<?= (int) $m['id'] ?>"><?= icon('send', 12) ?> Τώρα</button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-tk-resend="<?= (int) $m['id'] ?>" data-cancel="1"><?= icon('x', 12) ?></button>
                                    <?php endif; ?>
                                <?php elseif ($m['mail_status'] === 'sent'): ?>
                                    <span class="tk-pill tk-pill-ok" title="Στάλθηκε <?= e(format_date($m['sent_at'])) ?>"><?= icon('check', 11) ?> Email</span>
                                <?php elseif ($m['via'] === 'email'): ?>
                                    <span class="tk-pill" title="Ήρθε με email"><?= icon('mail', 11) ?></span>
                                <?php endif; ?>
                                <time class="muted small" title="<?= e(format_date($m['created_at'])) ?>"><?= e(format_date($m['created_at'])) ?></time>
                                <?php if ($kind !== 'system'): ?>
                                    <div class="dropdown" data-dropdown>
                                        <button type="button" class="btn-icon" data-dropdown-toggle aria-label="Ενέργειες μηνύματος"><?= icon('more', 14) ?></button>
                                        <div class="dropdown-menu dropdown-menu-right">
                                            <?php if ($canReply): ?><button type="button" data-tk-quote="<?= (int) $m['id'] ?>"><?= icon('reply', 14) ?> Παράθεση στην απάντηση</button><?php endif; ?>
                                            <?php if ($kind === 'note' && ((int) $m['user_id'] === $uid || $canManage)): ?>
                                                <button type="button" data-tk-note-edit="<?= (int) $m['id'] ?>"><?= icon('edit', 14) ?> Διόρθωση</button>
                                                <button type="button" class="danger" data-tk-note-delete="<?= (int) $m['id'] ?>"><?= icon('trash', 14) ?> Διαγραφή</button>
                                            <?php endif; ?>
                                            <?php if ($canManage && $kind === 'customer'): ?><button type="button" data-tk-split="<?= (int) $m['id'] ?>"><?= icon('swap', 14) ?> Νέο ticket από αυτό</button><?php endif; ?>
                                            <?php if ($kind === 'customer' && !empty($m['headers'])): ?><button type="button" data-tk-headers="<?= (int) $m['id'] ?>"><?= icon('code', 14) ?> Headers email</button><?php endif; ?>
                                            <a href="#m<?= (int) $m['id'] ?>" data-tk-copy-link><?= icon('link', 14) ?> Σύνδεσμος</a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </header>
                        <?php
                        // Το παλιό κείμενο (quoted) των email εμφανίζεται συμπτυγμένο
                        [$bodyMain, $bodyQuoted] = $kind === 'customer' && $m['via'] === 'email' ? \App\Tickets\Inbound::splitQuoted((string) $m['body_html']) : [$m['body_html'], null];
                        ?>
                        <div class="tk-msg-body" data-tk-body><?= $bodyMain ?><?php if ($bodyQuoted !== null): ?><details class="tk-quoted"><summary title="Προηγούμενο κείμενο"><span aria-hidden="true">•••</span> <span class="small">Προηγούμενο κείμενο</span></summary><div class="tk-quoted-body"><?= $bodyQuoted ?></div></details><?php endif; ?></div>
                        <?php if ($m['edited_at']): ?><div class="muted small tk-edited">διορθώθηκε <?= e(time_ago($m['edited_at'])) ?></div><?php endif; ?>
                        <?php $att = array_filter($mf, static fn ($f) => !$f['inline_cid']); ?>
                        <?php if ($att): ?>
                            <ul class="tk-attachments">
                                <?php foreach ($att as $f): ?>
                                    <li>
                                        <a href="<?= url('/tickets/files/' . (int) $f['id']) ?>" title="Λήψη">
                                            <?= icon(str_starts_with((string) $f['mime'], 'image/') ? 'image' : 'file', 14) ?> <span><?= e($f['name']) ?></span> <small class="muted"><?= e(format_bytes((int) $f['size'])) ?></small>
                                        </a>
                                        <?php if (preg_match('#^(image/(png|jpe?g|gif|webp)|application/pdf)$#', (string) $f['mime'])): ?>
                                            <a class="btn-icon" href="<?= url('/tickets/files/' . (int) $f['id'] . '?inline=1') ?>" target="_blank" rel="noopener" title="Προβολή" aria-label="Προβολή"><?= icon('eye', 13) ?></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="tk-new-banner" data-tk-new hidden>
                <span data-tk-new-text></span> <button type="button" class="btn btn-sm btn-primary" data-tk-reload><?= icon('refresh', 13) ?> Ανανέωση</button>
            </div>

            <?php if ($canReply && !$t['merged_into_id']): ?>
                <form class="card tk-composer" data-tk-composer action="<?= url('/tickets/' . (int) $t['id'] . '/reply') ?>" enctype="multipart/form-data">
                    <div class="tk-composer-tabs segmented" role="tablist">
                        <button type="button" class="active" data-tk-kind="reply" <?= $replyTo ? '' : 'data-noemail="1"' ?>><?= icon('reply', 14) ?> Απάντηση</button>
                        <button type="button" data-tk-kind="note"><?= icon('note', 14) ?> Εσωτερική σημείωση</button>
                        <button type="button" data-tk-kind="forward"><?= icon('forward', 14) ?> Προώθηση</button>
                    </div>
                    <input type="hidden" name="kind" value="reply">
                    <div class="tk-addr" data-tk-addr>
                        <label><span>Προς</span><input class="input input-sm" name="to" value="<?= e($replyTo) ?>" data-default="<?= e($replyTo) ?>" placeholder="email@…" autocomplete="off"></label>
                        <label data-tk-cc-row <?= $t['cc_emails'] ? '' : 'hidden' ?>><span>Κοιν.</span><input class="input input-sm" name="cc" value="<?= e((string) $t['cc_emails']) ?>" data-default="<?= e((string) $t['cc_emails']) ?>" autocomplete="off"></label>
                        <label data-tk-bcc-row hidden><span>Κρυφή</span><input class="input input-sm" name="bcc" autocomplete="off"></label>
                        <div class="tk-addr-toggles">
                            <button type="button" class="btn-link small" data-tk-show-row="cc">Κοιν.</button>
                            <button type="button" class="btn-link small" data-tk-show-row="bcc">Κρυφή κοιν.</button>
                        </div>
                    </div>
                    <div class="tk-note-hint" data-tk-note-hint hidden><?= icon('eye-off', 13) ?> Οι σημειώσεις φαίνονται μόνο στην ομάδα. Γράψτε @όνομα για να ειδοποιήσετε συνάδελφο.</div>
                    <?= partial('tickets/_editor', ['name' => 'body', 'value' => '', 'placeholder' => 'Γράψτε την απάντηση…']) ?>
                    <ul class="tk-file-list" data-tk-file-list></ul>
                    <div class="tk-composer-foot">
                        <label class="btn btn-ghost btn-sm"><?= icon('paperclip', 14) ?> Αρχεία <input type="file" name="files[]" multiple hidden data-tk-files></label>
                        <?php $macroList = \App\Tickets\Macros::forTicket($t, $uid); if ($macroList): ?>
                            <select class="input input-sm tk-macro-select" data-tk-macro aria-label="Εφαρμογή macro">
                                <option value="">Macro…</option>
                                <?php foreach ($macroList as $mc): ?><option value="<?= (int) $mc['id'] ?>" title="<?= e(mb_substr((string) $mc['body'], 0, 200)) ?>"><?= e($mc['name']) ?><?= $mc['actions'] && $mc['actions'] !== '[]' ? ' ⚡' : '' ?></option><?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <details class="tk-ai-draft" data-tk-kb>
                            <summary class="btn btn-ghost btn-sm" title="Σύνδεσμος σε άρθρο της γνωσιακής βάσης"><?= icon('book', 14) ?> Άρθρο</summary>
                            <div class="tk-ai-pop">
                                <input class="input input-sm" type="search" data-tk-kb-q placeholder="Αναζήτηση άρθρου…" aria-label="Αναζήτηση άρθρου γνωσιακής βάσης">
                                <div class="tk-kb-list" data-tk-kb-list></div>
                            </div>
                        </details>
                        <?php if ($ai !== null): ?>
                            <details class="tk-ai-draft" data-tk-ai-draft>
                                <summary class="btn btn-ghost btn-sm" title="Πρόταση απάντησης από το SoftiAI"><?= icon('sparkles', 14) ?> Πρόταση</summary>
                                <div class="tk-ai-pop">
                                    <b class="small">Πρόταση απάντησης</b>
                                    <textarea class="input input-sm" rows="2" maxlength="1000" data-tk-ai-instruction placeholder="Τι θέλετε να πείτε; (προαιρετικό, π.χ. «ζήτα στιγμιότυπο οθόνης»)" aria-label="Οδηγία για την πρόταση"></textarea>
                                    <div class="tk-ai-pop-row">
                                        <select class="input input-sm" data-tk-ai-tone aria-label="Ύφος">
                                            <?php foreach (\App\Tickets\Ai::TONES as $k => $l): ?><option value="<?= e($k) ?>" <?= Setup::get('ai_reply_tone', $tid) === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                                        </select>
                                        <button type="button" class="btn btn-sm btn-primary" data-tk-ai-draft-go><?= icon('sparkles', 13) ?> Σύνταξη</button>
                                    </div>
                                    <div class="muted small" data-tk-ai-draft-info hidden></div>
                                </div>
                            </details>
                        <?php endif; ?>
                        <?php if ($tracking !== 'off'): ?>
                            <label class="tk-time"><?= icon('clock', 14) ?> <input class="input input-sm" type="number" name="time_spent" min="0" max="1440" step="<?= max(1, (int) Setup::get('time_unit', $tid)) ?>" placeholder="λεπτά" aria-label="Χρόνος εργασίας σε λεπτά"<?= $tracking === 'required' ? ' data-required="1"' : '' ?>></label>
                            <input type="hidden" name="billable" value="0">
                            <label class="check small tk-billable" title="<?= $t['contract_id'] ? 'Ο χρόνος πάει στην τράπεζα ωρών του συμβολαίου (ό,τι περισσεύει χρεώνεται)' : 'Ο χρόνος θα εμφανιστεί στον χρόνο προς τιμολόγηση' ?>"><input type="checkbox" name="billable" value="1" <?= $t['contract_id'] || Setup::get('billable_default', $tid) === '1' ? 'checked' : '' ?>> <?= $t['contract_id'] ? 'Συμβόλαιο' : 'Χρεώσιμο' ?></label>
                        <?php endif; ?>
                        <details class="tk-schedule" data-tk-schedule>
                            <summary class="btn btn-ghost btn-sm" title="Προγραμματισμένη αποστολή"><?= icon('calendar', 14) ?></summary>
                            <input class="input input-sm" type="datetime-local" name="scheduled_at" aria-label="Αποστολή στις">
                        </details>
                        <span class="spacer"></span>
                        <select class="input input-sm" name="status_id" aria-label="Κατάσταση μετά την αποστολή" title="Κατάσταση μετά την αποστολή">
                            <option value="">Κατάσταση: αυτόματα</option>
                            <?= str_replace('<option value="">—</option>', '', Lists::options('statuses', null, false)) ?>
                        </select>
                        <button type="button" class="btn btn-ghost btn-sm" data-tk-preview title="Προεπισκόπηση του email όπως θα το λάβει ο παραλήπτης"><?= icon('eye', 14) ?> Προεπισκόπηση</button>
                        <span class="tk-send-group">
                            <button class="btn btn-primary" data-tk-send><?= icon('send', 15) ?> <span data-tk-send-label>Αποστολή</span></button>
                            <?php $solvedId = Lists::statusFor('solved'); $pendingId = Lists::statusFor('pending'); if ($solvedId || $pendingId): ?>
                                <span class="dropdown" data-dropdown>
                                    <button type="button" class="btn btn-primary tk-send-more" data-dropdown-toggle aria-label="Αποστολή και αλλαγή κατάστασης" data-tk-send-more><?= icon('chevron', 14) ?></button>
                                    <div class="dropdown-menu dropdown-menu-up">
                                        <?php if ($solvedId): ?><button type="button" data-tk-send-as="<?= (int) $solvedId ?>"><?= icon('check', 14) ?> Αποστολή και επίλυση</button><?php endif; ?>
                                        <?php if ($pendingId): ?><button type="button" data-tk-send-as="<?= (int) $pendingId ?>"><?= icon('clock', 14) ?> Αποστολή και αναμονή πελάτη</button><?php endif; ?>
                                    </div>
                                </span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="tk-collision" data-tk-collision hidden></div>
                </form>
            <?php endif; ?>
        </div>

        <aside class="tk-side">
            <section class="card tk-props">
                <div class="card-body form-grid form-grid-1 tk-props-grid">
                    <label>Κατάσταση <?= $allowedStatuses === null ? $fieldSelect('status_id', 'statuses')
                        : preg_replace_callback('/<option value="(\d+)"/', static fn ($m) => $m[0] . (in_array((int) $m[1], $allowedStatuses, true) ? '' : ' disabled'), $fieldSelect('status_id', 'statuses')) ?></label>
                    <label>Προτεραιότητα <?= $fieldSelect('priority_id', 'priorities') ?></label>
                    <div class="tk-prop-asg"><span>Υπεύθυνοι</span>
                        <?= partial('tickets/_assignees', ['mode' => 'live', 'url' => '/tickets/' . (int) $t['id'] . '/assignees', 'selected' => App\Tickets\Assignees::ids((int) $t['id']) ?: array_filter([(int) $t['assignee_id']]),
                            'primary' => $t['assignee_id'] ? (int) $t['assignee_id'] : null, 'editable' => $canAssign || $canReply, 'selfOnly' => !$canAssign]) ?>
                    </div>
                    <label>Τμήμα
                        <select class="input input-sm" data-tk-field="department_id"<?= $canAssign ? '' : ' disabled' ?>><?= Lists::options('departments', $t['department_id'], true, '— Χωρίς τμήμα —') ?></select>
                    </label>
                    <label>Τύπος <?= $fieldSelect('type_id', 'types') ?></label>
                    <label>Κατηγορία <?= $fieldSelect('category_id', 'categories', true) ?></label>
                    <?php if ($closed || $t['resolution_id']): ?>
                        <label>Αιτία επίλυσης <?= $fieldSelect('resolution_id', 'resolutions', true) ?></label>
                    <?php endif; ?>
                    <label>Προθεσμία
                        <input class="input input-sm" type="datetime-local" data-tk-field="due_at" value="<?= $t['due_at'] ? e(date('Y-m-d\TH:i', strtotime((string) $t['due_at']))) : '' ?>"<?= $canEditFields ? '' : ' disabled' ?>>
                    </label>
                    <?php if (can('tickets.confidential')): ?>
                        <label class="check"><input type="checkbox" data-tk-field="confidential" value="1" <?= $t['confidential'] ? 'checked' : '' ?>> <?= icon('lock', 12) ?> Εμπιστευτικό</label>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($customFields): ?>
                <section class="card" data-tk-cf-card>
                    <div class="card-body">
                        <h4><?= icon('columns', 14) ?> Πρόσθετα στοιχεία</h4>
                        <?= partial('tickets/_custom_fields', ['rows' => $customFields, 'mode' => 'show', 'disabled' => !$canEditFields]) ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($t['channel'] !== 'internal'): ?><?= partial('tickets/_email_templates', ['t' => $t, 'canManage' => $canManage]) ?><?php endif; ?>

            <?php if ($ai !== null): ?><?= partial('tickets/_ai', ['t' => $t, 'ai' => $ai, 'canEditFields' => $canEditFields]) ?><?php endif; ?>

            <?= partial('tickets/_time', ['t' => $t, 'entries' => $timeEntries, 'contract' => $contract, 'contracts' => $contracts, 'assets' => $assets, 'asset' => $asset, 'uid' => $uid, 'canReply' => $canReply, 'canManage' => $canManage, 'tracking' => $tracking]) ?>

            <?= partial('tickets/_work', ['t' => $t, 'approvals' => $approvals, 'checklist' => $checklist, 'templates' => $checklistTemplates, 'members' => $members, 'uid' => $uid, 'canReply' => $canReply, 'canManage' => $canManage]) ?>

            <?php if ($due || $t['first_response_due'] || $t['sla_breached']): ?>
                <section class="card tk-sla<?= $t['sla_breached'] ? ' is-breached' : '' ?>">
                    <div class="card-body">
                        <h4><?= icon('clock', 14) ?> Χρόνοι</h4>
                        <?php if ($t['first_response_due']): ?>
                            <div class="tk-sla-row"><span>Πρώτη απάντηση</span><b><?= $t['first_responded_at'] ? icon('check', 12) . ' ' . e(format_date($t['first_responded_at'])) : '<span data-tk-countdown="' . e((string) strtotime((string) $t['first_response_due'])) . '">' . e(format_date($t['first_response_due'])) . '</span>' ?></b></div>
                        <?php endif; ?>
                        <?php if ($t['next_response_due'] && $t['first_responded_at']): ?>
                            <div class="tk-sla-row"><span>Επόμενη απάντηση</span><b><span data-tk-countdown="<?= e((string) strtotime((string) $t['next_response_due'])) ?>"><?= e(format_date($t['next_response_due'])) ?></span></b></div>
                        <?php endif; ?>
                        <?php if ($t['resolution_due']): ?>
                            <div class="tk-sla-row"><span>Επίλυση</span><b><?= $t['resolved_at'] ? icon('check', 12) . ' ' . e(format_date($t['resolved_at'])) : '<span data-tk-countdown="' . e((string) strtotime((string) $t['resolution_due'])) . '">' . e(format_date($t['resolution_due'])) . '</span>' ?></b></div>
                        <?php endif; ?>
                        <?php if ($t['sla_paused_at']): ?><div class="muted small"><?= icon('clock', 11) ?> Το SLA είναι σε παύση από <?= e(format_date($t['sla_paused_at'])) ?></div><?php endif; ?>
                        <?php if ($t['sla_breached']): ?><div class="tk-late small"><?= icon('alert', 12) ?> Παραβιάστηκε το SLA</div><?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card tk-customer">
                <div class="card-body">
                    <h4><?= icon('building', 14) ?> Πελάτης</h4>
                    <?php if ($company): ?>
                        <div><a href="<?= url('/crm/companies/' . (int) $company['id']) ?>"><b><?= e($company['name']) ?></b></a></div>
                        <div class="muted small"><?= e(implode(' · ', array_filter([$company['vat_number'] ? 'ΑΦΜ ' . $company['vat_number'] : null, $company['phone'], $company['email']]))) ?></div>
                    <?php endif; ?>
                    <?php if ($contact): ?>
                        <div class="tk-contact"><?= icon('user', 13) ?> <a href="<?= url('/crm/contacts/' . (int) $contact['id']) ?>"><?= e($contact['name']) ?></a><?= $contact['job_title'] ? ' <span class="muted small">· ' . e($contact['job_title']) . '</span>' : '' ?></div>
                        <div class="muted small"><?= e(implode(' · ', array_filter([$contact['email'], $contact['mobile'] ?: $contact['phone']]))) ?></div>
                    <?php elseif ($t['requester_email'] || $t['requester_name']): ?>
                        <div class="tk-contact"><?= icon('mail', 13) ?> <?= e(trim(($t['requester_name'] ?? '') . ' <' . ($t['requester_email'] ?? '') . '>', ' <>')) ?></div>
                    <?php endif; ?>
                    <?php if (!$company && !$contact && !$t['requester_email']): ?><p class="muted small">Δεν έχει οριστεί πελάτης.</p><?php endif; ?>
                    <?php if ($canEditFields): ?>
                        <details class="tk-change-customer">
                            <summary class="btn-link small">Αλλαγή πελάτη / επαφής</summary>
                            <div class="stack-sm">
                                <?= lookup_field('tk_company', 'companies', $company['id'] ?? null, $company['name'] ?? null, ['id' => 'tk-company-pick', 'placeholder' => 'Πελάτης…']) ?>
                                <?= lookup_field('tk_contact', 'contacts', $contact['id'] ?? null, $contact['name'] ?? null, ['id' => 'tk-contact-pick', 'placeholder' => 'Επαφή…', 'filter' => ['company_id' => '#tk-company-pick']]) ?>
                                <button type="button" class="btn btn-sm btn-ghost" data-tk-save-customer>Αποθήκευση</button>
                            </div>
                        </details>
                    <?php endif; ?>
                    <?php if ($history): ?>
                        <h5 class="tk-sub">Άλλα tickets</h5>
                        <ul class="tk-mini-list">
                            <?php foreach ($history as $h): ?>
                                <li><a href="<?= url('/tickets/' . (int) $h['id']) ?>"><span class="tk-number"><?= e($h['number']) ?></span> <?= e($h['subject']) ?></a> <?= Lists::badge('statuses', $h['status_id']) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($children || $links): ?>
                <section class="card">
                    <div class="card-body">
                        <h4><?= icon('link', 14) ?> Σχετικά tickets</h4>
                        <ul class="tk-mini-list">
                            <?php foreach ($children as $c): ?>
                                <li><a href="<?= url('/tickets/' . (int) $c['id']) ?>"><span class="tk-number"><?= e($c['number']) ?></span> <?= e($c['subject']) ?></a> <span class="muted small"><?= (int) $c['parent_id'] === (int) $t['id'] ? 'θυγατρικό' : 'βλάβη' ?></span> <?= Lists::badge('statuses', $c['status_id']) ?></li>
                            <?php endforeach; ?>
                            <?php foreach ($links as $l): ?>
                                <li>
                                    <a href="<?= url('/tickets/' . (int) $l['id']) ?>"><span class="tk-number"><?= e($l['number']) ?></span> <?= e($l['subject']) ?></a>
                                    <span class="muted small"><?= e(mb_strtolower(Links::KINDS[$l['kind']] ?? $l['kind'])) ?></span>
                                    <?php if ($canReply): ?><button type="button" class="btn-icon" data-tk-unlink="<?= e($l['number']) ?>" title="Αφαίρεση σύνδεσης" aria-label="Αφαίρεση σύνδεσης"><?= icon('x', 11) ?></button><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card">
                <div class="card-body">
                    <h4><?= icon('eye', 14) ?> Ακόλουθοι</h4>
                    <div class="tk-followers">
                        <?php foreach ($followers as $fl): ?>
                            <span class="tk-chip"><?= e($fl['name']) ?><?php if ($canAssign || (int) $fl['id'] === $uid): ?> <button type="button" data-tk-unfollow="<?= (int) $fl['id'] ?>" aria-label="Αφαίρεση <?= e($fl['name']) ?>"><?= icon('x', 10) ?></button><?php endif; ?></span>
                        <?php endforeach; ?>
                        <?php if (!$followers): ?><span class="muted small">Κανείς</span><?php endif; ?>
                    </div>
                    <?php if ($canAssign): ?>
                        <select class="input input-sm" data-tk-add-follower aria-label="Προσθήκη ακολούθου">
                            <option value="">+ Προσθήκη ακολούθου</option>
                            <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
            </section>

            <section class="card tk-stats">
                <div class="card-body small">
                    <div><span class="muted">Απαντήσεις</span> <b><?= (int) $t['replies'] ?></b></div>
                    <div><span class="muted">Χρόνος εργασίας</span> <b><?= intdiv((int) $t['time_spent_min'], 60) ?>ω <?= (int) $t['time_spent_min'] % 60 ?>′</b></div>
                    <?php if ($t['first_responded_at']): ?><div><span class="muted">Πρώτη απάντηση</span> <b><?= e(format_date($t['first_responded_at'])) ?></b></div><?php endif; ?>
                    <?php if ($t['resolved_at']): ?><div><span class="muted">Επιλύθηκε</span> <b><?= e(format_date($t['resolved_at'])) ?></b></div><?php endif; ?>
                    <?php if ($t['reopened']): ?><div><span class="muted">Ξανάνοιξε</span> <b><?= (int) $t['reopened'] ?>×</b></div><?php endif; ?>
                    <?php if ($t['csat_score'] !== null): ?><div><span class="muted">Αξιολόγηση</span> <b class="tk-csat is-<?= (int) $t['csat_score'] >= 4 ? 'good' : ((int) $t['csat_score'] === 3 ? 'mid' : 'bad') ?>"><?= (int) $t['csat_score'] ?>/5</b></div>
                        <?php if ($t['csat_comment']): ?><blockquote class="tk-csat-comment">«<?= e((string) $t['csat_comment']) ?>»</blockquote><?php endif; ?><?php endif; ?>
                </div>
            </section>
        </aside>
    </div>
</div>

<div class="modal" id="tk-pick-modal" hidden>
    <form class="modal-box" data-tk-pick-form>
        <h3 data-tk-pick-title>Επιλογή ticket</h3>
        <p class="muted small" data-tk-pick-hint></p>
        <input type="hidden" id="tk-exclude" value="<?= (int) $t['id'] ?>">
        <div class="lookup" data-lookup="<?= e(url('/tickets/lookup')) ?>" data-lookup-filter="<?= e(json_encode(['exclude' => '#tk-exclude'])) ?>">
            <input type="hidden" data-lookup-value data-tk-pick-id>
            <input type="text" class="input" autocomplete="off" placeholder="Αριθμός ή θέμα…" data-lookup-input>
            <button type="button" class="lookup-clear" data-lookup-clear hidden><?= icon('x', 14) ?></button>
            <div class="lookup-menu" data-lookup-menu hidden></div>
        </div>
        <select class="input" data-tk-link-kind hidden>
            <?php foreach (Links::KINDS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-tk-pick-cancel>Άκυρο</button>
            <button class="btn btn-primary" data-tk-pick-ok>OK</button>
        </div>
    </form>
</div>
<script type="application/json" data-tk-members><?= json_encode(array_map(static fn ($m) => ['id' => (int) $m['id'], 'name' => $m['name']], $members), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

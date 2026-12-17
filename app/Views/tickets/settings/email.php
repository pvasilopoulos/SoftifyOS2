<?php
/**
 * @var array $boxes  @var array $senders  @var array $values  @var array $recent  @var bool $msConfigured  @var bool $fake  @var string $section
 */
use App\Tickets\Lists;
use App\Tickets\Mailboxes;

$v = static fn (string $k) => (string) old($k, $values[$k] ?? '');
$sw = static fn (string $k, string $label, string $help = '') => '<label class="tks-row"><span class="tks-row-text"><b>' . e($label) . '</b>' . ($help ? '<small>' . e($help) . '</small>' : '') . '</span>'
    . '<span class="switch"><input type="checkbox" name="' . e($k) . '" value="1" ' . ($v($k) === '1' ? 'checked' : '') . '><i></i></span></label>';
$results = ['imported' => ['Νέο ticket', '#10b981'], 'appended' => ['Απάντηση σε ticket', '#3b82f6'], 'duplicate' => ['Διπλό', '#94a3b8'], 'blocked' => ['Αποκλεισμένος', '#ef4444'],
    'auto' => ['Αυτόματο email', '#94a3b8'], 'loop' => ['Βρόχος', '#f59e0b'], 'limit' => ['Όριο αποστολέα', '#f59e0b'], 'rejected' => ['Απορρίφθηκε', '#ef4444'], 'error' => ['Σφάλμα', '#ef4444']];
$boxForm = static function (?array $b): string {
    $id = (int) ($b['id'] ?? 0);
    $val = static fn (string $k, string $def = '') => e((string) old($k, $b[$k] ?? $def));
    $prov = (string) old('provider', $b['provider'] ?? 'graph');
    ob_start(); ?>
    <form method="post" action="<?= url('/settings/tickets/email/mailboxes' . ($id ? '/' . $id : '')) ?>" class="form-grid" data-tks-mailbox-form autocomplete="off">
        <?= csrf_field() ?>
        <div class="field"><label>Διεύθυνση <span class="req">*</span></label><input class="input<?= invalid('address') ?>" type="email" name="address" value="<?= $val('address') ?>" required placeholder="support@εταιρεία.gr"><?= field_error('address') ?></div>
        <div class="field"><label>Όνομα αποστολέα</label><input class="input" name="name" value="<?= $val('name') ?>" placeholder="Υποστήριξη"></div>
        <div class="field"><label>Τμήμα</label><select class="input" name="department_id"><?= Lists::options('departments', old('department_id', $b['department_id'] ?? null), true, '— Προεπιλεγμένο —') ?></select></div>
        <div class="field">
            <label>Τρόπος σύνδεσης</label>
            <select class="input" name="provider" data-tks-provider>
                <?php foreach (Mailboxes::PROVIDERS as $k => $l): ?><option value="<?= e($k) ?>" <?= $prov === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="span-2 tks-imap" data-tks-imap <?= $prov === 'imap' ? '' : 'hidden' ?>>
            <div class="form-grid">
                <div class="field"><label>IMAP διακομιστής</label><input class="input<?= invalid('imap_host') ?>" name="imap_host" value="<?= $val('imap_host') ?>" placeholder="imap.example.com"><?= field_error('imap_host') ?></div>
                <div class="field"><label>Θύρα / ασφάλεια</label><span class="tks-inline"><input class="input" type="number" name="imap_port" value="<?= $val('imap_port', '993') ?>"><select class="input" name="imap_secure"><?php foreach (Mailboxes::SECURE as $k => $l): ?><option value="<?= e($k) ?>" <?= ($b['imap_secure'] ?? 'ssl') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></span></div>
                <div class="field"><label>Χρήστης</label><input class="input" name="imap_user" value="<?= $val('imap_user') ?>" autocomplete="off"></div>
                <div class="field"><label>Κωδικός</label><input class="input<?= invalid('imap_pass') ?>" type="password" name="imap_pass" autocomplete="new-password" placeholder="<?= !empty($b['imap_pass']) ? '•••••• (αποθηκευμένος, κενό = χωρίς αλλαγή)' : '' ?>"><?= field_error('imap_pass') ?></div>
                <div class="field"><label>Φάκελος</label><input class="input" name="imap_folder" value="<?= $val('imap_folder', 'INBOX') ?>"></div>
                <div class="field"></div>
                <div class="field"><label>SMTP διακομιστής <small class="muted">(κενό = γενικές ρυθμίσεις email)</small></label><input class="input<?= invalid('smtp_host') ?>" name="smtp_host" value="<?= $val('smtp_host') ?>" placeholder="smtp.example.com"><?= field_error('smtp_host') ?></div>
                <div class="field"><label>Θύρα / ασφάλεια</label><span class="tks-inline"><input class="input" type="number" name="smtp_port" value="<?= $val('smtp_port', '587') ?>"><select class="input" name="smtp_secure"><?php foreach (Mailboxes::SECURE as $k => $l): ?><option value="<?= e($k) ?>" <?= ($b['smtp_secure'] ?? 'tls') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></span></div>
                <div class="field"><label>SMTP χρήστης <small class="muted">(κενό = ίδιος)</small></label><input class="input" name="smtp_user" value="<?= $val('smtp_user') ?>" autocomplete="off"></div>
                <div class="field"><label>SMTP κωδικός <small class="muted">(κενό = ίδιος / χωρίς αλλαγή)</small></label><input class="input" type="password" name="smtp_pass" autocomplete="new-password"></div>
            </div>
        </div>
        <div class="field"><label>Έλεγχος κάθε</label><div class="st-num"><input class="input" type="number" name="poll_minutes" min="1" max="1440" value="<?= $val('poll_minutes', '2') ?>"><span class="st-unit">λεπτά</span></div></div>
        <div class="field">
            <label>Μετά την εισαγωγή</label>
            <select class="input" name="after_import">
                <option value="read" <?= ($b['after_import'] ?? 'read') === 'read' ? 'selected' : '' ?>>Σήμανση ως αναγνωσμένο</option>
                <option value="keep" <?= ($b['after_import'] ?? '') === 'keep' ? 'selected' : '' ?>>Χωρίς αλλαγή στο mailbox</option>
            </select>
        </div>
        <label class="check"><input type="hidden" name="create_tickets" value="0"><input type="checkbox" name="create_tickets" value="1" <?= ($b['create_tickets'] ?? 1) ? 'checked' : '' ?>> Νέα email ανοίγουν νέο ticket</label>
        <label class="check"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" <?= ($b['active'] ?? 1) ? 'checked' : '' ?>> Ενεργό</label>
        <div class="span-2 tks-form-actions"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
    </form>
    <?php return (string) ob_get_clean();
};
?>
<?= partial('tickets/settings/_head', ['section' => $section, 'actions' => '<button type="button" class="btn btn-primary" data-tks-toggle="#tks-new-box">' . icon('plus', 16) . ' Νέο mailbox</button>']) ?>
<div class="tks-layout">
    <?= partial('tickets/settings/_nav', ['section' => $section]) ?>
    <div class="tks-main stack">
        <?php if ($fake): ?>
            <div class="alert alert-info"><?= icon('info', 15) ?> Τοπική δοκιμαστική λειτουργία Microsoft 365: τα κοινόχρηστα mailbox διαβάζουν από <code>storage/tickets-fake-mailbox.json</code> και οι απαντήσεις γράφονται στο <code>storage/logs/mail.log</code>.</div>
        <?php elseif (!$msConfigured): ?>
            <div class="alert alert-warning"><?= icon('alert', 15) ?> Για κοινόχρηστα mailbox Microsoft 365 ρυθμίστε πρώτα τη <a href="<?= url('/settings/microsoft') ?>">σύνδεση Microsoft 365</a> (μονο-οργανισμός) και δώστε στην εφαρμογή Azure τα δικαιώματα εφαρμογής <b>Mail.ReadWrite</b> και <b>Mail.Send</b> με συναίνεση διαχειριστή.</div>
        <?php endif; ?>

        <section class="card" id="tks-new-box" <?= old('address') !== null && old('address') !== '' ? '' : 'hidden' ?>>
            <div class="card-header"><h3>Νέο mailbox</h3></div>
            <div class="card-body"><?= $boxForm(null) ?></div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Mailbox</h3></div>
            <?php if ($boxes): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Διεύθυνση</th><th>Τμήμα</th><th>Σύνδεση</th><th>Τελευταίος έλεγχος</th><th>Email</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($boxes as $b): $bid = (int) $b['id']; ?>
                                <tr class="<?= $b['active'] ? '' : 'muted' ?>">
                                    <td><b><?= e($b['address']) ?></b><?= $b['name'] ? '<div class="muted small">' . e($b['name']) . '</div>' : '' ?><?= !$b['active'] ? ' <span class="badge">Ανενεργό</span>' : '' ?></td>
                                    <td class="small"><?= e(Lists::name('departments', $b['department_id'], '—')) ?></td>
                                    <td class="small"><?= $b['provider'] === 'graph' ? 'Microsoft 365' : 'IMAP' . ($b['smtp_host'] ? ' / SMTP' : '') ?></td>
                                    <td class="small">
                                        <?php if ($b['last_error']): ?><span class="tk-late" title="<?= e($b['last_error']) ?>"><?= icon('alert', 12) ?> Σφάλμα</span> <span class="muted"><?= e(mb_substr($b['last_error'], 0, 90)) ?></span>
                                        <?php elseif ($b['last_ok_at']): ?><?= icon('check', 12) ?> <?= e(time_ago($b['last_ok_at'])) ?>
                                        <?php else: ?><span class="muted">ποτέ</span><?php endif; ?>
                                    </td>
                                    <td><?= (int) $b['imported'] ?></td>
                                    <td class="tks-actions">
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-box="<?= $bid ?>" data-action="test"><?= icon('zap', 13) ?> Δοκιμή</button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-box="<?= $bid ?>" data-action="poll"><?= icon('refresh', 13) ?> Έλεγχος τώρα</button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-toggle="#tks-box-<?= $bid ?>"><?= icon('edit', 13) ?></button>
                                        <button type="button" class="btn btn-ghost btn-sm" data-tks-box="<?= $bid ?>" data-action="delete" data-ask="Να αφαιρεθεί το mailbox <?= e($b['address']) ?>; Τα tickets μένουν."><?= icon('trash', 13) ?></button>
                                    </td>
                                </tr>
                                <tr id="tks-box-<?= $bid ?>" hidden class="tks-edit-row"><td colspan="6"><?= $boxForm($b) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty"><?= icon('mail', 28) ?><h3>Κανένα mailbox</h3><p class="muted">Συνδέστε π.χ. support@ ή helpdesk@: κάθε νέο email γίνεται ticket και οι απαντήσεις πελατών μπαίνουν στο σωστό ticket.</p></div>
            <?php endif; ?>
        </section>

        <form method="post" action="<?= url('/settings/tickets/email/settings') ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header"><h3>Κανόνες email</h3></div>
            <div class="card-body tks-rows">
                <label class="tks-row">
                    <span class="tks-row-text"><b>Μορφή θέματος</b><small>Το {number} στο θέμα συνδέει τις απαντήσεις με το ticket. Μεταβλητές: {number}, {subject}.</small></span>
                    <input class="input<?= invalid('subject_format') ?>" name="subject_format" value="<?= e($v('subject_format')) ?>" maxlength="120">
                </label>
                <?= field_error('subject_format') ?>
                <label class="tks-row">
                    <span class="tks-row-text"><b>Άγνωστος αποστολέας</b><small>Email από διεύθυνση που δεν είναι επαφή του CRM.</small></span>
                    <select class="input" name="unknown_sender">
                        <option value="create" <?= $v('unknown_sender') === 'create' ? 'selected' : '' ?>>Νέο ticket και νέα επαφή</option>
                        <option value="suggest" <?= $v('unknown_sender') === 'suggest' ? 'selected' : '' ?>>Νέο ticket χωρίς επαφή</option>
                        <option value="reject" <?= $v('unknown_sender') === 'reject' ? 'selected' : '' ?>>Απόρριψη (μόνο γνωστοί / αποδεκτοί)</option>
                    </select>
                </label>
                <label class="tks-row">
                    <span class="tks-row-text"><b>Παραλήπτες σε κοινοποίηση</b><small>Όσοι είναι σε Κοιν. (CC) στο email του πελάτη.</small></span>
                    <select class="input" name="cc_policy">
                        <option value="keep" <?= $v('cc_policy') === 'keep' ? 'selected' : '' ?>>Παίρνουν και τις απαντήσεις</option>
                        <option value="ignore" <?= $v('cc_policy') === 'ignore' ? 'selected' : '' ?>>Αγνοούνται</option>
                    </select>
                </label>
                <?= $sw('ack_enabled', 'Απάντηση παραλαβής', 'Ο πελάτης λαμβάνει email με τον αριθμό του ticket.') ?>
                <?= $sw('hours_reply', 'Διαφορετική απάντηση εκτός ωραρίου', 'Εκτός ωραρίου στέλνεται το πρότυπο «Εκτός ωραρίου».') ?>
                <?= $sw('solved_enabled', 'Email όταν επιλύεται', 'Ενημέρωση πελάτη όταν το ticket επιλύεται.') ?>
                <?= $sw('ignore_auto', 'Αγνόηση αυτόματων email', 'Αυτόματες απαντήσεις, «εκτός γραφείου», newsletters, noreply, μηνύματα αποτυχίας παράδοσης.') ?>
                <label class="tks-row"><span class="tks-row-text"><b>Όριο ανά αποστολέα</b><small>Προστασία από βρόχους και spam (0 = χωρίς όριο). Οι αποδεκτοί αποστολείς εξαιρούνται.</small></span><span class="st-num"><input class="input" type="number" name="max_per_hour" min="0" max="1000" value="<?= e($v('max_per_hour')) ?>"><span class="st-unit">ανά ώρα</span></span></label>
                <label class="tks-row"><span class="tks-row-text"><b>Μέγιστο συνημμένο</b><small>Μεγαλύτερα αρχεία δεν αποθηκεύονται (σημειώνεται στο ticket).</small></span><span class="st-num"><input class="input" type="number" name="max_attach_mb" min="1" max="150" value="<?= e($v('max_attach_mb')) ?>"><span class="st-unit">MB</span></span></label>
                <?= $sw('inline_images', 'Ενσωματωμένες εικόνες', 'Οι εικόνες μέσα στο κείμενο (screenshots) εμφανίζονται στη θέση τους.') ?>
                <?= $sw('strip_quotes', 'Αφαίρεση παλιού κειμένου', 'Από τις απαντήσεις πελατών κόβεται το παλιό μήνυμα που παρατίθεται από κάτω.') ?>
            </div>
            <div class="card-footer"><button class="btn btn-primary"><?= icon('check', 15) ?> Αποθήκευση</button></div>
        </form>

        <section class="card" id="senders">
            <div class="card-header"><h3>Αποκλεισμένοι & αποδεκτοί αποστολείς</h3></div>
            <div class="card-body">
                <form method="post" action="<?= url('/settings/tickets/email/senders') ?>" class="tks-inline">
                    <?= csrf_field() ?>
                    <input class="input<?= invalid('pattern') ?>" name="pattern" placeholder="user@example.com ή @example.com" required>
                    <select class="input" name="kind"><option value="block">Αποκλεισμός</option><option value="allow">Πάντα αποδεκτός</option></select>
                    <input class="input" name="note" placeholder="Σημείωση (προαιρετικά)">
                    <button class="btn btn-ghost"><?= icon('plus', 14) ?> Προσθήκη</button>
                </form>
                <?= field_error('pattern') ?>
                <?php if ($senders): ?>
                    <ul class="tk-mini-list tks-senders">
                        <?php foreach ($senders as $s): ?>
                            <li>
                                <span class="tk-badge" style="--c:<?= $s['kind'] === 'block' ? '#ef4444' : '#10b981' ?>"><?= $s['kind'] === 'block' ? 'Αποκλεισμός' : 'Αποδεκτός' ?></span>
                                <code><?= e($s['pattern']) ?></code> <span class="muted small"><?= e((string) $s['note']) ?></span>
                                <form method="post" action="<?= url('/settings/tickets/email/senders') ?>"><?= csrf_field() ?><input type="hidden" name="delete" value="<?= (int) $s['id'] ?>"><button class="btn-icon" title="Αφαίρεση" aria-label="Αφαίρεση"><?= icon('x', 12) ?></button></form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($recent): ?>
            <section class="card">
                <div class="card-header"><h3>Τελευταία εισερχόμενα</h3></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Πότε</th><th>Αποτέλεσμα</th><th>Ticket</th><th>Message-ID</th></tr></thead>
                        <tbody>
                            <?php foreach ($recent as $r): [$rl, $rc] = $results[$r['result']] ?? [$r['result'], '#94a3b8']; ?>
                                <tr>
                                    <td class="small"><?= e(format_date($r['created_at'])) ?></td>
                                    <td><span class="tk-badge" style="--c:<?= e($rc) ?>"><?= e($rl) ?></span></td>
                                    <td class="small"><?= $r['ticket_id'] ? '<a href="' . url('/tickets/' . (int) $r['ticket_id']) . '">' . e((string) $r['number']) . '</a>' : '—' ?></td>
                                    <td class="small muted"><?= e(mb_substr((string) $r['message_id'], 0, 60)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>

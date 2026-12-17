<?php
/** @var array $boot */
?>
<div class="msg-app" data-msg-app data-view="list">
    <script type="application/json" data-msg-boot><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

    <!-- Λίστα συνομιλιών -->
    <aside class="msg-side">
        <div class="msg-side-head">
            <h1>Μηνύματα</h1>
            <div class="dropdown msg-new" data-dropdown>
                <button type="button" class="btn btn-primary btn-sm" data-dropdown-toggle><?= icon('plus', 15) ?> Νέο</button>
                <div class="dropdown-menu">
                    <button type="button" data-msg-new="dm"><?= icon('user', 16) ?> Προσωπικό μήνυμα</button>
                    <button type="button" data-msg-new="group"><?= icon('users', 16) ?> Ομαδική συνομιλία</button>
                    <?php if ($boot['admin']): ?><button type="button" data-msg-new="channel"><?= icon('message', 16) ?> Νέο κανάλι</button><?php endif; ?>
                    <button type="button" data-msg-new="browse"><?= icon('search', 16) ?> Εύρεση καναλιών</button>
                </div>
            </div>
        </div>
        <div class="msg-me">
            <span class="msg-av" style="--av:<?= e($boot['me']['color']) ?>"><?= e($boot['me']['initials']) ?><i class="msg-dot" data-msg-mydot></i></span>
            <div class="msg-me-text"><strong><?= e($boot['me']['name']) ?></strong>
                <select class="msg-status" data-msg-status aria-label="Η κατάστασή μου">
                    <?php foreach ($boot['statuses'] as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $k === $boot['status'] ? 'selected' : '' ?>><?= e($k === 'auto' ? 'Διαθέσιμος' : $label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" class="btn-icon" data-msg-notify title="Ειδοποιήσεις και ήχος" aria-label="Ειδοποιήσεις και ήχος">🔔</button>
        </div>
        <div class="msg-shortcuts">
            <button type="button" class="msg-shortcut" data-msg-activity><span class="msg-shortcut-ic">@</span> Αναφορές &amp; νήματα <span class="msg-count" data-msg-activity-count hidden></span></button>
            <button type="button" class="msg-shortcut" data-msg-search-all><span class="msg-shortcut-ic"><?= icon('search', 14) ?></span> Αναζήτηση μηνυμάτων</button>
        </div>
        <div class="msg-search"><?= icon('filter', 15) ?><input type="search" placeholder="Φιλτράρισμα συνομιλιών…" data-msg-filter aria-label="Φιλτράρισμα συνομιλιών"></div>
        <div class="msg-list" data-msg-list><div class="msg-empty muted">Φόρτωση…</div></div>
    </aside>

    <!-- Ανοιχτή συνομιλία -->
    <section class="msg-main" data-msg-main>
        <div class="msg-placeholder" data-msg-placeholder>
            <div class="msg-placeholder-icon"><?= icon('message', 40) ?></div>
            <h2>Επιλέξτε συνομιλία</h2>
            <p class="muted">Ή ξεκινήστε νέα με το κουμπί «Νέο».</p>
        </div>
        <div class="msg-conv" data-msg-conv hidden>
            <header class="msg-head">
                <button type="button" class="btn-icon msg-back" data-msg-back aria-label="Πίσω στις συνομιλίες"><?= icon('back', 18) ?></button>
                <div class="msg-head-av" data-msg-head-av></div>
                <div class="msg-head-text">
                    <h2 data-msg-title></h2>
                    <small class="muted" data-msg-subtitle></small>
                </div>
                <div class="msg-head-actions">
                    <?php if ($boot['ai']): ?><button type="button" class="btn btn-ghost btn-sm msg-ai-btn" data-msg-ai title="Σύνοψη από το SoftiAI"><?= icon('sparkles', 15) ?> <span>Σύνοψη</span></button><?php endif; ?>
                    <button type="button" class="btn-icon" data-msg-search title="Αναζήτηση στη συνομιλία" aria-label="Αναζήτηση στη συνομιλία"><?= icon('search', 17) ?></button>
                    <button type="button" class="btn-icon" data-msg-pins title="Καρφιτσωμένα" aria-label="Καρφιτσωμένα"><?= icon('pin', 17) ?></button>
                    <button type="button" class="btn-icon" data-msg-info title="Λεπτομέρειες" aria-label="Λεπτομέρειες"><?= icon('info', 17) ?></button>
                </div>
            </header>
            <div class="msg-scroll" data-msg-scroll>
                <div class="msg-more" data-msg-more hidden><button type="button" class="btn btn-ghost btn-sm">Παλαιότερα μηνύματα</button></div>
                <div class="msg-stream" data-msg-stream></div>
            </div>
            <div class="msg-typing" data-msg-typing></div>
            <div class="msg-archived" data-msg-archived hidden><?= icon('archive', 15) ?> Η συνομιλία έχει αρχειοθετηθεί και δεν δέχεται νέα μηνύματα.</div>
            <form class="msg-composer" data-msg-composer>
                <div class="msg-editing" data-msg-editing hidden><?= icon('edit', 14) ?> Επεξεργασία μηνύματος <button type="button" class="btn-link" data-msg-edit-cancel>Άκυρο</button></div>
                <div class="msg-files" data-msg-files></div>
                <div class="msg-compose-row">
                    <label class="btn-icon msg-attach" title="Επισύναψη αρχείων" aria-label="Επισύναψη αρχείων"><?= icon('paperclip', 18) ?><input type="file" multiple hidden data-msg-file></label>
                    <button type="button" class="btn-icon" data-msg-emoji title="Emoji" aria-label="Emoji">🙂</button>
                    <textarea rows="1" placeholder="Γράψτε μήνυμα…" data-msg-input aria-label="Μήνυμα" maxlength="<?= (int) $boot['maxBody'] ?>"></textarea>
                    <button type="submit" class="btn btn-primary msg-send" data-msg-send aria-label="Αποστολή"><?= icon('send', 17) ?></button>
                </div>
                <div class="msg-hint muted">Enter: αποστολή · Shift+Enter: νέα γραμμή · @: αναφορά σε συνάδελφο · **έντονα** · _πλάγια_ · `κώδικας`</div>
            </form>
        </div>
    </section>

    <!-- Λεπτομέρειες: μέλη, καρφιτσωμένα, αρχεία, ρυθμίσεις -->
    <aside class="msg-panel" data-msg-panel hidden></aside>
</div>

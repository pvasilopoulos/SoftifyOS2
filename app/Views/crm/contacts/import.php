<div class="page-header">
    <div>
        <a class="back-link" href="<?= url('/crm/contacts') ?>"><?= icon('back', 14) ?> Επαφές</a>
        <h1>Εισαγωγή επαφών από CSV</h1>
        <p class="subtitle">Οι στήλες αναγνωρίζονται αυτόματα από την πρώτη γραμμή (ελληνικά ή αγγλικά).</p>
    </div>
</div>

<div class="grid grid-2">
    <form class="card" method="post" action="<?= url('/crm/contacts/import') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="card-header"><h3>Αρχείο</h3></div>
        <div class="card-body stack">
            <label class="dropzone" data-dropzone>
                <?= icon('upload', 28) ?>
                <strong>Επιλέξτε ή σύρετε εδώ ένα αρχείο .csv</strong>
                <span class="muted small" data-dropzone-name>Έως 5MB · διαχωριστικό ; ή , · UTF-8 ή Windows-1253</span>
                <input type="file" name="file" accept=".csv,text/csv" required>
            </label>
            <label class="switch-row">
                <span>Παράλειψη διπλότυπων<small>Αν υπάρχει ήδη επαφή με το ίδιο email</small></span>
                <span class="switch"><input type="checkbox" name="skip_duplicates" value="1" checked><i></i></span>
            </label>
        </div>
        <div class="card-footer"><button class="btn btn-primary"><?= icon('upload', 16) ?> Εισαγωγή</button></div>
    </form>

    <div class="stack">
        <?php if ($result): ?>
            <div class="card">
                <div class="card-header"><h3>Αποτέλεσμα</h3></div>
                <div class="card-body stack">
                    <div class="mini-stats">
                        <div><strong class="text-success"><?= (int) $result['created'] ?></strong><span>Νέες επαφές</span></div>
                        <div><strong><?= (int) $result['skipped'] ?></strong><span>Διπλότυπα</span></div>
                        <div><strong class="<?= $result['errors'] ? 'text-warning' : '' ?>"><?= count($result['errors']) ?></strong><span>Προειδοποιήσεις</span></div>
                    </div>
                    <?php if ($result['errors']): ?>
                        <ul class="small muted"><?php foreach (array_slice($result['errors'], 0, 20) as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
                    <?php endif; ?>
                    <a class="btn btn-ghost" href="<?= url('/crm/contacts', ['sort' => 'created_at']) ?>">Προβολή επαφών</a>
                </div>
            </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-header"><h3>Υποστηριζόμενες στήλες</h3></div>
            <div class="card-body">
                <dl class="kv">
                    <dt>Όνομα *</dt><dd><code>first_name</code>, <code>Όνομα</code></dd>
                    <dt>Επώνυμο</dt><dd><code>last_name</code>, <code>Επώνυμο</code></dd>
                    <dt>Email</dt><dd><code>email</code></dd>
                    <dt>Τηλέφωνο / Κινητό</dt><dd><code>phone</code>, <code>mobile</code>, <code>Τηλέφωνο</code>, <code>Κινητό</code></dd>
                    <dt>Θέση</dt><dd><code>job_title</code>, <code>Θέση</code></dd>
                    <dt>Πελάτης</dt><dd><code>company</code>, <code>Πελάτης</code> — δημιουργείται αν δεν υπάρχει</dd>
                    <dt>Πόλη</dt><dd><code>city</code>, <code>Πόλη</code></dd>
                    <dt>Κύκλος ζωής</dt><dd><code>lead</code>, <code>customer</code>… ή <code>Πελάτης</code></dd>
                    <dt>Ετικέτες</dt><dd><code>tags</code> (χωρισμένες με κόμμα)</dd>
                </dl>
                <p class="help mt">Συμβουλή: εξάγετε πρώτα τις επαφές σας για να δείτε τη μορφή.</p>
            </div>
        </div>
    </div>
</div>

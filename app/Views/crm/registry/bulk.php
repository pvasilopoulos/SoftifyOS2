<?php
use App\Integrations\Registry;

/** @var array $available, $scopes, $counts, $jobs, $ids; bool $testMode */
$statusLabel = ['queued' => ['Σε αναμονή', 'badge-muted'], 'running' => ['Σε εξέλιξη', 'badge-info'], 'done' => ['Ολοκληρώθηκε', 'badge-success'], 'cancelled' => ['Ακυρώθηκε', 'badge-warning']];
?>
<div class="page-header">
    <div>
        <h1>Μαζική ενημέρωση από ΑΑΔΕ &amp; ΓΕΜΗ</h1>
        <p class="subtitle">Ενημερώνει τα στοιχεία πολλών πελατών με βάση τον ΑΦΜ τους. Η εργασία τρέχει σε βήματα όσο η σελίδα της είναι ανοιχτή.</p>
    </div>
    <?php if (can('crm.customize')): ?>
        <div class="actions"><a class="btn btn-ghost" href="<?= url('/crm/registry/settings') ?>"><?= icon('settings', 16) ?> Ρυθμίσεις σύνδεσης</a></div>
    <?php endif; ?>
</div>

<?php if (!$available): ?>
    <div class="alert alert-warning"><?= icon('alert', 16) ?> <span>Δεν έχει ρυθμιστεί η σύνδεση με ΑΑΔΕ ή ΓΕΜΗ.
        <?php if (can('crm.customize')): ?>&nbsp;<a href="<?= url('/crm/registry/settings') ?>">Ρύθμιση τώρα</a><?php endif; ?></span></div>
<?php else: ?>
    <?php if ($testMode): ?>
        <div class="alert alert-warning" style="margin-bottom:16px"><?= icon('alert', 16) ?> <span>Δοκιμαστική λειτουργία: οι πελάτες θα πάρουν <strong>ψεύτικα</strong> στοιχεία. Χρησιμοποιήστε τη μόνο σε δοκιμαστικό οργανισμό.</span></div>
    <?php endif; ?>
    <form method="post" action="<?= url('/crm/registry/bulk') ?>" class="stack" data-confirm="Να ξεκινήσει η μαζική ενημέρωση; Οι αλλαγές γράφονται απευθείας στους πελάτες.">
        <?= csrf_field() ?>
        <?php if ($ids): ?><input type="hidden" name="ids" value="<?= e(implode(',', $ids)) ?>"><?php endif; ?>
        <div class="grid grid-3-1">
            <div class="stack">
                <div class="card">
                    <div class="card-header"><h3><?= icon('users', 16) ?> Ποιοι πελάτες</h3></div>
                    <div class="card-body stack">
                        <?php foreach ($scopes as $sk => $sl): ?>
                            <label class="radio-row"><input type="radio" name="scope" value="<?= e($sk) ?>" <?= $sk === ($ids ? 'ids' : 'stale') ? 'checked' : '' ?>>
                                <span><?= e($sl) ?> <span class="badge badge-muted"><?= (int) $counts[$sk] ?></span></span></label>
                        <?php endforeach; ?>
                        <p class="small muted" style="margin:0">Μόνο πελάτες που έχουν ΑΦΜ και βλέπετε. Όσοι έχουν μη έγκυρο ΑΦΜ εμφανίζονται ως σφάλμα στα αποτελέσματα.</p>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <div><h3><?= icon('list', 16) ?> Ποια πεδία</h3><p class="small muted">Μόνο τα τσεκαρισμένα πεδία αλλάζουν.</p></div>
                    </div>
                    <div class="card-body lv-sub-chips">
                        <?php foreach (Registry::FIELDS as $fk => $fl): ?>
                            <label class="chip-check"><input type="checkbox" name="fields[]" value="<?= e($fk) ?>" <?= in_array($fk, Registry::DEFAULT_FIELDS, true) ? 'checked' : '' ?>><span><?= e($fl) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="stack">
                <div class="card">
                    <div class="card-header"><h3><?= icon('database', 16) ?> Πηγές</h3></div>
                    <div class="card-body stack">
                        <?php foreach (Registry::SOURCES as $sk => $sl): $on = in_array($sk, $available, true); ?>
                            <label class="check<?= $on ? '' : ' muted' ?>"><input type="checkbox" name="sources[]" value="<?= e($sk) ?>" <?= $on ? 'checked' : 'disabled' ?>> <?= e($sl) ?><?= $on ? '' : ' (δεν έχει ρυθμιστεί)' ?></label>
                        <?php endforeach; ?>
                        <p class="small muted" style="margin:0">Με δύο πηγές, η ΑΑΔΕ έχει προτεραιότητα στα φορολογικά στοιχεία και το ΓΕΜΗ συμπληρώνει Αρ. ΓΕΜΗ, νομό, email, website.</p>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3><?= icon('swap', 16) ?> Τρόπος</h3></div>
                    <div class="card-body stack">
                        <label class="radio-row"><input type="radio" name="mode" value="fill" checked><span><strong>Μόνο κενά πεδία</strong><br><small class="muted">Δεν αλλάζει ό,τι έχει ήδη συμπληρωθεί.</small></span></label>
                        <label class="radio-row"><input type="radio" name="mode" value="overwrite"><span><strong>Αντικατάσταση</strong><br><small class="muted">Κάθε διαφορετική τιμή παίρνει την τιμή του μητρώου.</small></span></label>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><?= icon('refresh', 16) ?> Έναρξη ενημέρωσης</button>
            </div>
        </div>
    </form>
<?php endif; ?>

<div class="card" style="margin-top:16px">
    <div class="card-header"><h3><?= icon('clock', 16) ?> Πρόσφατες εργασίες</h3><span class="count"><?= count($jobs) ?></span></div>
    <?php if ($jobs): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>#</th><th>Έναρξη</th><th>Από</th><th>Πηγές</th><th>Τρόπος</th><th class="text-right">Πρόοδος</th><th class="text-right">Ενημερώθηκαν</th><th class="text-right">Σφάλματα</th><th>Κατάσταση</th></tr></thead>
                <tbody>
                <?php foreach ($jobs as $j): [$sl, $sc] = $statusLabel[$j['status']] ?? [$j['status'], 'badge-muted']; ?>
                    <tr>
                        <td><a href="<?= url('/crm/registry/jobs/' . (int) $j['id']) ?>">#<?= (int) $j['id'] ?></a></td>
                        <td class="small"><?= e(format_date($j['created_at'])) ?></td>
                        <td class="small"><?= e($j['user_name'] ?? '—') ?></td>
                        <td class="small"><?= e(implode(', ', array_map(static fn ($s) => Registry::SOURCES[$s] ?? $s, explode(',', (string) $j['sources'])))) ?></td>
                        <td class="small"><?= $j['mode'] === 'overwrite' ? 'Αντικατάσταση' : 'Μόνο κενά' ?></td>
                        <td class="text-right tabular"><?= (int) $j['processed'] ?> / <?= (int) $j['total'] ?></td>
                        <td class="text-right tabular"><?= (int) $j['updated'] ?></td>
                        <td class="text-right tabular"><?= (int) $j['failed'] ?: '<span class="muted">0</span>' ?></td>
                        <td><span class="badge <?= e($sc) ?>"><?= e($sl) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="card-body small muted">Δεν έχουν γίνει ακόμα μαζικές ενημερώσεις.</div>
    <?php endif; ?>
</div>

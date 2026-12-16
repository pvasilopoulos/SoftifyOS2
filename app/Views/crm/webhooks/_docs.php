<?php
/**
 * Τεκμηρίωση webhooks (υπογραφές) & CRM REST API.
 * @var array $docs  base, slug, tenant, canApi
 * @var string $docsPart  'signatures' | 'api' | 'all'
 */
$docsPart ??= 'all';
$base = $docs['base'];
$slug = $docs['slug'] !== '' ? $docs['slug'] : 'my-org';

$phpSnippet = <<<'PHP'
<?php
$secret = getenv('SOFTIFY_WEBHOOK_SECRET'); // whsec_...
$body   = file_get_contents('php://input');   // ακατέργαστο σώμα!
$ts     = $_SERVER['HTTP_X_SOFTIFY_TIMESTAMP'] ?? '';
$sig    = $_SERVER['HTTP_X_SOFTIFY_SIGNATURE'] ?? '';

$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);

if (!hash_equals($expected, $sig) || abs(time() - (int) $ts) > 300) {
    http_response_code(401);
    exit('invalid signature');
}

$event = json_decode($body, true);
switch ($event['event']) {
    case 'deal.won':
        // $event['data']['title'], $event['data']['amount'] ...
        break;
}
http_response_code(200); // απαντήστε γρήγορα (όριο 5 δευτ.)
PHP;

$nodeSnippet = <<<'JS'
const crypto = require('crypto');
const express = require('express');
const app = express();

// Σημαντικό: raw body για σωστή υπογραφή
app.post('/webhooks/softify', express.raw({ type: 'application/json' }), (req, res) => {
  const ts = req.get('X-Softify-Timestamp') || '';
  const sig = req.get('X-Softify-Signature') || '';
  const expected = 'sha256=' + crypto
    .createHmac('sha256', process.env.SOFTIFY_WEBHOOK_SECRET)
    .update(ts + '.' + req.body)
    .digest('hex');

  const valid = sig.length === expected.length &&
    crypto.timingSafeEqual(Buffer.from(sig), Buffer.from(expected));
  if (!valid || Math.abs(Date.now() / 1000 - Number(ts)) > 300) {
    return res.status(401).send('invalid signature');
  }

  const event = JSON.parse(req.body.toString('utf8'));
  console.log(event.event, event.entity_id, event.data);
  res.sendStatus(200);
});

app.listen(3000);
JS;

$payloadExample = json_encode([
    'event'       => 'deal.won',
    'tenant'      => ['id' => 1, 'slug' => $slug],
    'entity_type' => 'deal',
    'entity_id'   => 42,
    'data'        => ['id' => 42, 'title' => 'Ετήσια συνδρομή', 'amount' => 12500.0, 'currency' => 'EUR', 'status' => 'won', 'owner_id' => 3, 'tags' => ['VIP'], 'custom' => ['contract_end' => '2027-12-31']],
    'changes'     => ['stage_id' => ['from' => 5, 'to' => 6]],
    'occurred_at' => date(DATE_ATOM),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$curl = [
    'Λίστα επαφών (αναζήτηση, σελιδοποίηση)' => "curl -s \"{$base}/contacts?q=παπαδ&lifecycle=customer&per_page=50&page=1\" \\\n  -H \"Authorization: Bearer \$TOKEN\" \\\n  -H \"Accept: application/json\"",
    'Νέα επαφή με ετικέτες & custom fields' => "curl -s -X POST \"{$base}/contacts\" \\\n  -H \"Authorization: Bearer \$TOKEN\" \\\n  -H \"Content-Type: application/json\" -H \"Accept: application/json\" \\\n  -d '{\"first_name\":\"Μαρία\",\"last_name\":\"Παπαδοπούλου\",\"email\":\"maria@example.gr\",\"lifecycle\":\"lead\",\"tags\":[\"Newsletter\"],\"custom\":{\"contract_end\":\"2027-06-30\"}}'",
    'Μερική ενημέρωση (PATCH)' => "curl -s -X PATCH \"{$base}/contacts/15\" \\\n  -H \"Authorization: Bearer \$TOKEN\" \\\n  -H \"Content-Type: application/json\" -H \"Accept: application/json\" \\\n  -d '{\"lifecycle\":\"customer\",\"owner_id\":3}'",
    'Μετακίνηση ευκαιρίας σε στάδιο' => "curl -s -X POST \"{$base}/deals/42/move\" \\\n  -H \"Authorization: Bearer \$TOKEN\" \\\n  -H \"Content-Type: application/json\" -H \"Accept: application/json\" \\\n  -d '{\"stage_id\":6}'",
    'Με header X-Tenant (token χωρίς οργανισμό)' => "curl -s \"{$base}/deals?status=open&updated_since=2026-01-01T00:00:00Z\" \\\n  -H \"Authorization: Bearer \$TOKEN\" \\\n  -H \"X-Tenant: {$slug}\" \\\n  -H \"Accept: application/json\"",
];

$endpoints = [
    ['GET', '/contacts', 'q, lifecycle, owner_id (id|me|none), company_id, source_id, tag, updated_since, sort, dir, page, per_page ≤ 100'],
    ['GET', '/contacts/{id}', 'Με tags και custom (field_key → τιμή)'],
    ['POST', '/contacts', 'first_name* · email, phone, company_id, lifecycle, owner_id, source_id, tags[], custom{}'],
    ['PATCH', '/contacts/{id}', 'Μόνο τα πεδία που στέλνονται'],
    ['DELETE', '/contacts/{id}', 'Soft delete'],
    ['GET', '/companies', 'q, industry_id, source_id, owner_id, city, tag, updated_since …'],
    ['POST · PATCH · DELETE', '/companies[/{id}]', 'name* · vat_number, industry_id, website, employees, annual_revenue, tags[], custom{}'],
    ['GET', '/deals', 'q, status (open|won|lost), pipeline_id, stage_id, company_id, contact_id, owner_id, priority, tag …'],
    ['POST · PATCH · DELETE', '/deals[/{id}]', 'title* · amount, stage_id ή pipeline_id, company_id, contact_id, expected_close, priority, tags[], custom{}'],
    ['POST', '/deals/{id}/move', 'stage_id* (lost_reason_id, lost_note) → deal.stage_changed, deal.won / deal.lost'],
    ['GET', '/activities', 'status (open|done), type, assigned_to, due_from, due_to, contact_id, company_id, deal_id'],
    ['POST', '/activities', 'type*, subject* · due_at, assigned_to, contact_id, company_id, deal_id, priority, done'],
    ['POST', '/activities/{id}/complete', 'Ολοκλήρωση → activity.completed'],
    ['GET', '/products', 'q, type, active (1|0|all)'],
    ['GET', '/quotes[/{id}] · /invoices[/{id}]', 'Λίστα & προβολή με γραμμές (μόνο ανάγνωση)'],
    ['GET', '/pipelines', 'Pipelines με στάδια'],
];
?>
<?php if ($docsPart === 'all' || $docsPart === 'signatures'): ?>
<div class="card adm-docs">
    <div class="card-header"><h3><?= icon('shield', 16) ?> Επαλήθευση υπογραφής webhook</h3></div>
    <div class="card-body stack">
        <p class="small">Κάθε αποστολή είναι <code>POST</code> με σώμα JSON. Υπολογίστε <code>HMAC-SHA256(secret, timestamp + "." + body)</code> και συγκρίνετε (σε σταθερό χρόνο) με το header
            <code>X-Softify-Signature</code> (μορφή <code>sha256=&lt;hex&gt;</code>). Απορρίψτε αιτήματα με timestamp παλαιότερο από 5 λεπτά.</p>
        <div class="table-wrap">
            <table class="table adm-table adm-docs-table">
                <thead><tr><th>Header</th><th>Περιεχόμενο</th></tr></thead>
                <tbody>
                <tr><td><code>X-Softify-Event</code></td><td>Το συμβάν, π.χ. <code>deal.won</code> (ή <code>ping</code> στη δοκιμή)</td></tr>
                <tr><td><code>X-Softify-Delivery</code></td><td>Μοναδικό UUID αποστολής (για idempotency)</td></tr>
                <tr><td><code>X-Softify-Timestamp</code></td><td>Unix timestamp της αποστολής</td></tr>
                <tr><td><code>X-Softify-Signature</code></td><td><code>sha256=</code> + hex HMAC του <code>timestamp.body</code></td></tr>
                <tr><td><code>Content-Type</code></td><td><code>application/json</code> · User-Agent <code>SoftifyOS-Webhooks/1.0</code></td></tr>
                </tbody>
            </table>
        </div>

        <div data-subtabs-scope>
            <div class="adm-subtabs" data-subtabs>
                <button type="button" data-subtab="php">PHP</button>
                <button type="button" data-subtab="node">Node.js</button>
                <button type="button" data-subtab="payload">Παράδειγμα payload</button>
            </div>
            <div class="adm-code" data-subpanel="php"><button type="button" class="btn btn-ghost btn-sm adm-code-copy" data-copy="<?= e($phpSnippet) ?>"><?= icon('copy', 13) ?> Αντιγραφή</button><pre><code><?= e($phpSnippet) ?></code></pre></div>
            <div class="adm-code" data-subpanel="node" hidden><button type="button" class="btn btn-ghost btn-sm adm-code-copy" data-copy="<?= e($nodeSnippet) ?>"><?= icon('copy', 13) ?> Αντιγραφή</button><pre><code><?= e($nodeSnippet) ?></code></pre></div>
            <div class="adm-code" data-subpanel="payload" hidden><pre><code><?= e($payloadExample) ?></code></pre></div>
        </div>

        <ul class="adm-notes small muted">
            <li>Όριο απόκρισης 5 δευτ. · απαντήστε <strong>2xx</strong> άμεσα και επεξεργαστείτε ασύγχρονα.</li>
            <li>Δεν ακολουθούνται redirects. Επιτρέπονται μόνο δημόσιες διευθύνσεις http/https.</li>
            <li>Μετά από <strong>20 συνεχόμενες αποτυχίες</strong> το webhook απενεργοποιείται αυτόματα.</li>
            <li>Κρατούνται οι 200 τελευταίες αποστολές ανά webhook — από εκεί μπορείτε να κάνετε «Επανάληψη».</li>
        </ul>
    </div>
</div>
<?php endif; ?>

<?php if ($docsPart === 'all' || $docsPart === 'api'): ?>
<div class="card adm-docs">
    <div class="card-header"><h3><?= icon('code', 16) ?> CRM REST API</h3><span class="badge badge-info">v1</span></div>
    <div class="card-body stack">
        <div class="adm-api-auth">
            <div>
                <h4>1. Token</h4>
                <p class="small">Δημιουργήστε token από <?= $docs['canApi'] ? '<a href="' . url('/profile#api') . '">Προφίλ → API tokens</a>' : '<strong>Προφίλ → API tokens</strong>' ?>
                    <strong>ενώ είναι επιλεγμένος ο οργανισμός «<?= e($docs['tenant']) ?>»</strong>. Το token δεσμεύεται σε αυτόν τον οργανισμό.</p>
                <?php if (!$docs['canApi']): ?><p class="small text-warning">Ο λογαριασμός σας δεν έχει το δικαίωμα <code>api.access</code>.</p><?php endif; ?>
            </div>
            <div>
                <h4>2. Οργανισμός</h4>
                <p class="small">Για token χωρίς δέσμευση, στείλτε <code>X-Tenant: <?= e($slug) ?></code> (slug ή id). Ισχύουν τα δικαιώματα & η ορατότητα του ρόλου σας στον οργανισμό.</p>
            </div>
            <div>
                <h4>3. Αιτήματα</h4>
                <p class="small">Στείλτε <code>Accept: application/json</code> και σώμα JSON. Απαντήσεις <code>{data, meta}</code>, 404 εκτός ορατότητας, 422 <code>{errors}</code>.</p>
            </div>
        </div>

        <div class="secret-box"><code><?= e($base) ?></code><button type="button" class="btn-icon" data-copy="<?= e($base) ?>" title="Αντιγραφή"><?= icon('copy', 15) ?></button></div>

        <div class="table-wrap">
            <table class="table adm-table adm-docs-table">
                <thead><tr><th>Μέθοδος</th><th>Endpoint</th><th>Παράμετροι / σημειώσεις</th></tr></thead>
                <tbody>
                <?php foreach ($endpoints as [$m, $path, $note]): ?>
                    <tr>
                        <td class="nowrap"><?php foreach (explode(' · ', $m) as $mm): ?><span class="adm-method m-<?= e(strtolower($mm)) ?>"><?= e($mm) ?></span><?php endforeach; ?></td>
                        <td class="nowrap"><code><?= e($path) ?></code></td>
                        <td class="small muted"><?= e($note) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php foreach ($curl as $label => $cmd): ?>
            <div class="adm-code">
                <div class="adm-code-label"><?= e($label) ?></div>
                <button type="button" class="btn btn-ghost btn-sm adm-code-copy" data-copy="<?= e($cmd) ?>"><?= icon('copy', 13) ?> Αντιγραφή</button>
                <pre><code><?= e($cmd) ?></code></pre>
            </div>
        <?php endforeach; ?>

        <p class="small muted">Κάθε αλλαγή μέσω API καταγράφεται στο audit log και ενεργοποιεί αυτοματισμούς & webhooks ακριβώς όπως και από την εφαρμογή.
            Τα custom fields στέλνονται/επιστρέφονται στο αντικείμενο <code>custom</code> με κλειδί το <code>field_key</code>· οι ετικέτες ως πίνακας <code>tags</code> (αντικαθιστούν τις υπάρχουσες).</p>
    </div>
</div>
<?php endif; ?>

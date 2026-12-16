<?php
/**
 * Δοκιμαστικά δεδομένα CRM (καλείται από τον installer με --demo).
 * Δημιουργεί δύο οργανισμούς για να φαίνεται η απομόνωση δεδομένων (multi-tenant).
 */
declare(strict_types=1);

use App\Core\Tenant;
use App\Crm\Sequence;
use App\Crm\Tags;

function demo_crm(): void
{
    mt_srand(2026);
    $uid = static fn (string $username): ?int => ($v = db()->value('SELECT id FROM users WHERE username = ?', [$username])) ? (int) $v : null;
    $role = static fn (string $name): int => (int) db()->value('SELECT id FROM roles WHERE name = ?', [$name]);

    $admin = $uid('admin');
    $maria = $uid('maria');
    $giorgos = $uid('giorgos');
    $sofia = $uid('sofia');
    $nikos = $uid('nikos');
    $antonis = $uid('antonis');
    $eleni = $uid('eleni');

    // ------------------------------------------------------------ Οργανισμός 1
    $t1 = Tenant::create('Softify Demo Α.Ε.', $admin, ['color' => '#6366f1', 'plan' => 'enterprise']);
    $members = [
        [$maria, 'org_owner'], [$giorgos, 'sales_manager'], [$sofia, 'sales_manager'],
        [$nikos, 'sales_rep'], [$antonis, 'sales_rep'], [$eleni, 'crm_viewer'],
    ];
    foreach ($members as [$u, $r]) {
        db()->insert('tenant_users', ['tenant_id' => $t1, 'user_id' => $u, 'role_id' => $role($r), 'invited_by' => $admin, 'joined_at' => date('Y-m-d H:i:s', strtotime('-60 days'))]);
    }
    Tenant::set(db()->first('SELECT * FROM tenants WHERE id = ?', [$t1]));
    foreach ([
        'company_name' => 'Softify Demo Α.Ε.', 'company_vat' => '801234567', 'company_tax_office' => 'ΦΑΕ Αθηνών',
        'company_address' => 'Λεωφ. Κηφισίας 120, 11526 Αθήνα', 'company_phone' => '210 1234567',
        'company_email' => 'sales@softify.demo', 'company_website' => 'https://softify.demo', 'company_iban' => 'GR16 0110 1250 0000 0001 2300 695',
        'document_terms' => "Η προσφορά ισχύει για 30 ημέρες.\nΠληρωμή: 50% με την ανάθεση, 50% με την παράδοση.\nΟι τιμές δεν περιλαμβάνουν ΦΠΑ, ο οποίος αναγράφεται χωριστά.",
        'document_footer' => 'Softify Demo Α.Ε. · ΑΦΜ 801234567 · ΓΕΜΗ 123456789000',
    ] as $k => $v) {
        Tenant::setSetting($k, $v, $t1);
    }

    $teamA = db()->insert('crm_teams', ['tenant_id' => $t1, 'name' => 'Ομάδα Αθήνας', 'color' => '#6366f1']);
    $teamB = db()->insert('crm_teams', ['tenant_id' => $t1, 'name' => 'Ομάδα Θεσσαλονίκης', 'color' => '#10b981']);
    foreach ([[$teamA, $giorgos, 1], [$teamA, $nikos, 0], [$teamB, $sofia, 1], [$teamB, $antonis, 0]] as [$tm, $u, $lead]) {
        db()->insert('crm_team_members', ['team_id' => $tm, 'user_id' => $u, 'is_lead' => $lead]);
    }

    $lists = [];
    foreach (db()->all('SELECT id, list FROM crm_lists WHERE tenant_id = ?', [$t1]) as $l) {
        $lists[$l['list']][] = (int) $l['id'];
    }
    $pick = static fn (array $a) => $a[mt_rand(0, count($a) - 1)];
    $owners = [$giorgos, $sofia, $nikos, $antonis, $nikos, $antonis, $maria];

    // Προσαρμοσμένα πεδία
    db()->insert('crm_custom_fields', ['tenant_id' => $t1, 'entity' => 'contact', 'field_key' => 'linkedin', 'label' => 'LinkedIn', 'type' => 'url', 'position' => 1]);
    db()->insert('crm_custom_fields', ['tenant_id' => $t1, 'entity' => 'contact', 'field_key' => 'newsletter', 'label' => 'Newsletter', 'type' => 'checkbox', 'position' => 2, 'show_in_list' => 0]);
    db()->insert('crm_custom_fields', ['tenant_id' => $t1, 'entity' => 'company', 'field_key' => 'contract_type', 'label' => 'Τύπος σύμβασης', 'type' => 'select', 'options' => json_encode(['Ετήσια', 'Πολυετής', 'Έργο', 'Χωρίς σύμβαση'], JSON_UNESCAPED_UNICODE), 'position' => 1, 'show_in_list' => 1]);
    db()->insert('crm_custom_fields', ['tenant_id' => $t1, 'entity' => 'deal', 'field_key' => 'competitor', 'label' => 'Ανταγωνιστής', 'type' => 'text', 'position' => 1]);
    $cfContract = (int) db()->value("SELECT id FROM crm_custom_fields WHERE tenant_id = ? AND field_key = 'contract_type'", [$t1]);

    // Προϊόντα
    $products = [
        ['ERP-LIC', 'Άδεια ERP Cloud (ανά χρήστη/έτος)', 'subscription', 'χρήστης', 420, 120],
        ['CRM-LIC', 'Άδεια CRM Pro (ανά χρήστη/έτος)', 'subscription', 'χρήστης', 300, 60],
        ['IMPL-D', 'Υπηρεσίες υλοποίησης', 'service', 'ημέρα', 550, 300],
        ['TRAIN', 'Εκπαίδευση χρηστών', 'service', 'ώρα', 80, 35],
        ['SUP-G', 'Συμβόλαιο υποστήριξης Gold', 'subscription', 'έτος', 2400, 900],
        ['INT-API', 'Ανάπτυξη διασύνδεσης API', 'service', 'έργο', 3500, 1600],
        ['HW-POS', 'Τερματικό POS', 'product', 'τεμ.', 690, 480],
        ['CONS', 'Συμβουλευτικές υπηρεσίες', 'service', 'ώρα', 95, 40],
    ];
    $productRows = [];
    foreach ($products as [$sku, $name, $type, $unit, $price, $cost]) {
        $id = db()->insert('crm_products', ['tenant_id' => $t1, 'sku' => $sku, 'name' => $name, 'type' => $type, 'unit' => $unit, 'price' => $price, 'cost' => $cost, 'vat_rate' => 24]);
        $productRows[] = ['id' => $id, 'name' => $name, 'unit' => $unit, 'price' => $price];
    }

    // Εταιρείες
    $companies = [
        ['Αιγαίο Logistics Α.Ε.', 'Πειραιάς', 'Υπηρεσίες', 120, 'aigaiologistics.gr'],
        ['Ολυμπος Τρόφιμα Α.Β.Ε.Ε.', 'Λάρισα', 'Βιομηχανία', 340, 'olymposfoods.gr'],
        ['Νηρηίδες Hotels', 'Χανιά', 'Τουρισμός', 210, 'nireides-hotels.gr'],
        ['Πρότυπο Ιατρικό Κέντρο', 'Αθήνα', 'Υγεία', 85, 'protypo-iatriko.gr'],
        ['Δομή Κατασκευαστική', 'Θεσσαλονίκη', 'Κατασκευές', 60, 'domi-kat.gr'],
        ['Πολυκατάστημα Ερμής', 'Αθήνα', 'Λιανική', 450, 'ermis-stores.gr'],
        ['CodeWave Software', 'Πάτρα', 'Λογισμικό', 35, 'codewave.io'],
        ['Ελαιώνας Εξαγωγική', 'Καλαμάτα', 'Βιομηχανία', 48, 'elaionas-export.gr'],
        ['Θάλασσα Yachting', 'Ρόδος', 'Τουρισμός', 22, 'thalassa-yachting.gr'],
        ['MedTech Hellas', 'Θεσσαλονίκη', 'Υγεία', 140, 'medtech-hellas.gr'],
        ['Αστέρας Ενέργεια', 'Κοζάνη', 'Βιομηχανία', 260, 'asteras-energy.gr'],
        ['Urban Fashion IKE', 'Αθήνα', 'Λιανική', 30, 'urbanfashion.gr'],
        ['Βορράς Τεχνική', 'Θεσσαλονίκη', 'Κατασκευές', 75, 'vorras-tech.gr'],
        ['Κυκλάδες Travel', 'Σύρος', 'Τουρισμός', 18, 'cyclades-travel.gr'],
    ];
    $industryIds = db()->all("SELECT id, label FROM crm_lists WHERE tenant_id = ? AND list = 'industry'", [$t1]);
    $industryMap = array_column($industryIds, 'id', 'label');
    $companyIds = [];
    foreach ($companies as $i => [$name, $city, $ind, $emp, $web]) {
        $owner = $owners[$i % count($owners)];
        $id = db()->insert('crm_companies', [
            'tenant_id' => $t1, 'name' => $name, 'vat_number' => (string) (800000000 + mt_rand(1000000, 99999999)),
            'tax_office' => 'ΔΟΥ ' . $city, 'industry_id' => $industryMap[$ind] ?? null, 'source_id' => $pick($lists['source']),
            'email' => 'info@' . $web, 'phone' => '2' . mt_rand(10, 99) . ' ' . mt_rand(1000000, 9999999), 'website' => 'https://' . $web,
            'address' => 'Οδός ' . $pick(['Ερμού', 'Αθηνάς', 'Τσιμισκή', 'Εγνατίας', 'Πανεπιστημίου', 'Σταδίου']) . ' ' . mt_rand(1, 180),
            'city' => $city, 'postal_code' => (string) mt_rand(10431, 85100), 'employees' => $emp, 'annual_revenue' => $emp * mt_rand(40, 120) * 1000,
            'owner_id' => $owner, 'created_by' => $owner, 'created_at' => date('Y-m-d H:i:s', strtotime('-' . mt_rand(40, 330) . ' days')),
        ]);
        $companyIds[] = ['id' => $id, 'owner' => $owner, 'name' => $name];
        db()->insert('crm_custom_values', ['field_id' => $cfContract, 'entity_id' => $id, 'value' => $pick(['Ετήσια', 'Πολυετής', 'Έργο', 'Χωρίς σύμβαση'])]);
    }

    // Επαφές
    $first = ['Γιάννης', 'Κωνσταντίνος', 'Ελένη', 'Μαρία', 'Δημήτρης', 'Αναστασία', 'Νίκος', 'Κατερίνα', 'Παναγιώτης', 'Βασιλική', 'Σπύρος', 'Χριστίνα', 'Αλέξανδρος', 'Ιωάννα', 'Μιχάλης', 'Δέσποινα', 'Θοδωρής', 'Φωτεινή', 'Στέλιος', 'Αγγελική'];
    $lastM = ['Παπαδόπουλος', 'Οικονόμου', 'Γεωργίου', 'Καραγιάννης', 'Βασιλείου', 'Αντωνίου', 'Μακρής', 'Πετρίδης', 'Ζαχαρίου', 'Λαμπράκης'];
    $lastF = ['Παπαδοπούλου', 'Οικονόμου', 'Γεωργίου', 'Καραγιάννη', 'Βασιλείου', 'Αντωνίου', 'Μακρή', 'Πετρίδου', 'Ζαχαρίου', 'Λαμπράκη'];
    $female = ['Ελένη', 'Μαρία', 'Αναστασία', 'Κατερίνα', 'Βασιλική', 'Χριστίνα', 'Ιωάννα', 'Δέσποινα', 'Φωτεινή', 'Αγγελική'];
    $titles = ['CEO', 'Οικονομικός Διευθυντής', 'IT Manager', 'Υπεύθυνος Προμηθειών', 'Διευθυντής Πωλήσεων', 'COO', 'Marketing Manager', 'Λογιστής'];
    $translit = static fn (string $s) => slugify($s);
    $contactIds = [];
    $lifecycles = ['lead', 'lead', 'prospect', 'prospect', 'customer', 'customer', 'customer', 'partner', 'inactive'];
    for ($i = 0; $i < 42; $i++) {
        $fn = $first[$i % count($first)];
        $isF = in_array($fn, $female, true);
        $ln = ($isF ? $lastF : $lastM)[mt_rand(0, 9)];
        $co = $i < 34 ? $companyIds[$i % count($companyIds)] : null;
        $owner = $co ? $co['owner'] : $pick($owners);
        $domain = $co ? preg_replace('#^.*?@#', '', (string) db()->value('SELECT email FROM crm_companies WHERE id = ?', [$co['id']])) : $pick(['gmail.com', 'yahoo.gr', 'outlook.com']);
        $created = strtotime('-' . mt_rand(1, 300) . ' days');
        $id = db()->insert('crm_contacts', [
            'tenant_id' => $t1, 'company_id' => $co['id'] ?? null, 'first_name' => $fn, 'last_name' => $ln,
            'email' => $translit($fn) . '.' . $translit($ln) . $i . '@' . $domain, 'phone' => '21' . mt_rand(10000000, 99999999),
            'mobile' => '69' . mt_rand(10000000, 99999999), 'job_title' => $co ? $pick($titles) : null,
            'lifecycle' => $pick($lifecycles), 'lead_score' => mt_rand(0, 20) * 5, 'source_id' => $pick($lists['source']),
            'city' => $pick(['Αθήνα', 'Θεσσαλονίκη', 'Πάτρα', 'Ηράκλειο', 'Λάρισα', 'Βόλος']),
            'owner_id' => $owner, 'created_by' => $owner, 'created_at' => date('Y-m-d H:i:s', $created),
            'last_activity_at' => mt_rand(0, 3) ? date('Y-m-d H:i:s', strtotime('-' . mt_rand(0, 45) . ' days')) : null,
        ]);
        $contactIds[] = ['id' => $id, 'company' => $co['id'] ?? null, 'owner' => $owner, 'name' => "{$fn} {$ln}"];
        if (mt_rand(0, 2) === 0) {
            Tags::sync('contact', $id, [$pick(['VIP', 'Newsletter', 'Decision maker', 'Συνέδριο 2026', 'Upsell'])]);
        }
    }

    demo_branches($t1);

    // Ευκαιρίες
    $pipeline = (int) db()->value('SELECT id FROM crm_pipelines WHERE tenant_id = ? AND is_default = 1', [$t1]);
    $stages = db()->all('SELECT * FROM crm_stages WHERE pipeline_id = ? ORDER BY position', [$pipeline]);
    $open = array_values(array_filter($stages, static fn ($s) => $s['kind'] === 'open'));
    $won = current(array_filter($stages, static fn ($s) => $s['kind'] === 'won'));
    $lost = current(array_filter($stages, static fn ($s) => $s['kind'] === 'lost'));
    $dealTitles = ['Υλοποίηση ERP', 'Ανανέωση αδειών CRM', 'Συμβόλαιο υποστήριξης', 'Διασύνδεση e-shop', 'Εκπαίδευση προσωπικού', 'Επέκταση σε νέα καταστήματα', 'Μετάβαση στο cloud', 'POS για 12 σημεία', 'Ψηφιακός μετασχηματισμός', 'Αναβάθμιση υποδομής'];
    $dealIds = [];
    for ($i = 0; $i < 60; $i++) {
        $c = $contactIds[$i % 34];
        $co = $c['company'];
        $coName = $co ? db()->value('SELECT name FROM crm_companies WHERE id = ?', [$co]) : '';
        $roll = mt_rand(1, 100);
        $stage = $roll <= 38 ? $won : ($roll <= 52 ? $lost : $open[mt_rand(0, count($open) - 1)]);
        $created = strtotime('-' . mt_rand(5, 360) . ' days');
        $closed = $stage['kind'] !== 'open' ? min(time(), $created + mt_rand(10, 90) * 86400) : null;
        $amount = mt_rand(8, 160) * 250;
        $id = db()->insert('crm_deals', [
            'tenant_id' => $t1, 'pipeline_id' => $pipeline, 'stage_id' => $stage['id'],
            'title' => $dealTitles[$i % count($dealTitles)] . ($coName ? ' — ' . $coName : ''),
            'company_id' => $co, 'contact_id' => $c['id'], 'amount' => $amount, 'currency' => 'EUR',
            'expected_close' => date('Y-m-d', $stage['kind'] === 'open' ? strtotime('+' . mt_rand(-10, 90) . ' days') : $closed),
            'status' => $stage['kind'], 'lost_reason_id' => $stage['kind'] === 'lost' ? $pick($lists['lost_reason']) : null,
            'source_id' => $pick($lists['source']), 'priority' => $pick(['normal', 'normal', 'high', 'low']),
            'position' => $i, 'owner_id' => $c['owner'], 'created_by' => $c['owner'],
            'stage_changed_at' => date('Y-m-d H:i:s', $closed ?? strtotime('-' . mt_rand(0, 30) . ' days')),
            'closed_at' => $closed ? date('Y-m-d H:i:s', $closed) : null, 'created_at' => date('Y-m-d H:i:s', $created),
        ]);
        $dealIds[] = ['id' => $id, 'contact' => $c['id'], 'company' => $co, 'owner' => $c['owner'], 'status' => $stage['kind'], 'amount' => $amount, 'title' => $dealTitles[$i % count($dealTitles)]];
        if (mt_rand(0, 3) === 0) {
            Tags::sync('deal', $id, [$pick(['Στρατηγικός', 'Upsell', 'Δημόσιο', 'Γρήγορο κλείσιμο'])]);
        }
    }

    // Δραστηριότητες
    $subjects = [
        'call' => ['Κλήση γνωριμίας', 'Follow-up μετά την παρουσίαση', 'Επιβεβαίωση απαιτήσεων', 'Κλήση για ανανέωση'],
        'meeting' => ['Παρουσίαση λύσης', 'Workshop απαιτήσεων', 'Συνάντηση με διοίκηση', 'Demo προϊόντος'],
        'email' => ['Αποστολή τεχνικής περιγραφής', 'Αποστολή προσφοράς', 'Ευχαριστήριο email'],
        'task' => ['Ετοιμασία προσφοράς', 'Έλεγχος πιστοληπτικής ικανότητας', 'Προετοιμασία συμβολαίου', 'Ενημέρωση CRM'],
        'deadline' => ['Προθεσμία διαγωνισμού', 'Λήξη προσφοράς'],
        'note' => ['Σημείωση από συνάντηση', 'Ο πελάτης ζήτησε έκπτωση 10%', 'Ενδιαφέρον για επέκταση σε 2ο κατάστημα'],
    ];
    for ($i = 0; $i < 90; $i++) {
        $type = $pick(['call', 'call', 'meeting', 'email', 'task', 'task', 'deadline', 'note']);
        $d = $dealIds[mt_rand(0, count($dealIds) - 1)];
        $offsetH = mt_rand(-24 * 40, 24 * 21);
        $due = strtotime(date('Y-m-d H:00:00', time() + $offsetH * 3600));
        $done = $type === 'note' || ($due < time() && mt_rand(0, 4) > 0);
        db()->insert('crm_activities', [
            'tenant_id' => $t1, 'type' => $type, 'subject' => $pick($subjects[$type]),
            'body' => mt_rand(0, 2) ? null : 'Συζητήθηκαν χρονοδιάγραμμα, προϋπολογισμός και επόμενα βήματα.',
            'contact_id' => $d['contact'], 'company_id' => $d['company'], 'deal_id' => $d['id'],
            'due_at' => $type === 'note' ? null : date('Y-m-d H:i:s', $due), 'duration_min' => $type === 'meeting' ? 60 : ($type === 'call' ? 15 : null),
            'priority' => $pick(['normal', 'normal', 'high', 'low']), 'done_at' => $done ? date('Y-m-d H:i:s', min(time(), $due + 3600)) : null,
            'assigned_to' => $d['owner'], 'created_by' => $d['owner'], 'created_at' => date('Y-m-d H:i:s', min(time(), $due - 86400 * 3)),
        ]);
    }

    // Προσφορές & τιμολόγια
    $makeDoc = static function (string $type, array $deal, string $status, int $daysAgo, array $lines) use ($t1) {
        $issue = strtotime("-{$daysAgo} days");
        $number = Sequence::next($type, (int) date('Y', $issue));
        $sub = $disc = $vat = $tot = 0.0;
        $items = [];
        foreach ($lines as $pos => [$p, $qty, $discPct]) {
            $gross = round($qty * $p['price'], 2);
            $net = round($gross * (1 - $discPct / 100), 2);
            $lv = round($net * 0.24, 2);
            $sub += $gross;
            $disc += $gross - $net;
            $vat += $lv;
            $tot += $net + $lv;
            $items[] = ['product_id' => $p['id'], 'description' => $p['name'], 'quantity' => $qty, 'unit' => $p['unit'], 'unit_price' => $p['price'], 'discount_pct' => $discPct, 'vat_rate' => 24, 'line_net' => $net, 'line_vat' => $lv, 'line_total' => $net + $lv, 'position' => $pos];
        }
        $paid = $status === 'paid' ? $tot : ($status === 'partially_paid' ? round($tot / 2, 2) : 0);
        $id = db()->insert('crm_documents', [
            'tenant_id' => $t1, 'uuid' => uuid4(), 'type' => $type, 'number' => $number, 'status' => $status,
            'company_id' => $deal['company'], 'contact_id' => $deal['contact'], 'deal_id' => $deal['id'],
            'title' => $deal['title'], 'issue_date' => date('Y-m-d', $issue),
            'due_date' => date('Y-m-d', $issue + ($type === 'quote' ? 30 : 30) * 86400), 'currency' => 'EUR',
            'subtotal' => round($sub, 2), 'discount_total' => round($disc, 2), 'vat_total' => round($vat, 2), 'total' => round($tot, 2),
            'amount_paid' => $paid, 'terms' => Tenant::setting('document_terms'), 'owner_id' => $deal['owner'], 'created_by' => $deal['owner'],
            'sent_at' => $status !== 'draft' ? date('Y-m-d H:i:s', $issue) : null,
            'paid_at' => $status === 'paid' ? date('Y-m-d H:i:s', $issue + 12 * 86400) : null,
            'created_at' => date('Y-m-d H:i:s', $issue),
        ]);
        foreach ($items as $it) {
            db()->insert('crm_document_items', ['document_id' => $id] + $it);
        }
    };
    foreach (array_slice($dealIds, 0, 40) as $i => $d) {
        $lines = [[$productRows[$i % 3], mt_rand(2, 25), mt_rand(0, 2) * 5], [$productRows[3 + $i % 5], mt_rand(1, 10), 0]];
        if ($d['status'] === 'won') {
            $makeDoc('quote', $d, 'accepted', mt_rand(40, 200), $lines);
            $makeDoc('invoice', $d, $pick(['paid', 'paid', 'paid', 'partially_paid', 'issued']), mt_rand(5, 180), $lines);
        } elseif ($d['status'] === 'open') {
            $makeDoc('quote', $d, $pick(['draft', 'sent', 'sent']), mt_rand(1, 25), $lines);
        } else {
            $makeDoc('quote', $d, 'rejected', mt_rand(30, 200), $lines);
        }
    }

    // ------------------------------------------------------------ Οργανισμός 2 (για απομόνωση)
    $t2 = Tenant::create('Acme Retail Ι.Κ.Ε.', $maria, ['color' => '#f97316', 'plan' => 'starter', 'max_users' => 10]);
    db()->insert('tenant_users', ['tenant_id' => $t2, 'user_id' => $admin, 'role_id' => $role('org_owner'), 'invited_by' => $maria, 'joined_at' => now()]);
    db()->insert('tenant_users', ['tenant_id' => $t2, 'user_id' => $antonis, 'role_id' => $role('sales_rep'), 'invited_by' => $maria, 'joined_at' => now()]);
    Tenant::set(db()->first('SELECT * FROM tenants WHERE id = ?', [$t2]));
    $acmeCo = db()->insert('crm_companies', ['tenant_id' => $t2, 'name' => 'Μπακάλικο της Γειτονιάς', 'city' => 'Βόλος', 'owner_id' => $maria, 'created_by' => $maria, 'created_at' => now()]);
    foreach ([['Λευτέρης', 'Σταματίου'], ['Ρένα', 'Κουτσού'], ['Πέτρος', 'Αλεξίου']] as $i => [$fn, $ln]) {
        db()->insert('crm_contacts', ['tenant_id' => $t2, 'company_id' => $i === 0 ? $acmeCo : null, 'first_name' => $fn, 'last_name' => $ln, 'email' => slugify($fn) . "@acme-demo.gr", 'lifecycle' => 'lead', 'owner_id' => $maria, 'created_by' => $maria, 'created_at' => now()]);
    }
    $p2 = (int) db()->value('SELECT id FROM crm_pipelines WHERE tenant_id = ?', [$t2]);
    $s2 = (int) db()->value("SELECT id FROM crm_stages WHERE pipeline_id = ? AND kind = 'open' ORDER BY position LIMIT 1", [$p2]);
    db()->insert('crm_deals', ['tenant_id' => $t2, 'pipeline_id' => $p2, 'stage_id' => $s2, 'title' => 'Εξοπλισμός καταστήματος', 'company_id' => $acmeCo, 'amount' => 7800, 'owner_id' => $maria, 'created_by' => $maria, 'stage_changed_at' => now(), 'created_at' => now()]);

    demo_branches($t2);

    Tenant::set(null);
}

/** Υποκαταστήματα και χώροι για τους πελάτες ενός οργανισμού */
function demo_branches(int $tid): void
{
    $types = [];
    foreach (db()->all("SELECT id, label FROM crm_lists WHERE tenant_id = ? AND list = 'space_type'", [$tid]) as $t) {
        $types[$t['label']] = (int) $t['id'];
    }
    $plans = [
        'Γραφείο' => [['Γραφείο διοίκησης', 1, 42, 4], ['Λογιστήριο', 1, 36, 5], ['Ανοιχτό γραφείο', 2, 120, 18]],
        'Αίθουσα συσκέψεων' => [['Αίθουσα συσκέψεων Α', 1, 30, 12], ['Αίθουσα εκπαίδευσης', 2, 55, 24]],
        'Αποθήκη' => [['Κεντρική αποθήκη', 0, 380, null], ['Αποθήκη αναλωσίμων', -1, 60, null]],
        'Κατάστημα' => [['Χώρος πωλήσεων', 0, 210, 40]],
        'Server room' => [['Server room', -1, 14, null]],
        'Υποδοχή' => [['Υποδοχή', 0, 25, 6]],
        'Κουζίνα' => [['Κουζίνα προσωπικού', 1, 18, 8]],
        'Παραγωγή' => [['Γραμμή παραγωγής', 0, 640, 30]],
    ];
    $streets = ['Λεωφ. Συγγρού', 'Λεωφ. Κηφισίας', 'Λεωφ. Βουλιαγμένης', 'Εθνικής Αντιστάσεως', 'Αγίου Δημητρίου', 'Παπαναστασίου', '25ης Μαρτίου', 'Ελ. Βενιζέλου'];
    $cities = ['Αθήνα', 'Θεσσαλονίκη', 'Πάτρα', 'Ηράκλειο', 'Λάρισα', 'Βόλος', 'Ιωάννινα', 'Χαλκίδα', 'Μαρούσι', 'Πειραιάς'];
    $floorLabel = static fn (int $f) => $f < 0 ? 'Υπόγειο' : ($f === 0 ? 'Ισόγειο' : $f . 'ος');

    $companies = db()->all('SELECT id, name, address, city, postal_code, phone, email FROM crm_companies WHERE tenant_id = ? AND deleted_at IS NULL ORDER BY id', [$tid]);
    foreach ($companies as $i => $co) {
        $count = [3, 2, 4, 1, 2, 3, 1, 2][$i % 8];
        $contacts = db()->all('SELECT id FROM crm_contacts WHERE tenant_id = ? AND company_id = ? AND deleted_at IS NULL', [$tid, $co['id']]);
        for ($b = 0; $b < $count; $b++) {
            $hq = $b === 0;
            $city = $hq ? $co['city'] : $cities[($i + $b * 3) % count($cities)];
            $bid = db()->insert('crm_branches', [
                'tenant_id' => $tid, 'company_id' => $co['id'],
                'name' => $hq ? 'Κεντρικό' : 'Υποκατάστημα ' . $city,
                'code' => 'ΥΠ-' . str_pad((string) ($b + 1), 2, '0', STR_PAD_LEFT),
                'is_headquarters' => $hq ? 1 : 0,
                'address' => $hq && $co['address'] ? $co['address'] : $streets[($i + $b) % count($streets)] . ' ' . (10 + ($i * 7 + $b * 13) % 180),
                'city' => $city, 'postal_code' => $hq ? $co['postal_code'] : (string) (10000 + ($i * 977 + $b * 3331) % 75000),
                'country' => 'Ελλάδα', 'phone' => $hq ? $co['phone'] : '2' . (10 + $b) . ' ' . (4000000 + $i * 1013 + $b),
                'email' => $hq ? $co['email'] : null,
                'contact_id' => $contacts ? $contacts[$b % count($contacts)]['id'] : null,
                'opening_hours' => $b % 2 ? 'Δε–Πα 09:00–17:00' : 'Δε–Πα 08:00–16:00, Σα 09:00–14:00',
                'active' => ($i + $b) % 11 === 10 ? 0 : 1,
                'created_at' => date('Y-m-d H:i:s', strtotime('-' . (200 - $i * 5 - $b) . ' days')),
            ]);
            // Χώροι: το κεντρικό έχει περισσότερους
            $keys = array_keys($plans);
            $pick = $hq ? ['Υποδοχή', 'Γραφείο', 'Αίθουσα συσκέψεων', 'Server room', 'Κουζίνα'] : [$keys[($i + $b) % count($keys)], $keys[($i + $b + 3) % count($keys)], 'Γραφείο'];
            $pos = 0;
            foreach (array_unique($pick) as $type) {
                foreach ($plans[$type] as $k => [$name, $floor, $area, $cap]) {
                    if (!$hq && $k > 0) {
                        break;
                    }
                    db()->insert('crm_spaces', [
                        'tenant_id' => $tid, 'branch_id' => $bid, 'name' => $name, 'code' => 'Χ' . str_pad((string) ($pos + 1), 2, '0', STR_PAD_LEFT),
                        'type_id' => $types[$type] ?? null, 'floor' => $floorLabel($floor), 'area_m2' => $area, 'capacity' => $cap,
                        'position' => $pos++, 'active' => 1,
                    ]);
                }
            }
        }
    }
}

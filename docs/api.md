# SoftifyOS API v2 — Προδιαγραφές

> **Κατάσταση:** σχέδιο προς έγκριση. Τίποτα από αυτό το έγγραφο δεν έχει υλοποιηθεί ακόμη.
> Το υπάρχον `/api/v1` μένει όπως είναι μέχρι να αποφασιστεί η απόσυρσή του (βλ. §14).

## 1. Στόχοι

- **Εισαγωγή** δεδομένων από άλλα συστήματα (κυρίως ERP) σε batches: πελάτες, υποκαταστήματα, χώροι,
  επαφές, προϊόντα, ευκαιρίες, δραστηριότητες, προσφορές, τιμολόγια, πληρωμές και όλες οι λίστες.
- **Ανάγνωση** δεδομένων από το app: λίστες με φίλτρα, σταδιακός συγχρονισμός, webhooks, ροή γεγονότων.
- Ασφάλεια ανά οργανισμό, πλήρη ίχνη στην καταγραφή ενεργειών, προβλέψιμη συμπεριφορά σε σφάλματα και επαναλήψεις.

## 2. Αποφάσεις

| Θέμα | Απόφαση |
|---|---|
| Κλειδιά | **Ανά οργανισμό** («Εφαρμογές API»). Κανένα κλειδί δεν βλέπει δεδομένα άλλου οργανισμού. |
| Αναγνώριση εγγραφών | Κύριο κλειδί ο **κωδικός ERP** (`external_id` με πηγή). Για πελάτες εφεδρεία ο **ΑΦΜ**. |
| Μέγεθος batch | Παραμετρικό ανά εφαρμογή API, προεπιλογή **1000** εγγραφές. |
| Μεγάλα batch | Αυτόματη εκτέλεση στο παρασκήνιο πάνω από ένα όριο (προεπιλογή 200). |
| Εργασίες παρασκηνίου | **Cron κάθε λεπτό** στο Plesk (`php bin/worker.php`). |
| Τιμολόγια / προσφορές | Τρόποι `draft` **και** `historical`. |
| Έκδοση API | Νέο `/api/v2`. Το `/api/v1` δεν αλλάζει. |

## 3. Γενικά

- **Βάση:** `https://app2.softify.gr/api/v2`
- **Μορφή:** JSON (UTF-8). Ημερομηνίες `YYYY-MM-DD`, χρόνοι ISO 8601 με ζώνη (`2026-12-16T10:30:00+02:00`).
  Ποσά ως αριθμοί με έως 2 δεκαδικά (`1250.5`). Ποσοστά ΦΠΑ ως αριθμοί (`24`).
- **Πεδία στα αγγλικά, snake_case.** Τα μηνύματα σφαλμάτων είναι στα ελληνικά.
- **Μόνο HTTPS.** Τα αιτήματα με `http://` απορρίπτονται.

## 4. Αυθεντικοποίηση και εφαρμογές API

### 4.1 Εφαρμογή API

Ο διαχειριστής του οργανισμού δημιουργεί εφαρμογές στο **Ρυθμίσεις → API & Webhooks**. Κάθε εφαρμογή έχει:

| Πεδίο | Περιγραφή |
|---|---|
| Όνομα | π.χ. «ERP SoftOne» |
| Πηγή (`source`) | Σύντομος κωδικός για τους εξωτερικούς κωδικούς, π.χ. `erp`. Μοναδικός στον οργανισμό. |
| Δικαιώματα (scopes) | βλ. §4.3 |
| Επιτρεπόμενες IP | Προαιρετικά, λίστα IP ή CIDR |
| Λήξη | Προαιρετικά |
| Όριο κλήσεων | Αιτήματα / λεπτό (προεπιλογή 120) |
| Μέγιστο batch | Εγγραφές ανά batch (προεπιλογή 1000, μέγιστο 5000) |
| Όριο άμεσης εκτέλεσης | Πάνω από αυτό το batch τρέχει στο παρασκήνιο (προεπιλογή 200) |
| Χρήστης υπηρεσίας | Εσωτερικός χρήστης «API: Όνομα» που εμφανίζεται ως δημιουργός και στην καταγραφή ενεργειών |

### 4.2 Κλειδί

```
Authorization: Bearer sk_live_8f3K…Qw
```

- Φαίνεται **μία φορά** κατά τη δημιουργία. Αποθηκεύεται μόνο το SHA-256 και τα 4 τελευταία ψηφία.
- **Εναλλαγή χωρίς διακοπή:** νέο κλειδί, και το παλιό ισχύει για όσο ορίσεις (π.χ. 7 ημέρες).
- Ανάκληση με ένα κλικ. Κάθε δημιουργία, εναλλαγή και ανάκληση καταγράφεται (`api.key_*`, σοβαρότητα notice).

### 4.3 Δικαιώματα (scopes)

Μορφή `πόρος:read` / `πόρος:write`. Το `write` περιλαμβάνει δημιουργία, ενημέρωση και διαγραφή.

| Scope | Πόροι |
|---|---|
| `lists:read`, `lists:write` | λίστες, ετικέτες, pipelines, στάδια, δικά σου πεδία (ορισμοί) |
| `companies:read`, `companies:write` | πελάτες, υποκαταστήματα, χώροι |
| `contacts:read`, `contacts:write` | επαφές |
| `products:read`, `products:write` | προϊόντα |
| `deals:read`, `deals:write` | ευκαιρίες |
| `activities:read`, `activities:write` | δραστηριότητες |
| `quotes:read`, `quotes:write` | προσφορές |
| `invoices:read`, `invoices:write` | τιμολόγια, πληρωμές |
| `invoices:historical` | εισαγωγή ιστορικών τιμολογίων/προσφορών (ξεχωριστό, ευαίσθητο) |
| `events:read` | ροή γεγονότων, webhooks |

Τα δικαιώματα ενός αιτήματος είναι η τομή δύο πραγμάτων: των scopes της εφαρμογής και των δικαιωμάτων του ρόλου
που έχει ο χρήστης υπηρεσίας (π.χ. `crm.invoices.create`).

## 5. Μορφή απαντήσεων και σφαλμάτων

### 5.1 Επιτυχία

```json
{ "data": { "id": 1, "external_ids": { "erp": "C1023" }, "name": "Αιγαίο Logistics Α.Ε.", "…": "…" } }
```

Λίστες:

```json
{ "data": [ … ], "next_cursor": "eyJpZCI6MTAyM30", "has_more": true }
```

### 5.2 Σφάλμα (RFC 7807)

```json
{
  "type": "validation_error",
  "title": "Τα δεδομένα δεν είναι έγκυρα.",
  "status": 422,
  "errors": { "vat_number": "Ο ΑΦΜ πρέπει να έχει 9 ψηφία.", "lines.0.product": "Δεν βρέθηκε προϊόν με SKU SRV-01." },
  "request_id": "6628271f2c6f000e"
}
```

| HTTP | `type` | Πότε |
|---|---|---|
| 400 | `bad_request` | Μη έγκυρο JSON ή παράμετρος |
| 401 | `unauthorized` | Λείπει, έληξε ή ανακλήθηκε το κλειδί |
| 403 | `forbidden` | Λείπει scope ή δικαίωμα, ή μη επιτρεπτή IP |
| 404 | `not_found` | Η εγγραφή δεν υπάρχει (ή ανήκει σε άλλον οργανισμό) |
| 409 | `conflict` | Σύγκρουση κωδικού ERP/ΑΦΜ, διπλός αριθμός παραστατικού, κλειδωμένη εγγραφή |
| 412 | `precondition_failed` | Η εγγραφή άλλαξε από την έκδοση που έστειλες (`If-Match`) |
| 413 | `batch_too_large` | Batch πάνω από το όριο της εφαρμογής |
| 422 | `validation_error` | Λάθη ανά πεδίο |
| 429 | `rate_limited` | Υπέρβαση ορίου. Με `Retry-After`. |
| 500 | `server_error` | Απρόσμενο σφάλμα. Με `request_id` για αναζήτηση στην καταγραφή. |

Κάθε απάντηση έχει τις κεφαλίδες `X-Request-Id`, `X-RateLimit-Limit`, `X-RateLimit-Remaining` και `X-RateLimit-Reset`.

## 6. Αναγνώριση εγγραφών (εξωτερικοί κωδικοί)

### 6.1 Πίνακας `api_external_ids`

| Στήλη | |
|---|---|
| `tenant_id`, `entity`, `source`, `external_id` | Μοναδικός συνδυασμός |
| `entity_id` | id στο app |
| `created_at`, `updated_at` | |

Μια εγγραφή μπορεί να έχει κωδικούς από πολλές πηγές (π.χ. `erp` και `eshop`).

### 6.2 Αντικείμενο `match`

Κάθε εγγραφή batch, και κάθε αναφορά σε άλλη εγγραφή, χρησιμοποιεί **ένα** από τα:

```json
{ "id": 15 }                                   // id του app
{ "external_id": "C1023" }                     // πηγή = η πηγή της εφαρμογής
{ "external_id": "C1023", "source": "eshop" }  // ρητή πηγή
{ "afm": "099999999" }                         // μόνο για πελάτες
{ "external_id": "C1023", "afm": "099999999" } // κωδικός ERP με εφεδρεία ΑΦΜ
{ "email": "a@b.gr" }                          // μόνο για επαφές
{ "sku": "SRV-01" }                            // μόνο για προϊόντα
{ "ref": "c1" }                                // εγγραφή του ίδιου batch
```

### 6.3 Σειρά αναζήτησης για πελάτη με `external_id` + `afm`

1. Βρέθηκε ο **κωδικός ERP** → αυτή η εγγραφή.
2. Δεν βρέθηκε, αλλά ο **ΑΦΜ** ταιριάζει σε **έναν** πελάτη → αυτή η εγγραφή, και **συνδέεται** ο κωδικός ERP μαζί της.
3. Τίποτα από τα δύο → νέα εγγραφή (αν το επιτρέπει το `mode`).

Συγκρούσεις, που απορρίπτουν την εγγραφή με `409 conflict`:
- Ο κωδικός ERP δείχνει στον πελάτη Α και ο ΑΦΜ στον πελάτη Β.
- Ο ΑΦΜ ταιριάζει σε περισσότερους από έναν πελάτες χωρίς κωδικό ERP.

Αν το ERP στείλει νέο ΑΦΜ για υπάρχοντα κωδικό, ο ΑΦΜ ενημερώνεται και η αλλαγή φαίνεται στην καταγραφή.

### 6.4 Εφεδρείες ανά οντότητα

| Οντότητα | Κύριο | Εφεδρεία |
|---|---|---|
| Πελάτης | `external_id` | `afm` |
| Επαφή | `external_id` | `email` (μόνο αν είναι μοναδικό στον οργανισμό) |
| Προϊόν | `external_id` | `sku` |
| Τιμή λίστας | `external_id` | `code` ή `label` (μέσα στην ίδια λίστα) |
| Υποκατάστημα, χώρος, ευκαιρία, δραστηριότητα | `external_id` | `code` (υποκατάστημα/χώρος, μέσα στον γονέα) |
| Προσφορά, τιμολόγιο | `external_id` | `number` (μόνο για `historical`) |
| Πληρωμή | `external_id` | — |

## 7. Οντότητες και πεδία

Πεδία που λείπουν από ένα αίτημα δεν αλλάζουν. Η τιμή `null` καθαρίζει το πεδίο. Κάθε οντότητα δέχεται:
- `external_id` (για την πηγή της εφαρμογής);
- `custom: { field_key: τιμή }` για τα δικά σου πεδία;
- `tags: ["VIP", …]` όπου υπάρχουν ετικέτες (πελάτες, επαφές, ευκαιρίες). Το `tags_mode: replace | add | remove` έχει προεπιλογή `replace`.

Οι αναφορές σε λίστες δέχονται `{ "code": "…" }`, `{ "label": "…" }`, `{ "id": 3 }` ή απλό string (ονομασία).
Με `create_missing_list_values: true` (§8.2), οι τιμές που λείπουν δημιουργούνται αυτόματα.

### 7.1 Λίστες — `type: "list_value"`

Μία εγγραφή ανά τιμή. Το πεδίο `list` είναι ο τύπος: `industry`, `source`, `region`, `lost_reason`, `space_type`,
και όσες άλλες λίστες έχει το `crm_lists` (π.χ. της λειτουργίας υποκαταστημάτων και χώρων).

```json
{ "type": "list_value", "match": { "external_id": "IND-07" },
  "data": { "list": "industry", "label": "Μεταφορές", "color": "#0ea5e9", "position": 7 } }
```

Επίσης: `tag` (`name`, `color`), `pipeline` (`name`, `is_default`), `stage` (`pipeline`, `name`, `probability`,
`kind`: open/won/lost), `custom_field_option` (προσθήκη επιλογής σε πεδίο τύπου επιλογής).

### 7.2 Πελάτης — `type: "company"`

`name`*, `trade_name`, `vat_number` (ΑΦΜ), `tax_office`, `gemi_number`, `legal_form`, `email`, `phone`, `mobile`,
`website`, `address`, `city`, `postal_code`, `region`→λίστα, `country`, `industry`→λίστα, `source`→λίστα,
`employees`, `annual_revenue`, `description`, `owner`→χρήστης (`{ "email": … }`), `tags`, `custom`.
Επιλογή `refresh_registry: true`: μετά την εισαγωγή μπαίνει στην ουρά ενημέρωσης από ΑΑΔΕ/ΓΕΜΗ.

### 7.3 Υποκατάστημα — `type: "branch"`

`company`→πελάτης*, `name`*, `trade_name`, `code`, `is_headquarters`, `address`, `city`, `postal_code`, `region`→λίστα,
`country`, `lat`, `lng`, `phone`, `email`, `contact`→επαφή, `opening_hours`, `season_months` (π.χ. `[5,6,7,8,9]`),
`fee_schedule`→λίστα, `start_year`, `end_year`, `ongoing_status`→λίστα, `active`, `notes`, `custom`.

### 7.4 Χώρος — `type: "space"` (`/crm/sites`)

`branch`→υποκατάστημα*, `name`*, `trade_name`, `code`, `type`→λίστα `space_type`, `floor`, `area_m2`, `capacity`,
`season_months`, `fee_schedule`→λίστα, `start_year`, `end_year`, `ongoing_status`→λίστα, `active`, `position`, `notes`.

### 7.5 Επαφή — `type: "contact"`

`first_name`*, `last_name`, `email`, `phone`, `mobile`, `job_title`, `company`→πελάτης, `lifecycle`, `source`→λίστα,
`address`, `city`, `birthday`, `do_not_contact`, `owner`, `notes`, `tags`, `custom`.

### 7.6 Προϊόν — `type: "product"`

`sku`, `name`*, `description`, `type` (product/service), `unit`, `price`, `cost`, `vat_rate`, `active`.

### 7.7 Ευκαιρία — `type: "deal"`

`title`*, `pipeline`, `stage`* (`{ "name": … }` μέσα στο pipeline), `company`, `branch`, `contact`, `amount`, `currency`,
`probability`, `expected_close`, `status` (open/won/lost), `lost_reason`→λίστα, `source`→λίστα, `priority`,
`description`, `owner`, `tags`, `custom`.

### 7.8 Δραστηριότητα — `type: "activity"`

`type`* (call, meeting, task, email, note, visit), `subject`*, `body`, `company`, `contact`, `branch`, `deal`,
`due_at`, `duration_min`, `priority`, `done_at`, `outcome`, `assigned_to`→χρήστης.

### 7.9 Προσφορά — `type: "quote"` / Τιμολόγιο — `type: "invoice"`

Κοινά: `company`*, `branch`, `contact`, `deal`, `title`, `issue_date`, `due_date` (τιμολόγιο) ή `valid_until`
(προσφορά), `currency`, `notes`, `terms`, `owner`, `custom` και `lines`*:

```json
"lines": [
  { "product": { "sku": "SRV-01" }, "description": "Συντήρηση Ιανουαρίου", "quantity": 1, "unit": "τεμ",
    "unit_price": 1250, "discount_pct": 0, "vat_rate": 24 }
]
```

Το app υπολογίζει πάντα τα σύνολα από τις γραμμές. Αν σταλούν και `totals`, ελέγχονται με ανοχή 0,01 € και
μια διαφορά επιστρέφει `422`.

Το πεδίο `mode` του παραστατικού ορίζει έναν από δύο τρόπους:

| | `draft` (προεπιλογή) | `historical` |
|---|---|---|
| Scope | `quotes:write` / `invoices:write` | επιπλέον `invoices:historical` |
| `number` | Δεν δέχεται. Ο αριθμός δίνεται κατά την έκδοση. | **Υποχρεωτικό.** Μοναδικό ανά τύπο και σειρά (`series`). |
| `status` | `draft` | Προσφορά: `sent`, `accepted`, `rejected`, `expired`. Τιμολόγιο: `issued`, `cancelled`. Η κατάσταση πληρωμής υπολογίζεται από τις πληρωμές. |
| myDATA | Κανονική ροή όταν εκδοθεί από το app | **Ποτέ.** Προαιρετικά πεδία `mydata_mark`, `mydata_uid` αποθηκεύονται μόνο για αναφορά. |
| Αλλαγές μετά | Μέσω API, όσο είναι πρόχειρο | **Κλειδωμένο.** Επιτρέπεται μόνο προσθήκη πληρωμών. Σήμανση «Εισαγωγή» στο app. |
| Αρίθμηση app | Επηρεάζεται | Δεν επηρεάζεται |

Ένα εκδομένο τιμολόγιο του app δεν αλλάζει ποτέ μέσω API, απαντά με `409 conflict`. Ακύρωση γίνεται μόνο με την
κανονική διαδικασία του app.

### 7.10 Πληρωμή — `type: "payment"`

`invoice`→τιμολόγιο*, `date`*, `amount`*, `method` (από τους τρόπους πληρωμής των ρυθμίσεων τιμολόγησης), `reference`, `notes`.

> **Προαπαιτούμενο:** σήμερα οι πληρωμές κρατιούνται μόνο ως `amount_paid` στο παραστατικό και ως εγγραφή στην
> καταγραφή ενεργειών. Για εισαγωγή, upsert και ανάγνωση χρειάζεται νέος πίνακας `crm_payments`, και το
> `amount_paid` θα υπολογίζεται από αυτόν. Οι υπάρχουσες πληρωμές μεταφέρονται με migration.

## 8. Batch εισαγωγής

### 8.1 `POST /api/v2/batch`

```http
POST /api/v2/batch
Authorization: Bearer sk_live_…
Idempotency-Key: 0c8f6a2e-erp-2026-12-16-001
Content-Type: application/json
```

```json
{
  "mode": "upsert",
  "dry_run": false,
  "async": "auto",
  "on_error": "continue",
  "options": {
    "create_missing_list_values": true,
    "skip_automations": true,
    "skip_webhooks": false,
    "notify_url": "https://erp.example.gr/softify/callback"
  },
  "records": [
    { "type": "company", "ref": "c1", "match": { "external_id": "C1023", "afm": "099999999" },
      "data": { "name": "Αιγαίο Logistics Α.Ε.", "industry": "Μεταφορές", "tags": ["VIP"] } },
    { "type": "branch", "ref": "b1", "match": { "external_id": "BR-12" },
      "data": { "company": { "ref": "c1" }, "name": "Αποθήκη Ασπρόπυργου", "city": "Ασπρόπυργος" } },
    { "type": "space", "match": { "external_id": "SP-7" },
      "data": { "branch": { "ref": "b1" }, "name": "Αίθουσα Β", "type": "Γραφείο", "area_m2": 120 } },
    { "type": "invoice", "match": { "external_id": "INV-24-0042" },
      "data": { "mode": "historical", "number": "ΤΠΥ-0042", "series": "ΤΠΥ", "status": "issued",
                "issue_date": "2024-03-01", "company": { "ref": "c1" },
                "lines": [ { "product": { "sku": "SRV-01" }, "quantity": 1, "unit_price": 1250, "vat_rate": 24 } ] } },
    { "type": "payment", "match": { "external_id": "PAY-9911" },
      "data": { "invoice": { "external_id": "INV-24-0042" }, "date": "2024-03-20", "amount": 1550, "method": "bank" } }
  ]
}
```

### 8.2 Παράμετροι

| Πεδίο | Τιμές | Περιγραφή |
|---|---|---|
| `mode` | `upsert` (προεπιλογή), `create`, `update` | Ισχύει για όλες τις εγγραφές. Μια εγγραφή μπορεί να έχει δικό της `mode`. |
| `dry_run` | `false` | Πλήρης έλεγχος χωρίς εγγραφή στη βάση. Επιστρέφει τι **θα** γινόταν. |
| `async` | `auto`, `true`, `false` | `auto`: στο παρασκήνιο πάνω από το όριο της εφαρμογής. `false` πάνω από το όριο → `413`. |
| `on_error` | `continue`, `stop` | `stop`: σταματά στο πρώτο λάθος (οι προηγούμενες εγγραφές μένουν). |
| `atomic` | `false` | `true`: όλα ή τίποτα (μία συναλλαγή). Μόνο σε άμεση εκτέλεση. |
| `options.create_missing_list_values` | `false` | Δημιουργεί τιμές λιστών, ετικέτες και στάδια που λείπουν. |
| `options.skip_automations` | `false` | Δεν τρέχουν αυτοματισμοί για αυτές τις αλλαγές. |
| `options.skip_webhooks` | `false` | Δεν στέλνονται webhooks ανά εγγραφή. Το `import.completed` στέλνεται πάντα. |
| `options.notify_url` | — | Προαιρετικό: κλήση στο τέλος εργασίας παρασκηνίου (υπογεγραμμένη όπως τα webhooks). |

### 8.3 Σειρά εκτέλεσης

Το app ταξινομεί τις εγγραφές με βάση τις εξαρτήσεις τους. Μέσα σε κάθε επίπεδο κρατά τη σειρά αποστολής.

```
list_value, tag, pipeline, stage → company → branch → space → contact → product
→ deal → activity → quote → invoice → payment
```

Μια αναφορά `{ "ref": … }` πρέπει να δείχνει σε εγγραφή του ίδιου batch. Αν εκείνη αποτύχει, όσες εξαρτώνται από αυτήν
παίρνουν `status: "skipped"` με αιτιολογία.

### 8.4 Απάντηση (άμεση εκτέλεση) — `200`

```json
{
  "batch_id": "bt_01JF…",
  "dry_run": false,
  "summary": { "total": 5, "created": 3, "updated": 1, "unchanged": 0, "failed": 1, "skipped": 0 },
  "results": [
    { "index": 0, "ref": "c1", "type": "company", "status": "updated", "id": 1, "matched_by": "afm",
      "changes": { "phone": { "from": "2100000000", "to": "2107273336" } } },
    { "index": 3, "type": "invoice", "status": "error",
      "error": { "type": "conflict", "title": "Υπάρχει ήδη τιμολόγιο ΤΠΥ-0042." } }
  ]
}
```

- `status`: `created`, `updated`, `unchanged`, `error`, `skipped`.
- `matched_by`: `id`, `external_id`, `afm`, `email`, `sku`, `code`, `ref`.
- `changes` περιέχει μόνο τα πεδία που άλλαξαν (ίδιος μηχανισμός με την καταγραφή ενεργειών).

### 8.5 Εκτέλεση στο παρασκήνιο — `202`

```json
{ "import_id": "im_01JF…", "status": "queued", "total": 1000,
  "links": { "self": "/api/v2/imports/im_01JF…", "results": "/api/v2/imports/im_01JF…/results" } }
```

- `GET /api/v2/imports/{id}` → `status` (`queued`, `running`, `completed`, `failed`, `cancelled`), πρόοδος, `summary`.
- `GET /api/v2/imports/{id}/results?status=error&cursor=…` → αποτελέσματα ανά εγγραφή (σελιδοποιημένα).
- `POST /api/v2/imports/{id}/cancel` → σταματά μετά το τρέχον κομμάτι.
- Το worker επεξεργάζεται κομμάτια των 100 εγγραφών, με όριο χρόνου ανά εκτέλεση. Μια εργασία συνεχίζει από εκεί
  που σταμάτησε, ακόμη κι αν κοπεί.
- Τα αποτελέσματα κρατιούνται **30 ημέρες**.
- Στο app: **Ρυθμίσεις → API & Webhooks → Εισαγωγές**, με πρόοδο, λάθη ανά γραμμή και λήψη των λαθών σε CSV.

### 8.6 `Idempotency-Key`

- Προαιρετικό σε κάθε `POST`, `PUT` και `PATCH`. Συνιστάται σε κάθε batch.
- Ίδιο κλειδί και ίδιο σώμα μέσα σε 24 ώρες → επιστρέφεται η **ίδια** απάντηση χωρίς νέα εκτέλεση.
- Ίδιο κλειδί με **διαφορετικό** σώμα → `409 conflict`.

## 9. Απλά endpoints ανά πόρο

Για μεμονωμένες εγγραφές και για ανάγνωση. Πόροι: `companies`, `branches`, `spaces`, `contacts`, `products`, `deals`,
`activities`, `quotes`, `invoices`, `payments`, `lists/{list}`, `tags`, `pipelines`, `stages`, `custom-fields`, `users` (μόνο ανάγνωση).

| Μέθοδος | Διαδρομή | |
|---|---|---|
| `GET` | `/{πόρος}` | Λίστα (§10) |
| `GET` | `/{πόρος}/{id}` | Μία εγγραφή |
| `GET` | `/{πόρος}/by-external/{external_id}` | Με κωδικό της πηγής της εφαρμογής (`?source=` για άλλη πηγή) |
| `POST` | `/{πόρος}` | Δημιουργία |
| `PUT` | `/{πόρος}/by-external/{external_id}` | Upsert με κωδικό ERP |
| `PATCH` | `/{πόρος}/{id}` | Μερική ενημέρωση. Προαιρετικά `If-Match: "<version>"`. |
| `DELETE` | `/{πόρος}/{id}` | Διαγραφή (στον κάδο, όπου υπάρχει) |

Επιπλέον: `POST /deals/{id}/move` (στάδιο), `POST /activities/{id}/complete`, `POST /invoices/{id}/issue` (έκδοση
πρόχειρου, με το scope `invoices:write` και το δικαίωμα `crm.invoices.issue`).

Κάθε εγγραφή επιστρέφει `version` (αριθμός που αυξάνεται σε κάθε αλλαγή) για το `If-Match`.

## 10. Ανάγνωση και συγχρονισμός

### 10.1 Λίστες

```
GET /api/v2/companies?updated_since=2026-12-15T00:00:00Z&city=Αθήνα&tag=VIP&sort=-updated_at&limit=200&cursor=…
    &fields=id,name,vat_number,external_ids&include=owner,branches
```

| Παράμετρος | |
|---|---|
| `limit` | 1–500, προεπιλογή 100 |
| `cursor` | Από το `next_cursor` της προηγούμενης σελίδας. Δεν χάνει και δεν διπλασιάζει εγγραφές όταν υπάρχουν αλλαγές στο μεταξύ. |
| `sort` | `updated_at`, `created_at`, `name`, `id`. Το `-` σημαίνει φθίνουσα σειρά. |
| `updated_since` | Μόνο όσα άλλαξαν μετά από τη στιγμή αυτή (για σταδιακό συγχρονισμό) |
| `include_deleted` | `true`: επιστρέφει και διαγραμμένες εγγραφές με `deleted_at` (για συγχρονισμό διαγραφών) |
| `fields` | Μόνο αυτά τα πεδία |
| `include` | Σχετικές εγγραφές στην ίδια απάντηση (π.χ. `company`, `owner`, `lines`, `payments`, `branches`, `spaces`) |
| φίλτρα | Ανά πόρο, π.χ. `status`, `owner`, `company`, `stage`, `type`, `issue_date_from`, `issue_date_to`, `q` (αναζήτηση) |

**Συνιστώμενη ροή συγχρονισμού:** κρατάς το `updated_at` της τελευταίας εγγραφής που πήρες. Την επόμενη φορά ζητάς
`updated_since=<αυτό> & include_deleted=true & sort=updated_at`.

### 10.2 Ροή γεγονότων — `GET /api/v2/events`

```
GET /api/v2/events?after=evt_01JF…&types=company.updated,invoice.issued&limit=200
```

Εναλλακτική στα webhooks: όποιος δεν μπορεί να δέχεται κλήσεις ρωτά κατά διαστήματα. Τα γεγονότα κρατιούνται 30 ημέρες.
Έχουν την ίδια μορφή με τα webhooks (§11.3).

## 11. Webhooks v2

### 11.1 Ρύθμιση

Ανά οργανισμό, από το **Ρυθμίσεις → API & Webhooks** ή μέσω `/api/v2/webhooks`. Για κάθε webhook ορίζονται το URL, τα
γεγονότα (ή `*`), το μυστικό υπογραφής και προαιρετικά φίλτρα (π.χ. μόνο συγκεκριμένο pipeline).

### 11.2 Γεγονότα

| Ομάδα | Γεγονότα |
|---|---|
| Πελάτες | `company.created`, `company.updated`, `company.deleted`, `branch.*`, `space.*` |
| Επαφές | `contact.created`, `contact.updated`, `contact.deleted` |
| Ευκαιρίες | `deal.created`, `deal.updated`, `deal.stage_changed`, `deal.won`, `deal.lost`, `deal.deleted` |
| Δραστηριότητες | `activity.created`, `activity.completed`, `visit.checked_in`, `visit.checked_out` |
| Προσφορές | `quote.created`, `quote.sent`, `quote.accepted`, `quote.rejected` |
| Τιμολόγια | `invoice.created`, `invoice.issued`, `invoice.cancelled`, `payment.recorded`, `invoice.paid` |
| Λίστες | `list_value.created`, `list_value.updated` |
| Σύστημα | `import.completed`, `import.failed` |

### 11.3 Μορφή

```http
POST https://erp.example.gr/softify/webhook
Content-Type: application/json
X-Softify-Event: company.updated
X-Softify-Delivery: dlv_01JF…
X-Softify-Signature: t=1797450000,v1=5f2b…c9
```

```json
{
  "id": "evt_01JF…",
  "type": "company.updated",
  "created_at": "2026-12-16T21:18:51+02:00",
  "tenant": { "id": 1, "name": "Softify Digital EE" },
  "actor": { "type": "user", "id": 1, "name": "Διαχειριστής Συστήματος" },
  "data": { "id": 1, "external_ids": { "erp": "C1023" }, "name": "Αιγαίο Logistics Α.Ε.", "…": "…" },
  "changes": { "phone": { "from": "2100000000", "to": "2107273336" } }
}
```

- **Υπογραφή:** `v1 = HMAC-SHA256(secret, t + "." + σώμα)`. Ο παραλήπτης απορρίπτει υπογραφές με `t` παλαιότερο
  από 5 λεπτά.
- **Αναγνωριστικό:** ο παραλήπτης αγνοεί διπλά με βάση το `id`. Η παράδοση γίνεται «τουλάχιστον μία φορά».
- **Βρόχοι:** όταν η αλλαγή έγινε από εφαρμογή API, το `actor` είναι `{ "type": "api", "app": "ERP SoftOne" }`, ώστε το ERP
  να αγνοεί τις δικές του αλλαγές. Υπάρχει και επιλογή «να μη στέλνονται στην εφαρμογή που τις προκάλεσε».

### 11.4 Παράδοση και επαναλήψεις

- Ουρά (`api_webhook_queue`) που επεξεργάζεται το worker. Χρονικό όριο απάντησης παραλήπτη 10″.
- Επιτυχία = HTTP 2xx. Αλλιώς ακολουθούν επαναλήψεις σε **1′, 5′, 30′, 2ω, 6ω, 12ω, 24ω**.
- Μετά από 50 συνεχόμενες αποτυχίες το webhook απενεργοποιείται και ειδοποιείται ο διαχειριστής.
- Ιστορικό παραδόσεων για 30 ημέρες, με κουμπιά «ξαναστείλε» και «αποστολή δοκιμής».

## 12. Όρια, ασφάλεια, ίχνη

- **Όριο κλήσεων** ανά κλειδί (προεπιλογή 120/λεπτό). Ένα batch μετρά ως 1 κλήση. Κατά την υπέρβαση: `429` με `Retry-After`.
- **IP allowlist** ανά εφαρμογή.
- **Ιστορικό κλήσεων** (`api_requests`): εφαρμογή, μέθοδος, διαδρομή, κατάσταση, διάρκεια, IP, `request_id`, μέγεθος.
  Κρατιέται 30 ημέρες. Τα σώματα δεν αποθηκεύονται, μόνο σε σφάλματα και περικομμένα στα 4 KB.
- **Καταγραφή ενεργειών:** κάθε αλλαγή καταγράφεται όπως σήμερα, με χρήστη «API: Όνομα εφαρμογής» και
  `request_id`/`batch_id`. Για κάθε batch γράφεται και μία συνοπτική εγγραφή `api.batch` με τα σύνολα.
- Τα μυστικά (κλειδιά, μυστικά webhooks) δεν επιστρέφονται ποτέ μέσω API και κρύβονται στην καταγραφή.

## 13. Εργασίες παρασκηνίου (cron)

```
* * * * *  /opt/plesk/php/8.3/bin/php /var/www/vhosts/softify.gr/app2.softify.gr/bin/worker.php
```

Σε κάθε εκτέλεση, με κλείδωμα ώστε να μην τρέχουν δύο ταυτόχρονα και με όριο ~50″:
1. κομμάτια από εισαγωγές σε αναμονή;
2. ουρά webhooks (αποστολές και επαναλήψεις);
3. μία φορά την ημέρα, καθαρισμός παλαιών αποτελεσμάτων, ιστορικού κλήσεων, γεγονότων και κλειδιών idempotency.

Το worker μπορεί να εκτελεί αργότερα και τις υπάρχουσες μαζικές εργασίες ΑΑΔΕ/ΓΕΜΗ.

## 14. Τεκμηρίωση και συμβατότητα

- `GET /api/v2/openapi.json`: περιγραφή OpenAPI 3.1.
- Σελίδα **/developers** στο app (στα ελληνικά), με παραδείγματα curl και PHP.
- Το `/api/v1` και τα προσωπικά κλειδιά `sft_` συνεχίζουν να λειτουργούν χωρίς αλλαγές. Θα αποφασιστεί ξεχωριστά
  αν και πότε θα αποσυρθούν (με ειδοποίηση τουλάχιστον 3 μηνών).

## 15. Νέοι πίνακες (επισκόπηση)

| Πίνακας | Σκοπός |
|---|---|
| `api_apps` | Εφαρμογές API ανά οργανισμό (ρυθμίσεις, scopes, όρια, χρήστης υπηρεσίας) |
| `api_keys` | Κλειδιά (hash, 4 τελευταία, λήξη, παλιό κλειδί σε περίοδο εναλλαγής) |
| `api_external_ids` | Εξωτερικοί κωδικοί ανά οντότητα και πηγή |
| `api_idempotency` | Κλειδιά idempotency με αποθηκευμένη απάντηση (24ω) |
| `api_imports`, `api_import_items` | Εργασίες batch στο παρασκήνιο και αποτελέσματα ανά εγγραφή |
| `api_requests` | Ιστορικό κλήσεων |
| `api_events` | Ροή γεγονότων (30 ημέρες) |
| `api_webhooks`, `api_webhook_queue` | Webhooks v2 και ουρά παράδοσης (αντικαθιστούν τα `crm_webhooks` με μεταφορά) |
| `crm_payments` | Πληρωμές τιμολογίων (§7.10) |
| — | Στήλη `version` στις κύριες οντότητες. Στήλες `import_mode`, `mydata_mark`, `series` στο `crm_documents`. |

Όλα με idempotent migrations στο `database/migrate.php`.

## 16. Φάσεις υλοποίησης

| Φάση | Περιεχόμενο | Αποτέλεσμα |
|---|---|---|
| **1. Θεμέλια** | `api_apps`/`api_keys`, scopes, όριο κλήσεων, IP, ιστορικό κλήσεων, σφάλματα RFC 7807, `external_ids`, `Idempotency-Key`, οθόνη «API & Webhooks» (κλειδιά, ιστορικό) | Ασφαλής πρόσβαση ανά οργανισμό |
| **2. Batch κύριων δεδομένων** | `POST /batch` (άμεσο, `dry_run`, `atomic`, `ref`, ταξινόμηση): λίστες, ετικέτες, πελάτες, υποκαταστήματα, χώροι, επαφές, προϊόντα | Μεταφορά πελατολογίου από το ERP |
| **3. Παρασκήνιο** | `bin/worker.php` + cron, `api_imports`, `async: auto`, οθόνη Εισαγωγές, λάθη σε CSV | Batch 1000+ χωρίς χρονικά όρια |
| **4. Εμπορικά** | Ευκαιρίες, δραστηριότητες, προσφορές/τιμολόγια `draft` + `historical`, `crm_payments` + migration | Ιστορικό πωλήσεων και εισπράξεων |
| **5. Ανάγνωση** | Endpoints ανά πόρο, σελιδοποίηση με cursor, `updated_since`, `include_deleted`, `fields`/`include`, `version`/`If-Match` | Συγχρονισμός προς το ERP |
| **6. Γεγονότα** | `api_events`, `/events`, webhooks v2 με ουρά και επαναλήψεις, μεταφορά υπαρχόντων webhooks | Ειδοποιήσεις σε πραγματικό χρόνο |
| **7. Τεκμηρίωση** | OpenAPI, σελίδα /developers, παραδείγματα | Αυτοεξυπηρέτηση για developers |

Κάθε φάση παραδίδεται και ανεβαίνει ξεχωριστά, με δοκιμές σε τοπική βάση `test_%`.

## 17. Ανοιχτά ερωτήματα

1. **Σειρές αρίθμησης:** τα ιστορικά τιμολόγια του ERP έχουν σειρές (π.χ. ΤΠΥ, ΤΔΑ). Θα κρατάμε τη σειρά ως ξεχωριστό πεδίο,
   ή αρκεί ο πλήρης αριθμός ως κείμενο;
2. **Διαγραφές από το ERP:** όταν μια εγγραφή διαγράφεται στο ERP, θα στέλνεται `DELETE`, ή αρκεί `active: false` (απενεργοποίηση);
3. **Υπεύθυνος (owner):** στις εισαγωγές, ο υπεύθυνος θα αναγνωρίζεται με το email του χρήστη, ή χρειάζεται και κωδικός πωλητή του ERP;
4. **Το υπάρχον `/api/v1`:** το χρησιμοποιεί σήμερα κάποιο σύστημα;

# SoftifyOS CRM — αρχιτεκτονική & κανόνες

Το CRM είναι **multi-tenant** ενότητα του SoftifyOS (καθαρό PHP 8.1+, MySQL/MariaDB, χωρίς frameworks/CDN).

## Multi-tenancy
- `tenants` = οργανισμοί. `tenant_users` = μέλη, με **ρόλο ανά οργανισμό** (`role_id`).
- Τρέχων οργανισμός: `App\Core\Tenant::current()` / `tenant_id()` (session, API token δεμένο σε οργανισμό, ή header `X-Tenant`).
- Το `Gate` προσθέτει αυτόματα τον ρόλο μέλους του τρέχοντος οργανισμού στους καθολικούς ρόλους του χρήστη.
  Άρα `can('crm.deals.edit')` απαντά για τον τρέχοντα οργανισμό.
- Ρυθμίσεις οργανισμού: `Tenant::setting($key)` / `tenant_setting($key)` (βλ. `Tenant::DEFAULTS`).
- **ΚΑΘΕ query σε πίνακα crm_* φιλτράρει με `tenant_id = ?`** (`$this->tid()` στους controllers).
  Οι πίνακες-παιδιά χωρίς tenant_id (crm_document_items, crm_custom_values, crm_taggables, crm_team_members,
  crm_webhook_deliveries, crm_automation_logs) προσπελαύνονται μόνο μέσω γονέα που ελέγχθηκε για tenant.

## Ορατότητα (data scope)
`App\Crm\Scope`: `crm.scope.all` → όλα, `crm.scope.team` → δικά μου + της ομάδας μου, αλλιώς μόνο δικά μου.
Εγγραφές χωρίς υπεύθυνο είναι ορατές σε όλους.
```php
[$sql, $params] = $this->scope('d.owner_id');           // σε WHERE
$row = $this->findScoped('crm_deals', (int) $id);       // 404 αν δεν ανήκει/δεν φαίνεται
```
Δραστηριότητες: `$this->scope('a.assigned_to', 'a.created_by')`.

## Controllers (app/Controllers/Crm/*, extends CrmController)
- `tid()`, `scope()`, `findScoped()`, `validateWithFields($rules, $entity)` (πεδία + custom fields),
  `memberOrNull($userId)`, `relatedOrNull($table, $id)`, `validate()`, `authorize()`, `paginate()`, `csv()`.
- Μετά από create/update/delete/αλλαγή κατάστασης:
  `Audit::log('crm.deal_updated', 'Περιγραφή', 'deal', $id, ['changes' => $changes])` (entity_type: contact|company|deal|activity|quote|invoice|product)
  και `Events::emit('deal.updated', 'deal', $id, $payloadRow, $changes)` (βλ. `App\Crm\Events::EVENTS`).
- Validator κανόνες: required, nullable, email, min, max, in, integer, between, date, datetime, numeric (δέχεται 1.234,56), url, color, ...
  Δεκαδικά από φόρμα: `parse_decimal($value)`.
- Routes: ένα αρχείο ανά ενότητα στο `app/routes/NN_name.php`, middleware `['auth', 'tenant', 'can:perm1,perm2']`.
  Router: `get/post/patch/delete`. Στατικά paths (π.χ. `/export`) ΠΡΙΝ από `/{id}`.

## Κοινά εργαλεία
- `App\Crm\CustomFields` (fields, valuesFor, formHtml, display, save, validate), `App\Crm\Tags` (sync, forEntities, chips, filterSql),
  `App\Crm\Lists` (source|industry|lost_reason: get, label, badge, valid), `App\Crm\Timeline` (activities, history),
  `App\Crm\Sequence::next('quote'|'invoice')`, `App\Crm\Automations`, `App\Crm\Webhooks`, `App\Crm\Events`.
- Helpers (app/crm_helpers.php): `money()`, `money_short()`, `number_el()`, `parse_decimal()`, `color_badge()`, `lifecycle_badge()`,
  `activity_types()`, `activity_icon()`, `priority_badge()`, `document_statuses()`, `document_status_badge()`,
  `tenant_members()`, `owner_options()`, `owner_chip()`, `list_options()`, `due_label()`, `lookup_field()`, `tags_field()`.
- Γενικά helpers: `e()`, `url()`, `icon()`, `avatar()`, `format_date()`, `time_ago()`, `pagination()`, `sort_link()`, `csrf_field()`, `old()`, `field_error()`, `invalid()`.

## Views
- `app/Views/crm/<module>/*.php`, layout `layouts/app`, ελληνικό UI, `e()` παντού.
- Κοινά partials: `crm/partials/activity_panel` (links + timeline), `activity_item`, `deal_list`, `document_list`, `history`.
- Υπάρχοντα CSS components: page-header, card(-header/-body/-footer), grid-2/3/4/3-1/1-2, form-grid, field, input, btn(-primary/-ghost/-danger/-sm),
  badge(-success/...), table/table-wrap, toolbar, search-box, segmented, tabs (data-tabs/data-tab/data-panel), modal (data-modal-open="#id"),
  dropdown (data-dropdown/data-dropdown-toggle), empty, kv, mini-stats, stat, timeline, switch-row/switch, chips, bulk-bar, pagination.
  CRM: cbadge, tag, owner-chip, record-hero, activity-list, lookup, kpi-grid, progress, money.
- Επιβεβαίωση: `data-confirm="..."` σε κουμπί submit. Toasts: `Session::toast('success', '...')` ή `CRM.toast()`.
- Ενότητα CSS/JS: `public/assets/css/modules/NN-name.css`, `public/assets/js/modules/NN-name.js` (φορτώνονται αυτόματα).
  JS: `window.CRM = { api(url,{method,body,json}), esc, money, debounce, toast, $, $$, initLookup }`.

## Ασφάλεια
CSRF σε κάθε φόρμα (`csrf_field()`), έλεγχος δικαιωμάτων σε route ΚΑΙ στα κουμπιά των views, ποτέ εμπιστοσύνη σε ποσά/σύνολα από τον client,
έλεγχος ότι κάθε συσχετισμένο id (company_id, contact_id, stage_id, user) ανήκει στον τρέχοντα οργανισμό.

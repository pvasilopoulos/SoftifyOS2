-- =====================================================================
--  SoftifyOS CRM — Multi-tenant schema
--  Κάθε πίνακας CRM έχει tenant_id: τα δεδομένα κάθε οργανισμού είναι
--  πλήρως απομονωμένα. Όλα τα queries φιλτράρουν με tenant_id.
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS crm_nav_menus;
DROP TABLE IF EXISTS crm_nav_prefs;
DROP TABLE IF EXISTS crm_list_views;
DROP TABLE IF EXISTS crm_webhook_deliveries;
DROP TABLE IF EXISTS crm_webhooks;
DROP TABLE IF EXISTS crm_automation_logs;
DROP TABLE IF EXISTS crm_automations;
DROP TABLE IF EXISTS crm_document_items;
DROP TABLE IF EXISTS crm_documents;
DROP TABLE IF EXISTS crm_sequences;
DROP TABLE IF EXISTS crm_products;
DROP TABLE IF EXISTS crm_activities;
DROP TABLE IF EXISTS crm_deals;
DROP TABLE IF EXISTS crm_stages;
DROP TABLE IF EXISTS crm_pipelines;
DROP TABLE IF EXISTS crm_custom_values;
DROP TABLE IF EXISTS crm_custom_fields;
DROP TABLE IF EXISTS crm_taggables;
DROP TABLE IF EXISTS crm_tags;
DROP TABLE IF EXISTS crm_contacts;
DROP TABLE IF EXISTS crm_spaces;
DROP TABLE IF EXISTS crm_branches;
DROP TABLE IF EXISTS crm_companies;
DROP TABLE IF EXISTS crm_lists;
DROP TABLE IF EXISTS crm_team_members;
DROP TABLE IF EXISTS crm_teams;
DROP TABLE IF EXISTS tenant_settings;
DROP TABLE IF EXISTS tenant_users;
DROP TABLE IF EXISTS tenants;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Οργανισμοί (tenants)
-- ---------------------------------------------------------------------
CREATE TABLE tenants (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid        CHAR(36)     NOT NULL,
    name        VARCHAR(150) NOT NULL,
    slug        VARCHAR(80)  NOT NULL,
    status      ENUM('active','suspended') NOT NULL DEFAULT 'active',
    plan        VARCHAR(30)  NOT NULL DEFAULT 'pro',
    color       CHAR(7)      NOT NULL DEFAULT '#6366f1',
    max_users   INT UNSIGNED NULL,
    owner_id    INT UNSIGNED NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at  DATETIME     NULL,
    UNIQUE KEY uq_tenants_uuid (uuid),
    UNIQUE KEY uq_tenants_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Μέλη οργανισμού. role_id = ρόλος του χρήστη ΜΟΝΟ μέσα σε αυτόν τον οργανισμό.
CREATE TABLE tenant_users (
    tenant_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    role_id     INT UNSIGNED NULL,
    is_owner    TINYINT(1)   NOT NULL DEFAULT 0,
    invited_by  INT UNSIGNED NULL,
    joined_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, user_id),
    KEY idx_tu_user (user_id),
    CONSTRAINT fk_tu_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_tu_user   FOREIGN KEY (user_id)   REFERENCES users (id)   ON DELETE CASCADE,
    CONSTRAINT fk_tu_role   FOREIGN KEY (role_id)   REFERENCES roles (id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_settings (
    tenant_id   INT UNSIGNED NOT NULL,
    `key`       VARCHAR(100) NOT NULL,
    value       TEXT         NULL,
    PRIMARY KEY (tenant_id, `key`),
    CONSTRAINT fk_ts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Ομάδες πωλήσεων (για ορατότητα "ομάδας")
-- ---------------------------------------------------------------------
CREATE TABLE crm_teams (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(100) NOT NULL,
    color       CHAR(7)      NOT NULL DEFAULT '#6366f1',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_team_tenant (tenant_id),
    CONSTRAINT fk_team_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_team_members (
    team_id     INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    is_lead     TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (team_id, user_id),
    KEY idx_tm_user (user_id),
    CONSTRAINT fk_tm_team FOREIGN KEY (team_id) REFERENCES crm_teams (id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Παραμετρικές λίστες ανά οργανισμό: source, industry, lost_reason
-- ---------------------------------------------------------------------
CREATE TABLE crm_lists (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    list        VARCHAR(30)  NOT NULL,
    label       VARCHAR(100) NOT NULL,
    color       CHAR(7)      NOT NULL DEFAULT '#64748b',
    position    INT          NOT NULL DEFAULT 0,
    KEY idx_list (tenant_id, list, position),
    CONSTRAINT fk_list_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Εταιρείες & Επαφές
-- ---------------------------------------------------------------------
CREATE TABLE crm_companies (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    name         VARCHAR(190) NOT NULL,
    vat_number   VARCHAR(30)  NULL,
    tax_office   VARCHAR(100) NULL,
    industry_id  INT UNSIGNED NULL,
    source_id    INT UNSIGNED NULL,
    email        VARCHAR(190) NULL,
    phone        VARCHAR(40)  NULL,
    website      VARCHAR(190) NULL,
    address      VARCHAR(190) NULL,
    city         VARCHAR(100) NULL,
    postal_code  VARCHAR(20)  NULL,
    country      VARCHAR(80)  NULL DEFAULT 'Ελλάδα',
    employees    INT UNSIGNED NULL,
    annual_revenue DECIMAL(14,2) NULL,
    description  TEXT         NULL,
    owner_id     INT UNSIGNED NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at   DATETIME     NULL,
    KEY idx_co_tenant (tenant_id, deleted_at),
    KEY idx_co_owner (tenant_id, owner_id),
    KEY idx_co_name (tenant_id, name),
    CONSTRAINT fk_co_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Υποκαταστήματα πελάτη (εγκαταστάσεις) και χώροι ανά υποκατάστημα
CREATE TABLE crm_branches (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    company_id   INT UNSIGNED NOT NULL,
    name         VARCHAR(150) NOT NULL,
    code         VARCHAR(40)  NULL,
    is_headquarters TINYINT(1) NOT NULL DEFAULT 0,
    address      VARCHAR(190) NULL,
    city         VARCHAR(100) NULL,
    postal_code  VARCHAR(20)  NULL,
    region       VARCHAR(100) NULL,
    country      VARCHAR(80)  NULL DEFAULT 'Ελλάδα',
    phone        VARCHAR(40)  NULL,
    email        VARCHAR(190) NULL,
    contact_id   INT UNSIGNED NULL,
    opening_hours VARCHAR(190) NULL,
    notes        TEXT         NULL,
    active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at   DATETIME     NULL,
    KEY idx_br_company (tenant_id, company_id, deleted_at),
    KEY idx_br_city (tenant_id, city),
    CONSTRAINT fk_br_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_br_company FOREIGN KEY (company_id) REFERENCES crm_companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_spaces (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    branch_id    INT UNSIGNED NOT NULL,
    name         VARCHAR(150) NOT NULL,
    code         VARCHAR(40)  NULL,
    type_id      INT UNSIGNED NULL,
    floor        VARCHAR(20)  NULL,
    area_m2      DECIMAL(10,2) NULL,
    capacity     INT UNSIGNED NULL,
    notes        TEXT         NULL,
    active       TINYINT(1)   NOT NULL DEFAULT 1,
    position     INT          NOT NULL DEFAULT 0,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at   DATETIME     NULL,
    KEY idx_sp_branch (tenant_id, branch_id, deleted_at),
    CONSTRAINT fk_sp_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_sp_branch FOREIGN KEY (branch_id) REFERENCES crm_branches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_contacts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    company_id   INT UNSIGNED NULL,
    first_name   VARCHAR(100) NOT NULL,
    last_name    VARCHAR(100) NULL,
    email        VARCHAR(190) NULL,
    phone        VARCHAR(40)  NULL,
    mobile       VARCHAR(40)  NULL,
    job_title    VARCHAR(100) NULL,
    lifecycle    ENUM('lead','prospect','customer','partner','inactive') NOT NULL DEFAULT 'lead',
    lead_score   SMALLINT     NOT NULL DEFAULT 0,
    source_id    INT UNSIGNED NULL,
    address      VARCHAR(190) NULL,
    city         VARCHAR(100) NULL,
    birthday     DATE         NULL,
    notes        TEXT         NULL,
    do_not_contact TINYINT(1) NOT NULL DEFAULT 0,
    owner_id     INT UNSIGNED NULL,
    created_by   INT UNSIGNED NULL,
    last_activity_at DATETIME NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at   DATETIME     NULL,
    KEY idx_ct_tenant (tenant_id, deleted_at),
    KEY idx_ct_owner (tenant_id, owner_id),
    KEY idx_ct_company (company_id),
    KEY idx_ct_email (tenant_id, email),
    CONSTRAINT fk_ct_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants (id)       ON DELETE CASCADE,
    CONSTRAINT fk_ct_company FOREIGN KEY (company_id) REFERENCES crm_companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ετικέτες (πολυμορφικές: contact | company | deal)
CREATE TABLE crm_tags (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(50)  NOT NULL,
    color       CHAR(7)      NOT NULL DEFAULT '#6366f1',
    UNIQUE KEY uq_tag (tenant_id, name),
    CONSTRAINT fk_tag_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_taggables (
    tag_id       INT UNSIGNED NOT NULL,
    entity_type  VARCHAR(20)  NOT NULL,
    entity_id    INT UNSIGNED NOT NULL,
    PRIMARY KEY (tag_id, entity_type, entity_id),
    KEY idx_tg_entity (entity_type, entity_id),
    CONSTRAINT fk_tg_tag FOREIGN KEY (tag_id) REFERENCES crm_tags (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Προσαρμοσμένα πεδία (EAV) ανά οργανισμό και οντότητα
-- ---------------------------------------------------------------------
CREATE TABLE crm_custom_fields (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    entity       ENUM('contact','company','deal','branch','space','quote','invoice') NOT NULL,
    field_key    VARCHAR(50)  NOT NULL,
    label        VARCHAR(100) NOT NULL,
    type         ENUM('text','textarea','number','date','select','multiselect','checkbox','email','url','phone') NOT NULL DEFAULT 'text',
    options      JSON         NULL,
    required     TINYINT(1)   NOT NULL DEFAULT 0,
    show_in_list TINYINT(1)   NOT NULL DEFAULT 0,
    help         VARCHAR(190) NULL,
    position     INT          NOT NULL DEFAULT 0,
    active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cf (tenant_id, entity, field_key),
    CONSTRAINT fk_cf_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_custom_values (
    field_id    INT UNSIGNED NOT NULL,
    entity_id   INT UNSIGNED NOT NULL,
    value       TEXT         NULL,
    PRIMARY KEY (field_id, entity_id),
    KEY idx_cv_entity (entity_id),
    CONSTRAINT fk_cv_field FOREIGN KEY (field_id) REFERENCES crm_custom_fields (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Pipelines, στάδια, ευκαιρίες
-- ---------------------------------------------------------------------
CREATE TABLE crm_pipelines (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(100) NOT NULL,
    is_default  TINYINT(1)   NOT NULL DEFAULT 0,
    position    INT          NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pl_tenant (tenant_id),
    CONSTRAINT fk_pl_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_stages (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    pipeline_id  INT UNSIGNED NOT NULL,
    name         VARCHAR(100) NOT NULL,
    color        CHAR(7)      NOT NULL DEFAULT '#6366f1',
    probability  TINYINT UNSIGNED NOT NULL DEFAULT 10,
    kind         ENUM('open','won','lost') NOT NULL DEFAULT 'open',
    rotting_days SMALLINT UNSIGNED NULL,
    position     INT          NOT NULL DEFAULT 0,
    KEY idx_st_pipeline (pipeline_id, position),
    CONSTRAINT fk_st_tenant   FOREIGN KEY (tenant_id)   REFERENCES tenants (id)       ON DELETE CASCADE,
    CONSTRAINT fk_st_pipeline FOREIGN KEY (pipeline_id) REFERENCES crm_pipelines (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_deals (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    pipeline_id     INT UNSIGNED NOT NULL,
    stage_id        INT UNSIGNED NOT NULL,
    title           VARCHAR(190) NOT NULL,
    company_id      INT UNSIGNED NULL,
    contact_id      INT UNSIGNED NULL,
    amount          DECIMAL(14,2) NOT NULL DEFAULT 0,
    currency        CHAR(3)      NOT NULL DEFAULT 'EUR',
    probability     TINYINT UNSIGNED NULL,
    expected_close  DATE         NULL,
    status          ENUM('open','won','lost') NOT NULL DEFAULT 'open',
    lost_reason_id  INT UNSIGNED NULL,
    lost_note       VARCHAR(255) NULL,
    source_id       INT UNSIGNED NULL,
    priority        ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
    description     TEXT         NULL,
    position        INT          NOT NULL DEFAULT 0,
    owner_id        INT UNSIGNED NULL,
    created_by      INT UNSIGNED NULL,
    stage_changed_at DATETIME    NULL,
    closed_at       DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at      DATETIME     NULL,
    KEY idx_dl_tenant (tenant_id, deleted_at),
    KEY idx_dl_board (tenant_id, pipeline_id, stage_id, position),
    KEY idx_dl_owner (tenant_id, owner_id),
    KEY idx_dl_company (company_id),
    KEY idx_dl_contact (contact_id),
    CONSTRAINT fk_dl_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants (id)       ON DELETE CASCADE,
    CONSTRAINT fk_dl_stage   FOREIGN KEY (stage_id)   REFERENCES crm_stages (id),
    CONSTRAINT fk_dl_company FOREIGN KEY (company_id) REFERENCES crm_companies (id) ON DELETE SET NULL,
    CONSTRAINT fk_dl_contact FOREIGN KEY (contact_id) REFERENCES crm_contacts (id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Δραστηριότητες: κλήσεις, συναντήσεις, email, εργασίες, σημειώσεις
-- Συνδέονται προαιρετικά με επαφή / εταιρεία / ευκαιρία
-- ---------------------------------------------------------------------
CREATE TABLE crm_activities (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    type         ENUM('call','meeting','email','task','note','deadline') NOT NULL DEFAULT 'task',
    subject      VARCHAR(190) NOT NULL,
    body         TEXT         NULL,
    contact_id   INT UNSIGNED NULL,
    company_id   INT UNSIGNED NULL,
    deal_id      INT UNSIGNED NULL,
    due_at       DATETIME     NULL,
    duration_min SMALLINT UNSIGNED NULL,
    priority     ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
    outcome      VARCHAR(190) NULL,
    done_at      DATETIME     NULL,
    assigned_to  INT UNSIGNED NULL,
    created_by   INT UNSIGNED NULL,
    automation_id INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_ac_tenant_due (tenant_id, done_at, due_at),
    KEY idx_ac_assigned (tenant_id, assigned_to),
    KEY idx_ac_contact (contact_id),
    KEY idx_ac_company (company_id),
    KEY idx_ac_deal (deal_id),
    CONSTRAINT fk_ac_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants (id)       ON DELETE CASCADE,
    CONSTRAINT fk_ac_contact FOREIGN KEY (contact_id) REFERENCES crm_contacts (id)  ON DELETE CASCADE,
    CONSTRAINT fk_ac_company FOREIGN KEY (company_id) REFERENCES crm_companies (id) ON DELETE CASCADE,
    CONSTRAINT fk_ac_deal    FOREIGN KEY (deal_id)    REFERENCES crm_deals (id)     ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Προϊόντα / υπηρεσίες
-- ---------------------------------------------------------------------
CREATE TABLE crm_products (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    sku         VARCHAR(50)  NULL,
    name        VARCHAR(190) NOT NULL,
    description TEXT         NULL,
    type        ENUM('product','service','subscription') NOT NULL DEFAULT 'service',
    unit        VARCHAR(20)  NOT NULL DEFAULT 'τεμ.',
    price       DECIMAL(14,2) NOT NULL DEFAULT 0,
    cost        DECIMAL(14,2) NULL,
    vat_rate    DECIMAL(5,2) NOT NULL DEFAULT 24.00,
    active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_pr_tenant (tenant_id, active),
    CONSTRAINT fk_pr_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Προσφορές & τιμολόγια (κοινός πίνακας, type = quote | invoice)
-- ---------------------------------------------------------------------
CREATE TABLE crm_sequences (
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(30)  NOT NULL,
    year        SMALLINT UNSIGNED NOT NULL,
    value       INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id, name, year),
    CONSTRAINT fk_seq_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_documents (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    uuid          CHAR(36)     NOT NULL,
    type          ENUM('quote','invoice') NOT NULL,
    number        VARCHAR(40)  NOT NULL,
    status        ENUM('draft','sent','accepted','rejected','expired','issued','paid','partially_paid','overdue','cancelled') NOT NULL DEFAULT 'draft',
    company_id    INT UNSIGNED NULL,
    contact_id    INT UNSIGNED NULL,
    deal_id       INT UNSIGNED NULL,
    source_id     INT UNSIGNED NULL,
    title         VARCHAR(190) NULL,
    issue_date    DATE         NOT NULL,
    due_date      DATE         NULL,
    currency      CHAR(3)      NOT NULL DEFAULT 'EUR',
    subtotal      DECIMAL(14,2) NOT NULL DEFAULT 0,
    discount_total DECIMAL(14,2) NOT NULL DEFAULT 0,
    vat_total     DECIMAL(14,2) NOT NULL DEFAULT 0,
    total         DECIMAL(14,2) NOT NULL DEFAULT 0,
    amount_paid   DECIMAL(14,2) NOT NULL DEFAULT 0,
    notes         TEXT         NULL,
    terms         TEXT         NULL,
    owner_id      INT UNSIGNED NULL,
    created_by    INT UNSIGNED NULL,
    sent_at       DATETIME     NULL,
    paid_at       DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME     NULL,
    UNIQUE KEY uq_doc_number (tenant_id, type, number),
    UNIQUE KEY uq_doc_uuid (uuid),
    KEY idx_doc_tenant (tenant_id, type, status),
    KEY idx_doc_company (company_id),
    KEY idx_doc_deal (deal_id),
    CONSTRAINT fk_doc_tenant  FOREIGN KEY (tenant_id)  REFERENCES tenants (id)       ON DELETE CASCADE,
    CONSTRAINT fk_doc_company FOREIGN KEY (company_id) REFERENCES crm_companies (id) ON DELETE SET NULL,
    CONSTRAINT fk_doc_contact FOREIGN KEY (contact_id) REFERENCES crm_contacts (id)  ON DELETE SET NULL,
    CONSTRAINT fk_doc_deal    FOREIGN KEY (deal_id)    REFERENCES crm_deals (id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_document_items (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id  INT UNSIGNED NOT NULL,
    product_id   INT UNSIGNED NULL,
    description  VARCHAR(500) NOT NULL,
    quantity     DECIMAL(12,3) NOT NULL DEFAULT 1,
    unit         VARCHAR(20)  NULL,
    unit_price   DECIMAL(14,2) NOT NULL DEFAULT 0,
    discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
    vat_rate     DECIMAL(5,2) NOT NULL DEFAULT 24.00,
    line_net     DECIMAL(14,2) NOT NULL DEFAULT 0,
    line_vat     DECIMAL(14,2) NOT NULL DEFAULT 0,
    line_total   DECIMAL(14,2) NOT NULL DEFAULT 0,
    position     INT          NOT NULL DEFAULT 0,
    KEY idx_di_doc (document_id, position),
    CONSTRAINT fk_di_doc FOREIGN KEY (document_id) REFERENCES crm_documents (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Αυτοματισμοί: όταν συμβεί <trigger> και ισχύουν <conditions>, κάνε <actions>
-- ---------------------------------------------------------------------
CREATE TABLE crm_automations (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    name         VARCHAR(150) NOT NULL,
    description  VARCHAR(255) NULL,
    trigger_event VARCHAR(50) NOT NULL,
    conditions   JSON         NULL,
    actions      JSON         NOT NULL,
    active       TINYINT(1)   NOT NULL DEFAULT 1,
    run_count    INT UNSIGNED NOT NULL DEFAULT 0,
    last_run_at  DATETIME     NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_au_trigger (tenant_id, trigger_event, active),
    CONSTRAINT fk_au_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_automation_logs (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    automation_id INT UNSIGNED NOT NULL,
    event         VARCHAR(50)  NOT NULL,
    entity_type   VARCHAR(20)  NULL,
    entity_id     INT UNSIGNED NULL,
    status        ENUM('success','skipped','failed') NOT NULL,
    message       VARCHAR(500) NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_aul_auto (automation_id, created_at),
    CONSTRAINT fk_aul_auto FOREIGN KEY (automation_id) REFERENCES crm_automations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Webhooks (εξερχόμενα, υπογεγραμμένα με HMAC-SHA256)
-- ---------------------------------------------------------------------
CREATE TABLE crm_webhooks (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    name         VARCHAR(100) NOT NULL,
    url          VARCHAR(500) NOT NULL,
    secret       VARCHAR(80)  NOT NULL,
    events       JSON         NOT NULL,
    active       TINYINT(1)   NOT NULL DEFAULT 1,
    failure_count INT UNSIGNED NOT NULL DEFAULT 0,
    last_status  SMALLINT     NULL,
    last_sent_at DATETIME     NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_wh_tenant (tenant_id, active),
    CONSTRAINT fk_wh_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crm_webhook_deliveries (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    webhook_id    INT UNSIGNED NOT NULL,
    event         VARCHAR(50)  NOT NULL,
    payload       MEDIUMTEXT   NOT NULL,
    status_code   SMALLINT     NULL,
    response      VARCHAR(1000) NULL,
    error         VARCHAR(255) NULL,
    duration_ms   INT UNSIGNED NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_whd_hook (webhook_id, created_at),
    CONSTRAINT fk_whd_hook FOREIGN KEY (webhook_id) REFERENCES crm_webhooks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------------
-- Ρυθμίσεις ευρετηρίων (στήλες, φίλτρα, προεπιλογές) ανά οργανισμό / ρόλο / χρήστη
-- Επίπεδα: προεπιλογή εφαρμογής → οργανισμός (scope_id 0) → ρόλος → χρήστης
-- --------------------------------------------------------------------------
CREATE TABLE crm_list_views (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    entity      VARCHAR(40)  NOT NULL,
    scope       ENUM('tenant','role','user') NOT NULL,
    scope_id    INT UNSIGNED NOT NULL DEFAULT 0,
    config      JSON         NOT NULL,
    updated_by  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL,
    UNIQUE KEY uq_lv (tenant_id, entity, scope, scope_id),
    CONSTRAINT fk_lv_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Πλοήγηση & καρτέλες
-- Ρυθμίσεις πλοήγησης ανά επίπεδο (οργανισμός / ρόλος / χρήστης): καρτέλες εφαρμογής, άνοιγμα εγγραφών κτλ.
CREATE TABLE IF NOT EXISTS crm_nav_prefs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    scope       ENUM('tenant','role','user') NOT NULL,
    scope_id    INT UNSIGNED NOT NULL DEFAULT 0,
    config      JSON NOT NULL,
    updated_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    UNIQUE KEY uq_nav_prefs (tenant_id, scope, scope_id),
    CONSTRAINT fk_nav_prefs_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Μενού εφαρμογής (menu builder) ανά οργανισμό / ρόλο / χρήστη
-- config JSON: {menu: {groups: [...], hidden: [...]}, personal: {...}, lock: bool}
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS crm_nav_menus (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    scope       ENUM('tenant','role','user') NOT NULL,
    scope_id    INT UNSIGNED NOT NULL DEFAULT 0,
    config      JSON         NOT NULL,
    updated_by  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nav_menu (tenant_id, scope, scope_id),
    CONSTRAINT fk_navmenu_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

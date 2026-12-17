-- Tickets (υποστήριξη πελατών): τμήματα, tickets, συνομιλία, συνημμένα, ιστορικό, ρυθμίσεις. Idempotent.
-- Οι προεπιλεγμένες τιμές (καταστάσεις, προτεραιότητες, τύποι) δημιουργούνται ανά οργανισμό από την εφαρμογή (App\Tickets\Setup).

-- ------------------------------------------------------------------ τμήματα

CREATE TABLE IF NOT EXISTS ticket_departments (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    parent_id     INT UNSIGNED NULL,
    name          VARCHAR(120) NOT NULL,
    description   VARCHAR(500) NULL,
    color         VARCHAR(9) NOT NULL DEFAULT '#6366f1',
    manager_id    INT UNSIGNED NULL,
    visibility    VARCHAR(12) NOT NULL DEFAULT 'department',
    assign_mode   VARCHAR(12) NOT NULL DEFAULT 'manual',
    max_open      INT UNSIGNED NOT NULL DEFAULT 0,
    reassign_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    only_available TINYINT(1) NOT NULL DEFAULT 0,
    hours_id      INT UNSIGNED NULL,
    email_name    VARCHAR(120) NULL,
    signature     TEXT NULL,
    settings      TEXT NULL,
    last_assigned_id INT UNSIGNED NULL,
    sort          INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NULL,
    KEY idx_tdep_tenant (tenant_id, active, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_department_members (
    department_id INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    role          VARCHAR(10) NOT NULL DEFAULT 'agent',
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (department_id, user_id),
    KEY idx_tdm_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ρυθμίσεις χρήστη ως agent: δεξιότητες, όριο, διαθεσιμότητα, αναπληρωτής
CREATE TABLE IF NOT EXISTS ticket_agents (
    tenant_id     INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    skills        VARCHAR(500) NULL,
    max_open      INT UNSIGNED NOT NULL DEFAULT 0,
    status        VARCHAR(12) NOT NULL DEFAULT 'available',
    away_until    DATETIME NULL,
    backup_id     INT UNSIGNED NULL,
    shift         TEXT NULL,
    signature     TEXT NULL,
    updated_at    DATETIME NULL,
    PRIMARY KEY (tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ λίστες (καταστάσεις, προτεραιότητες, τύποι, κατηγορίες, αιτίες)

CREATE TABLE IF NOT EXISTS ticket_statuses (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(60) NOT NULL,
    color       VARCHAR(9) NOT NULL DEFAULT '#64748b',
    category    VARCHAR(10) NOT NULL DEFAULT 'open',
    pauses_sla  TINYINT(1) NOT NULL DEFAULT 0,
    is_default  TINYINT(1) NOT NULL DEFAULT 0,
    sort        INT NOT NULL DEFAULT 0,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_tst_tenant (tenant_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_priorities (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(60) NOT NULL,
    color       VARCHAR(9) NOT NULL DEFAULT '#64748b',
    weight      INT NOT NULL DEFAULT 0,
    is_default  TINYINT(1) NOT NULL DEFAULT 0,
    sort        INT NOT NULL DEFAULT 0,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_tpr_tenant (tenant_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_types (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(60) NOT NULL,
    icon        VARCHAR(30) NOT NULL DEFAULT 'inbox',
    color       VARCHAR(9) NOT NULL DEFAULT '#64748b',
    kind        VARCHAR(12) NOT NULL DEFAULT 'request',
    is_default  TINYINT(1) NOT NULL DEFAULT 0,
    sort        INT NOT NULL DEFAULT 0,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_tty_tenant (tenant_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_categories (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NULL,
    parent_id     INT UNSIGNED NULL,
    name          VARCHAR(120) NOT NULL,
    portal        TINYINT(1) NOT NULL DEFAULT 1,
    sort          INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_tcat_tenant (tenant_id, department_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_resolutions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    sort        INT NOT NULL DEFAULT 0,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    KEY idx_tres_tenant (tenant_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ tickets

CREATE TABLE IF NOT EXISTS tickets (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    number          VARCHAR(40) NOT NULL,
    subject         VARCHAR(255) NOT NULL,
    department_id   INT UNSIGNED NULL,
    type_id         INT UNSIGNED NULL,
    status_id       INT UNSIGNED NULL,
    priority_id     INT UNSIGNED NULL,
    category_id     INT UNSIGNED NULL,
    resolution_id   INT UNSIGNED NULL,
    assignee_id     INT UNSIGNED NULL,
    company_id      INT UNSIGNED NULL,
    contact_id      INT UNSIGNED NULL,
    requester_email VARCHAR(190) NULL,
    requester_name  VARCHAR(190) NULL,
    channel         VARCHAR(12) NOT NULL DEFAULT 'internal',
    parent_id       INT UNSIGNED NULL,
    problem_id      INT UNSIGNED NULL,
    merged_into_id  INT UNSIGNED NULL,
    confidential    TINYINT(1) NOT NULL DEFAULT 0,
    language        VARCHAR(8) NULL,
    sentiment       VARCHAR(10) NULL,
    mailbox_id      INT UNSIGNED NULL,
    contract_id     INT UNSIGNED NULL,
    asset_id        INT UNSIGNED NULL,
    sla_policy_id   INT UNSIGNED NULL,
    first_response_due DATETIME NULL,
    next_response_due  DATETIME NULL,
    resolution_due     DATETIME NULL,
    first_responded_at DATETIME NULL,
    sla_paused_at   DATETIME NULL,
    sla_breached    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    escalation_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
    due_at          DATETIME NULL,
    status_category VARCHAR(10) NOT NULL DEFAULT 'new',
    last_customer_at DATETIME NULL,
    last_agent_at    DATETIME NULL,
    last_activity_at DATETIME NULL,
    assigned_at     DATETIME NULL,
    resolved_at     DATETIME NULL,
    closed_at       DATETIME NULL,
    reopened        INT UNSIGNED NOT NULL DEFAULT 0,
    replies         INT UNSIGNED NOT NULL DEFAULT 0,
    time_spent_min  INT UNSIGNED NOT NULL DEFAULT 0,
    csat_score      TINYINT NULL,
    csat_comment    VARCHAR(1000) NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NULL,
    deleted_at      DATETIME NULL,
    UNIQUE KEY uq_ticket_number (tenant_id, number),
    KEY idx_t_queue (tenant_id, deleted_at, status_category, department_id, assignee_id),
    KEY idx_t_company (tenant_id, company_id),
    KEY idx_t_contact (tenant_id, contact_id),
    KEY idx_t_requester (tenant_id, requester_email),
    KEY idx_t_activity (tenant_id, last_activity_at),
    KEY idx_t_parent (parent_id),
    KEY idx_t_problem (problem_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Μηνύματα: απαντήσεις (reply), εσωτερικές σημειώσεις (note), εισερχόμενα email/πελάτη (customer), προωθήσεις (forward), συστήματος (system)
CREATE TABLE IF NOT EXISTS ticket_messages (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    ticket_id     INT UNSIGNED NOT NULL,
    kind          VARCHAR(10) NOT NULL DEFAULT 'reply',
    user_id       INT UNSIGNED NULL,
    contact_id    INT UNSIGNED NULL,
    from_email    VARCHAR(190) NULL,
    from_name     VARCHAR(190) NULL,
    to_list       VARCHAR(1000) NULL,
    cc_list       VARCHAR(1000) NULL,
    bcc_list      VARCHAR(1000) NULL,
    subject       VARCHAR(255) NULL,
    body_html     MEDIUMTEXT NULL,
    body_text     MEDIUMTEXT NULL,
    message_id    VARCHAR(255) NULL,
    in_reply_to   VARCHAR(255) NULL,
    external_id   VARCHAR(255) NULL,
    mail_status   VARCHAR(10) NULL,
    mail_error    VARCHAR(500) NULL,
    scheduled_at  DATETIME NULL,
    sent_at       DATETIME NULL,
    time_spent_min INT UNSIGNED NOT NULL DEFAULT 0,
    via           VARCHAR(30) NULL,
    created_at    DATETIME NOT NULL,
    edited_at     DATETIME NULL,
    deleted_at    DATETIME NULL,
    KEY idx_tm_ticket (ticket_id, created_at),
    KEY idx_tm_msgid (tenant_id, message_id(120)),
    KEY idx_tm_sched (mail_status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Συνημμένα μηνυμάτων (τα αρχεία είναι στον πίνακα files, entity_type = 'ticket')
CREATE TABLE IF NOT EXISTS ticket_message_files (
    message_id  INT UNSIGNED NOT NULL,
    file_id     INT UNSIGNED NOT NULL,
    inline_cid  VARCHAR(190) NULL,
    PRIMARY KEY (message_id, file_id),
    KEY idx_tmf_file (file_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_followers (
    ticket_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (ticket_id, user_id),
    KEY idx_tf_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ιστορικό αλλαγών (για τη ροή του ticket· η πλήρης καταγραφή είναι στο audit_logs)
CREATE TABLE IF NOT EXISTS ticket_events (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(40) NOT NULL,
    field       VARCHAR(40) NULL,
    from_value  VARCHAR(255) NULL,
    to_value    VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_te_ticket (ticket_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ποιος βλέπει / γράφει τώρα (ανίχνευση σύγκρουσης)
CREATE TABLE IF NOT EXISTS ticket_presence (
    ticket_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    typing      TINYINT(1) NOT NULL DEFAULT 0,
    seen_at     DATETIME NOT NULL,
    PRIMARY KEY (ticket_id, user_id),
    KEY idx_tp_seen (seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Αποθηκευμένες προβολές λίστας tickets (προσωπικές ή κοινές)
CREATE TABLE IF NOT EXISTS ticket_views (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    name        VARCHAR(80) NOT NULL,
    query       TEXT NOT NULL,
    shared      TINYINT(1) NOT NULL DEFAULT 0,
    sort        INT NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL,
    KEY idx_tv_tenant (tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ δικαιώματα

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('tickets.view',         'Προβολή tickets',            'Προβολή των tickets των τμημάτων του χρήστη', 'tickets', 1),
('tickets.view_all',     'Όλα τα tickets',             'Προβολή tickets όλων των τμημάτων', 'tickets', 1),
('tickets.create',       'Δημιουργία tickets',         'Άνοιγμα νέου ticket', 'tickets', 1),
('tickets.reply',        'Απάντηση σε tickets',        'Απαντήσεις προς τον πελάτη και εσωτερικές σημειώσεις', 'tickets', 1),
('tickets.assign',       'Ανάθεση tickets',            'Ανάθεση σε άλλους χρήστες και μεταφορά σε άλλο τμήμα', 'tickets', 1),
('tickets.manage',       'Διαχείριση tickets',         'Συγχώνευση, διαίρεση, μαζικές ενέργειες, διαγραφή', 'tickets', 1),
('tickets.confidential', 'Εμπιστευτικά tickets',       'Προβολή και σήμανση εμπιστευτικών tickets', 'tickets', 1),
('tickets.reports',      'Αναφορές tickets',           'Πίνακες ελέγχου και αναφορές υποστήριξης', 'tickets', 1),
('tickets.settings',     'Ρυθμίσεις tickets',          'Τμήματα, καταστάσεις, SLA, κανόνες, email, πρότυπα', 'tickets', 1);

-- Διαχειριστές / ιδιοκτήτες οργανισμού: όλα· manager: εκτός ρυθμίσεων και εμπιστευτικών· χρήστες: προβολή, δημιουργία, απάντηση
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.module = 'tickets'
WHERE r.name IN ('admin', 'org_owner')
  AND NOT EXISTS (SELECT 1 FROM role_permissions x JOIN permissions px ON px.id = x.permission_id WHERE px.module = 'tickets');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('tickets.view', 'tickets.create', 'tickets.reply', 'tickets.assign', 'tickets.manage', 'tickets.reports')
WHERE r.name IN ('manager', 'sales_manager')
  AND NOT EXISTS (SELECT 1 FROM role_permissions x JOIN permissions px ON px.id = x.permission_id JOIN roles rx ON rx.id = x.role_id WHERE px.module = 'tickets' AND rx.name IN ('manager', 'sales_manager'));

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('tickets.view', 'tickets.create', 'tickets.reply')
WHERE r.name IN ('user', 'sales_rep')
  AND NOT EXISTS (SELECT 1 FROM role_permissions x JOIN permissions px ON px.id = x.permission_id JOIN roles rx ON rx.id = x.role_id WHERE px.module = 'tickets' AND rx.name IN ('user', 'sales_rep'));

-- ------------------------------------------------------------------ email (Φάση 2)

-- Mailbox ανά τμήμα: Microsoft 365 (Graph, δικαιώματα εφαρμογής) ή IMAP/SMTP
CREATE TABLE IF NOT EXISTS ticket_mailboxes (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NULL,
    address       VARCHAR(190) NOT NULL,
    name          VARCHAR(120) NULL,
    provider      VARCHAR(8) NOT NULL DEFAULT 'graph',
    imap_host     VARCHAR(190) NULL,
    imap_port     INT UNSIGNED NULL,
    imap_secure   VARCHAR(8) NULL,
    imap_user     VARCHAR(190) NULL,
    imap_pass     TEXT NULL,
    imap_folder   VARCHAR(120) NULL,
    smtp_host     VARCHAR(190) NULL,
    smtp_port     INT UNSIGNED NULL,
    smtp_secure   VARCHAR(8) NULL,
    smtp_user     VARCHAR(190) NULL,
    smtp_pass     TEXT NULL,
    poll_minutes  INT UNSIGNED NOT NULL DEFAULT 2,
    after_import  VARCHAR(10) NOT NULL DEFAULT 'read',
    create_tickets TINYINT(1) NOT NULL DEFAULT 1,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    last_polled_at DATETIME NULL,
    last_ok_at    DATETIME NULL,
    last_error    VARCHAR(500) NULL,
    imported      INT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NULL,
    UNIQUE KEY uq_tmb_address (tenant_id, address),
    KEY idx_tmb_poll (active, last_polled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Email που έχουν ήδη εισαχθεί (για να μη διπλασιάζονται)
CREATE TABLE IF NOT EXISTS ticket_mail_seen (
    mailbox_id  INT UNSIGNED NOT NULL,
    external_id VARCHAR(190) NOT NULL,
    message_id  VARCHAR(255) NULL,
    ticket_id   INT UNSIGNED NULL,
    result      VARCHAR(20) NOT NULL DEFAULT 'imported',
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (mailbox_id, external_id),
    KEY idx_tms_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Λίστα αποκλεισμού / αποδεκτών αποστολέων (email ή @domain)
CREATE TABLE IF NOT EXISTS ticket_senders (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    pattern     VARCHAR(190) NOT NULL,
    kind        VARCHAR(6) NOT NULL DEFAULT 'block',
    note        VARCHAR(190) NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_ts_pattern (tenant_id, pattern)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Πρότυπα email (αυτόματες απαντήσεις, ειδοποιήσεις πελάτη) ανά τμήμα και γλώσσα
CREATE TABLE IF NOT EXISTS ticket_templates (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    `key`         VARCHAR(30) NOT NULL,
    department_id INT UNSIGNED NULL,
    language      VARCHAR(8) NOT NULL DEFAULT 'el',
    subject       VARCHAR(255) NOT NULL,
    body          TEXT NOT NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    updated_at    DATETIME NULL,
    UNIQUE KEY uq_tt_key (tenant_id, `key`, department_id, language)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Διευθύνσεις σε κοινοποίηση (CC) που λαμβάνουν τις απαντήσεις
ALTER TABLE tickets ADD COLUMN IF NOT EXISTS cc_emails VARCHAR(1000) NULL;

-- ------------------------------------------------------------------ SLA, ωράρια, κανόνες, macros (Φάση 3)

-- Ωράριο: schedule JSON {"1": [["09:00","17:00"]], …} (1 = Δευτέρα), holidays JSON ["2026-12-25", …]
CREATE TABLE IF NOT EXISTS ticket_hours (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    name          VARCHAR(120) NOT NULL,
    timezone      VARCHAR(60) NOT NULL DEFAULT 'Europe/Athens',
    schedule      TEXT NOT NULL,
    holidays      TEXT NULL,
    greek_holidays TINYINT(1) NOT NULL DEFAULT 1,
    is_default    TINYINT(1) NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL,
    KEY idx_th_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Πολιτικές SLA: conditions JSON (τμήματα, τύποι, προτεραιότητες, πελάτες, συμβόλαια), targets JSON ανά προτεραιότητα (λεπτά),
-- escalations JSON [{"at": 75|100, "target": "first|resolution", "notify": ["assignee","manager",userId], "set_priority": id, "reassign": userId}]
CREATE TABLE IF NOT EXISTS ticket_sla_policies (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    name          VARCHAR(120) NOT NULL,
    description   VARCHAR(500) NULL,
    conditions    TEXT NULL,
    targets       TEXT NOT NULL,
    business_hours TINYINT(1) NOT NULL DEFAULT 1,
    hours_id      INT UNSIGNED NULL,
    escalations   TEXT NULL,
    is_ola        TINYINT(1) NOT NULL DEFAULT 0,
    sort          INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NULL,
    KEY idx_tsla_tenant (tenant_id, active, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ποιες κλιμακώσεις έχουν ήδη γίνει (μία φορά η καθεμία)
CREATE TABLE IF NOT EXISTS ticket_sla_log (
    ticket_id   INT UNSIGNED NOT NULL,
    step        VARCHAR(40) NOT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (ticket_id, step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Κανόνες δρομολόγησης / αυτοματισμοί tickets: event (created, updated, customer_reply, hourly), conditions JSON, actions JSON
CREATE TABLE IF NOT EXISTS ticket_rules (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    name          VARCHAR(120) NOT NULL,
    event         VARCHAR(20) NOT NULL DEFAULT 'created',
    match_all     TINYINT(1) NOT NULL DEFAULT 1,
    conditions    TEXT NULL,
    actions       TEXT NOT NULL,
    stop          TINYINT(1) NOT NULL DEFAULT 0,
    sort          INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    run_count     INT UNSIGNED NOT NULL DEFAULT 0,
    last_run_at   DATETIME NULL,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NULL,
    KEY idx_tr_tenant (tenant_id, event, active, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Macros / έτοιμες απαντήσεις: scope personal|department|global, actions JSON (κείμενο, κατάσταση, προτεραιότητα, ετικέτες, ανάθεση…)
CREATE TABLE IF NOT EXISTS ticket_macros (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    name          VARCHAR(120) NOT NULL,
    scope         VARCHAR(12) NOT NULL DEFAULT 'global',
    owner_id      INT UNSIGNED NULL,
    department_id INT UNSIGNED NULL,
    body          TEXT NULL,
    actions       TEXT NULL,
    uses          INT UNSIGNED NOT NULL DEFAULT 0,
    sort          INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NULL,
    KEY idx_tmac_tenant (tenant_id, scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ πεδία, ροές, εγκρίσεις, σχέσεις, checklist (Φάση 4)

CREATE TABLE IF NOT EXISTS ticket_fields (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    `key`         VARCHAR(60) NOT NULL,
    label         VARCHAR(120) NOT NULL,
    type          VARCHAR(12) NOT NULL DEFAULT 'text',
    options       TEXT NULL,
    help          VARCHAR(255) NULL,
    department_ids VARCHAR(255) NULL,
    type_ids      VARCHAR(255) NULL,
    required      VARCHAR(8) NOT NULL DEFAULT 'none',
    show_if       TEXT NULL,
    portal        TINYINT(1) NOT NULL DEFAULT 0,
    sort          INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    UNIQUE KEY uq_tfield_key (tenant_id, `key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_field_values (
    ticket_id   INT UNSIGNED NOT NULL,
    field_id    INT UNSIGNED NOT NULL,
    value       TEXT NULL,
    PRIMARY KEY (ticket_id, field_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Επιτρεπτές μεταβάσεις κατάστασης (αν δεν υπάρχει κανένας κανόνας για ένα τμήμα/τύπο, επιτρέπονται όλες)
CREATE TABLE IF NOT EXISTS ticket_transitions (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id      INT UNSIGNED NOT NULL,
    department_id  INT UNSIGNED NULL,
    type_id        INT UNSIGNED NULL,
    from_status_id INT UNSIGNED NULL,
    to_status_id   INT UNSIGNED NOT NULL,
    permission     VARCHAR(60) NULL,
    approval       VARCHAR(20) NULL,
    approver_id    INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL,
    KEY idx_ttr_tenant (tenant_id, department_id, type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_approvals (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    ticket_id     INT UNSIGNED NOT NULL,
    to_status_id  INT UNSIGNED NULL,
    title         VARCHAR(255) NOT NULL,
    approver_id   INT UNSIGNED NOT NULL,
    requested_by  INT UNSIGNED NULL,
    status        VARCHAR(10) NOT NULL DEFAULT 'pending',
    comment       VARCHAR(1000) NULL,
    created_at    DATETIME NOT NULL,
    decided_at    DATETIME NULL,
    KEY idx_tap_ticket (ticket_id),
    KEY idx_tap_approver (approver_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_links (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    ticket_id   INT UNSIGNED NOT NULL,
    other_id    INT UNSIGNED NOT NULL,
    kind        VARCHAR(12) NOT NULL DEFAULT 'related',
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_tl (ticket_id, other_id),
    KEY idx_tl_other (other_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_checklist (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id   INT UNSIGNED NOT NULL,
    title       VARCHAR(255) NOT NULL,
    assignee_id INT UNSIGNED NULL,
    due_at      DATETIME NULL,
    done_at     DATETIME NULL,
    done_by     INT UNSIGNED NULL,
    sort        INT NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL,
    KEY idx_tcl_ticket (ticket_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Πρότυπα checklist ανά τύπο / κατηγορία (προστίθενται αυτόματα στα νέα tickets)
CREATE TABLE IF NOT EXISTS ticket_checklist_templates (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    name          VARCHAR(120) NOT NULL,
    type_id       INT UNSIGNED NULL,
    category_id   INT UNSIGNED NULL,
    items         TEXT NOT NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    KEY idx_tclt_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ συμβόλαια, χρόνος, εξοπλισμός (Φάση 5)

CREATE TABLE IF NOT EXISTS ticket_contracts (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    company_id      INT UNSIGNED NOT NULL,
    name            VARCHAR(190) NOT NULL,
    starts_on       DATE NULL,
    ends_on         DATE NULL,
    hours_included  DECIMAL(10,2) NOT NULL DEFAULT 0,
    hourly_rate     DECIMAL(10,2) NOT NULL DEFAULT 0,
    overage_rate    DECIMAL(10,2) NOT NULL DEFAULT 0,
    sla_policy_id   INT UNSIGNED NULL,
    coverage        TEXT NULL,
    alert_percent   TINYINT UNSIGNED NOT NULL DEFAULT 80,
    on_exhausted    VARCHAR(10) NOT NULL DEFAULT 'overage',
    alerted_at      DATETIME NULL,
    status          VARCHAR(10) NOT NULL DEFAULT 'active',
    notes           TEXT NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NULL,
    KEY idx_tc_company (tenant_id, company_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_time_entries (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    ticket_id     INT UNSIGNED NOT NULL,
    message_id    INT UNSIGNED NULL,
    user_id       INT UNSIGNED NULL,
    minutes       INT UNSIGNED NOT NULL,
    billable      TINYINT(1) NOT NULL DEFAULT 0,
    rate          DECIMAL(10,2) NOT NULL DEFAULT 0,
    contract_id   INT UNSIGNED NULL,
    note          VARCHAR(500) NULL,
    worked_on     DATE NOT NULL,
    invoice_id    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    KEY idx_tte_ticket (ticket_id),
    KEY idx_tte_bill (tenant_id, billable, invoice_id),
    KEY idx_tte_contract (contract_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_assets (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    company_id      INT UNSIGNED NULL,
    contact_id      INT UNSIGNED NULL,
    name            VARCHAR(190) NOT NULL,
    kind            VARCHAR(30) NOT NULL DEFAULT 'device',
    vendor          VARCHAR(120) NULL,
    model           VARCHAR(120) NULL,
    serial          VARCHAR(120) NULL,
    location        VARCHAR(190) NULL,
    purchased_on    DATE NULL,
    warranty_until  DATE NULL,
    license_seats   INT UNSIGNED NULL,
    status          VARCHAR(12) NOT NULL DEFAULT 'active',
    notes           TEXT NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NULL,
    deleted_at      DATETIME NULL,
    KEY idx_ta_company (tenant_id, company_id, deleted_at),
    KEY idx_ta_serial (tenant_id, serial)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Τράπεζα ωρών ανά περίοδο: total (όλη η διάρκεια), monthly, yearly
ALTER TABLE ticket_contracts ADD COLUMN IF NOT EXISTS period VARCHAR(10) NOT NULL DEFAULT 'total' AFTER hours_included;
ALTER TABLE ticket_assets ADD COLUMN IF NOT EXISTS asset_tag VARCHAR(60) NULL AFTER serial;
ALTER TABLE ticket_assets ADD COLUMN IF NOT EXISTS contract_id INT UNSIGNED NULL AFTER contact_id;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('tickets.contracts', 'Συμβόλαια υποστήριξης', 'Προβολή και διαχείριση συμβολαίων, τραπεζών ωρών και τιμών', 'tickets', 1),
('tickets.assets',    'Διαχείριση εξοπλισμού', 'Καταχώριση και αλλαγή εξοπλισμού / αδειών πελατών', 'tickets', 1),
('tickets.billing',   'Τιμολόγηση χρόνου',     'Δημιουργία τιμολογίων από χρεώσιμο χρόνο εργασίας', 'tickets', 1);

-- Νέα δικαιώματα φάσης 5: σε διαχειριστές / ιδιοκτήτες (και εξοπλισμός / συμβόλαια σε managers), μόνο την πρώτη φορά
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('tickets.contracts', 'tickets.assets', 'tickets.billing')
WHERE r.name IN ('admin', 'org_owner')
  AND NOT EXISTS (SELECT 1 FROM role_permissions x JOIN permissions px ON px.id = x.permission_id WHERE px.name IN ('tickets.contracts', 'tickets.assets', 'tickets.billing'));

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('tickets.contracts', 'tickets.assets')
WHERE r.name IN ('manager', 'sales_manager')
  AND NOT EXISTS (SELECT 1 FROM role_permissions x JOIN permissions px ON px.id = x.permission_id JOIN roles rx ON rx.id = x.role_id
                  WHERE px.name IN ('tickets.contracts', 'tickets.assets') AND rx.name IN ('manager', 'sales_manager'));

-- ------------------------------------------------------------------ SoftiAI στα tickets (Φάση 6)

-- Τελευταίο αποτέλεσμα ανά ticket και λειτουργία (σύνοψη, ταξινόμηση): ξαναχρησιμοποιείται όσο δεν έρχεται νέο μήνυμα
CREATE TABLE IF NOT EXISTS ticket_ai (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    ticket_id     INT UNSIGNED NOT NULL,
    kind          VARCHAR(20) NOT NULL,
    data          MEDIUMTEXT NOT NULL,
    last_message_id INT UNSIGNED NULL,
    applied       TINYINT(1) NOT NULL DEFAULT 0,
    user_id       INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    UNIQUE KEY uq_tai_ticket_kind (ticket_id, kind),
    KEY idx_tai_tenant (tenant_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ Γνωσιακή βάση, πύλη πελατών, φόρμα, CSAT (Φάση 7)

-- Κατηγορίες και άρθρα. Ορατότητα: public (όλοι), portal (συνδεδεμένοι πελάτες), internal (μόνο η ομάδα)
CREATE TABLE IF NOT EXISTS kb_categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    icon        VARCHAR(30) NULL,
    visibility  VARCHAR(10) NOT NULL DEFAULT 'public',
    sort        INT NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL,
    KEY idx_kbc_tenant (tenant_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kb_articles (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    category_id  INT UNSIGNED NULL,
    title        VARCHAR(200) NOT NULL,
    slug         VARCHAR(190) NOT NULL,
    excerpt      VARCHAR(300) NULL,
    body_html    MEDIUMTEXT NOT NULL,
    body_text    MEDIUMTEXT NOT NULL,
    keywords     VARCHAR(255) NULL,
    status       VARCHAR(10) NOT NULL DEFAULT 'draft',
    visibility   VARCHAR(10) NOT NULL DEFAULT 'public',
    pinned       TINYINT(1) NOT NULL DEFAULT 0,
    views        INT UNSIGNED NOT NULL DEFAULT 0,
    helpful_yes  INT UNSIGNED NOT NULL DEFAULT 0,
    helpful_no   INT UNSIGNED NOT NULL DEFAULT 0,
    author_id    INT UNSIGNED NULL,
    updated_by   INT UNSIGNED NULL,
    published_at DATETIME NULL,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NULL,
    deleted_at   DATETIME NULL,
    UNIQUE KEY uq_kba_slug (tenant_id, slug),
    KEY idx_kba_list (tenant_id, deleted_at, status, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Σύνδεσμοι σύνδεσης στην πύλη (μόνο το hash του token, μιας χρήσης, 30 λεπτά)
CREATE TABLE IF NOT EXISTS ticket_portal_tokens (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    email       VARCHAR(190) NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    ip          VARCHAR(45) NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_tpt_hash (token_hash),
    KEY idx_tpt_email (tenant_id, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Φόρμες επικοινωνίας για ιστοσελίδες (σύνδεσμος ή ενσωμάτωση σε iframe)
CREATE TABLE IF NOT EXISTS ticket_forms (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    public_key      CHAR(20) NOT NULL,
    name            VARCHAR(120) NOT NULL,
    title           VARCHAR(160) NULL,
    intro           VARCHAR(1000) NULL,
    department_id   INT UNSIGNED NULL,
    type_id         INT UNSIGNED NULL,
    priority_id     INT UNSIGNED NULL,
    ask_phone       TINYINT(1) NOT NULL DEFAULT 0,
    ask_company     TINYINT(1) NOT NULL DEFAULT 0,
    ask_category    TINYINT(1) NOT NULL DEFAULT 1,
    custom_fields   TINYINT(1) NOT NULL DEFAULT 1,
    success_message VARCHAR(1000) NULL,
    allowed_domains VARCHAR(1000) NULL,
    active          TINYINT(1) NOT NULL DEFAULT 1,
    submissions     INT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NULL,
    UNIQUE KEY uq_tform_key (public_key),
    KEY idx_tform_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Αξιολογήσεις (CSAT): μία ανά ticket, με token μιας χρήσης (αποθηκεύεται μόνο το hash)
CREATE TABLE IF NOT EXISTS ticket_surveys (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    ticket_id   INT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    agent_id    INT UNSIGNED NULL,
    email       VARCHAR(190) NULL,
    send_at     DATETIME NOT NULL,
    sent_at     DATETIME NULL,
    score       TINYINT NULL,
    comment     VARCHAR(1000) NULL,
    answered_at DATETIME NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_tsv_ticket (ticket_id),
    UNIQUE KEY uq_tsv_hash (token_hash),
    KEY idx_tsv_tenant (tenant_id, answered_at),
    KEY idx_tsv_due (sent_at, send_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Όρια αιτημάτων στις δημόσιες σελίδες (σύνδεση, φόρμα, αξιολόγηση…)
CREATE TABLE IF NOT EXISTS ticket_public_hits (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket      VARCHAR(80) NOT NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_tph_bucket (bucket, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('tickets.kb', 'Γνωσιακή βάση', 'Συγγραφή, δημοσίευση και διαγραφή άρθρων της γνωσιακής βάσης', 'tickets', 1);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = 'tickets.kb'
WHERE r.name IN ('admin', 'org_owner', 'manager', 'sales_manager')
  AND NOT EXISTS (SELECT 1 FROM role_permissions x JOIN permissions px ON px.id = x.permission_id WHERE px.name = 'tickets.kb');

-- ============================================================================
-- Email tickets: ρυθμίσεις ανά mailbox, αρχείο εισερχομένων / εξερχομένων, headers, επιστροφές (bounces)
-- ============================================================================
ALTER TABLE ticket_mailboxes ADD COLUMN IF NOT EXISTS type_id INT UNSIGNED NULL AFTER department_id;
ALTER TABLE ticket_mailboxes ADD COLUMN IF NOT EXISTS priority_id INT UNSIGNED NULL AFTER type_id;
ALTER TABLE ticket_mailboxes ADD COLUMN IF NOT EXISTS signature TEXT NULL AFTER name;
ALTER TABLE ticket_mailboxes ADD COLUMN IF NOT EXISTS auto_reply VARCHAR(8) NOT NULL DEFAULT 'default' AFTER create_tickets;
ALTER TABLE ticket_mail_seen ADD COLUMN IF NOT EXISTS from_email VARCHAR(190) NULL AFTER message_id;
ALTER TABLE ticket_mail_seen ADD COLUMN IF NOT EXISTS subject VARCHAR(255) NULL AFTER from_email;
ALTER TABLE ticket_mail_seen ADD COLUMN IF NOT EXISTS detail VARCHAR(255) NULL AFTER result;
ALTER TABLE ticket_messages ADD COLUMN IF NOT EXISTS mailbox_id INT UNSIGNED NULL AFTER via;
ALTER TABLE ticket_messages ADD COLUMN IF NOT EXISTS headers MEDIUMTEXT NULL AFTER external_id;
CREATE INDEX IF NOT EXISTS idx_tm_mail ON ticket_messages (tenant_id, mail_status, created_at);
CREATE INDEX IF NOT EXISTS idx_tms_box_created ON ticket_mail_seen (mailbox_id, created_at);

-- ------------------------------------------------------------------ πλαίσια email (Email builder)
-- Τα blocks αποθηκεύονται ως JSON· το HTML παράγεται στον server (πίνακες, inline CSS). Κώδικας από τη βάση δεν εκτελείται ποτέ.
CREATE TABLE IF NOT EXISTS ticket_email_layouts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    blocks      MEDIUMTEXT NOT NULL,
    theme       TEXT NULL,
    is_default  TINYINT(1) NOT NULL DEFAULT 0,
    version     INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by  INT UNSIGNED NULL,
    created_at  DATETIME NULL,
    updated_at  DATETIME NULL,
    KEY idx_tel_tenant (tenant_id, is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_email_layout_versions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    layout_id   INT UNSIGNED NOT NULL,
    version     INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    blocks      MEDIUMTEXT NOT NULL,
    theme       TEXT NULL,
    user_id     INT UNSIGNED NULL,
    created_at  DATETIME NULL,
    KEY idx_telv_layout (layout_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Πλαίσιο ανά mailbox (αλλιώς το προεπιλεγμένο του οργανισμού)
ALTER TABLE ticket_mailboxes ADD COLUMN IF NOT EXISTS layout_id INT UNSIGNED NULL AFTER signature;

-- ------------------------------------------------------------------ πολλαπλοί υπεύθυνοι
-- tickets.assignee_id = ο κύριος υπεύθυνος (συμβατότητα)· εδώ όλοι, μαζί με τον κύριο. Κάθε υπεύθυνος μετράει στις αναφορές του.
CREATE TABLE IF NOT EXISTS ticket_assignees (
    ticket_id   INT UNSIGNED NOT NULL,
    tenant_id   INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    is_primary  TINYINT(1) NOT NULL DEFAULT 0,
    assigned_at DATETIME NOT NULL,
    assigned_by INT UNSIGNED NULL,
    PRIMARY KEY (ticket_id, user_id),
    KEY idx_tas_user (tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ticket_assignees (ticket_id, tenant_id, user_id, is_primary, assigned_at, assigned_by)
SELECT id, tenant_id, assignee_id, 1, COALESCE(assigned_at, created_at), NULL FROM tickets WHERE assignee_id IS NOT NULL;

-- ------------------------------------------------------------------ αυτοματισμοί (επέκταση των κανόνων)
-- Ετικέτες ticket (χωρισμένες με κόμμα) για κανόνες / φίλτρα
ALTER TABLE tickets ADD COLUMN IF NOT EXISTS tags VARCHAR(500) NULL AFTER language;
-- Κανόνες: περιγραφή, ρυθμίσεις του «Πότε» (πεδίο από→σε, ώρες, μέρες, λεπτά), σφάλματα
ALTER TABLE ticket_rules ADD COLUMN IF NOT EXISTS description VARCHAR(255) NULL AFTER name;
ALTER TABLE ticket_rules ADD COLUMN IF NOT EXISTS trigger_opts TEXT NULL AFTER event;
ALTER TABLE ticket_rules ADD COLUMN IF NOT EXISTS error_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER run_count;
ALTER TABLE ticket_rules ADD COLUMN IF NOT EXISTS last_error VARCHAR(255) NULL AFTER last_run_at;
ALTER TABLE ticket_rules ADD COLUMN IF NOT EXISTS updated_by INT UNSIGNED NULL AFTER updated_at;

-- Ιστορικό εκτελέσεων: πότε, σε ποιο ticket, τι έκανε, σφάλματα (κρατιούνται 90 ημέρες)
CREATE TABLE IF NOT EXISTS ticket_rule_runs (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    rule_id     INT UNSIGNED NOT NULL,
    ticket_id   INT UNSIGNED NOT NULL,
    event       VARCHAR(20) NOT NULL,
    status      VARCHAR(10) NOT NULL DEFAULT 'ok',
    summary     VARCHAR(500) NULL,
    error       VARCHAR(255) NULL,
    depth       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL,
    KEY idx_trr_rule (rule_id, id),
    KEY idx_trr_ticket (ticket_id, created_at),
    KEY idx_trr_tenant (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Χρονικοί κανόνες: μία εκτέλεση ανά ticket για κάθε «αφετηρία» (π.χ. το τελευταίο μήνυμα πελάτη)
CREATE TABLE IF NOT EXISTS ticket_rule_fired (
    rule_id     INT UNSIGNED NOT NULL,
    ticket_id   INT UNSIGNED NOT NULL,
    anchor      VARCHAR(40) NOT NULL,
    fired_at    DATETIME NOT NULL,
    PRIMARY KEY (rule_id, ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Πότε άλλαξε τελευταία φορά η κατηγορία κατάστασης (για «σε αναμονή για Χ ημέρες»)
ALTER TABLE tickets ADD COLUMN IF NOT EXISTS status_changed_at DATETIME NULL AFTER status_category;
UPDATE tickets SET status_changed_at = COALESCE(updated_at, created_at) WHERE status_changed_at IS NULL;

-- ------------------------------------------------------------------ πολλά πρότυπα email ανά γεγονός και «ποιο πρότυπο φεύγει»
-- Κάθε γεγονός (παραλαβή, εκτός ωραρίου, επίλυση, αξιολόγηση, σύνδεσμος πύλης) έχει πολλά ονομασμένα πρότυπα.
-- Πρότυπα με ίδιο γεγονός και όνομα σε άλλη γλώσσα είναι μεταφράσεις του ίδιου προτύπου.
ALTER TABLE ticket_templates ADD COLUMN IF NOT EXISTS name VARCHAR(120) NULL AFTER `key`;
ALTER TABLE ticket_templates ADD COLUMN IF NOT EXISTS layout_id INT UNSIGNED NULL AFTER body;
ALTER TABLE ticket_templates ADD COLUMN IF NOT EXISTS created_at DATETIME NULL AFTER active;
ALTER TABLE ticket_templates ADD INDEX IF NOT EXISTS idx_tt_name (tenant_id, `key`, name);

-- Σετ προτύπων (π.χ. «Λογιστήριο»): ορίζεται στο ticket με το χέρι ή από αυτοματισμό
CREATE TABLE IF NOT EXISTS ticket_template_sets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL,
    UNIQUE KEY uq_tts_name (tenant_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ανάθεση: για γραμμή (scope = default|set|type|category|priority|channel|department|mailbox, ref = id ή κωδικός)
-- και γεγονός, ποιο πρότυπο φεύγει. template_id NULL = κανένα email. Χωρίς εγγραφή: ισχύει το επόμενο επίπεδο.
CREATE TABLE IF NOT EXISTS ticket_template_map (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    scope       VARCHAR(12) NOT NULL,
    ref         VARCHAR(40) NOT NULL DEFAULT '',
    event       VARCHAR(30) NOT NULL,
    template_id INT UNSIGNED NULL,
    updated_at  DATETIME NULL,
    UNIQUE KEY uq_ttm (tenant_id, scope, ref, event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Επιλογή στο ίδιο το ticket: σετ και πρότυπο ανά γεγονός (JSON {"ack": 12, "solved": 0}· 0 = κανένα email)
ALTER TABLE tickets ADD COLUMN IF NOT EXISTS email_set_id INT UNSIGNED NULL AFTER tags;
ALTER TABLE tickets ADD COLUMN IF NOT EXISTS email_templates VARCHAR(500) NULL AFTER email_set_id;
-- Ποιο πρότυπο χρησιμοποιήθηκε σε κάθε αυτόματο email (αρχείο email)
ALTER TABLE ticket_messages ADD COLUMN IF NOT EXISTS template_id INT UNSIGNED NULL AFTER via;

-- Backfill: το σημερινό πρότυπο κάθε γεγονότος γίνεται «Προεπιλογή», οι παραλλαγές τμήματος «Προεπιλογή – <τμήμα>»
UPDATE ticket_templates t LEFT JOIN ticket_departments d ON d.id = t.department_id
SET t.name = IF(t.department_id IS NULL, 'Προεπιλογή', CONCAT('Προεπιλογή – ', COALESCE(d.name, CONCAT('τμήμα ', t.department_id))))
WHERE t.name IS NULL;
UPDATE ticket_templates SET created_at = COALESCE(updated_at, NOW()) WHERE created_at IS NULL;
-- … και η ανάθεσή τους (μόνο την πρώτη φορά, ώστε να μην επανέρχονται γραμμές που άλλαξε ο χρήστης):
-- τμήματος → γραμμή τμήματος, γενικό → προεπιλογή (ανενεργό = κανένα email)
INSERT IGNORE INTO ticket_template_map (tenant_id, scope, ref, event, template_id, updated_at)
SELECT t.tenant_id, 'department', CAST(t.department_id AS CHAR), t.`key`, IF(t.active = 1, t.id, NULL), NOW() FROM ticket_templates t
WHERE t.department_id IS NOT NULL AND t.language = 'el' AND NOT EXISTS (SELECT 1 FROM ticket_template_map m WHERE m.tenant_id = t.tenant_id);
INSERT IGNORE INTO ticket_template_map (tenant_id, scope, ref, event, template_id, updated_at)
SELECT t.tenant_id, 'default', '', t.`key`, IF(t.active = 1, t.id, NULL), NOW() FROM ticket_templates t
WHERE t.department_id IS NULL AND t.language = 'el' AND NOT EXISTS (SELECT 1 FROM ticket_template_map m WHERE m.tenant_id = t.tenant_id AND m.scope = 'default');

-- Σχεδίαση email: περιγραφή, κατηγορία, αρχειοθέτηση, ετικέτα έκδοσης, αποθηκευμένα τμήματα (blocks για επαναχρησιμοποίηση)
ALTER TABLE ticket_email_layouts ADD COLUMN IF NOT EXISTS description VARCHAR(500) NULL AFTER name;
ALTER TABLE ticket_email_layouts ADD COLUMN IF NOT EXISTS category VARCHAR(60) NULL AFTER description;
ALTER TABLE ticket_email_layouts ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL AFTER is_default;
ALTER TABLE ticket_email_layouts ADD COLUMN IF NOT EXISTS created_by INT UNSIGNED NULL AFTER updated_by;
ALTER TABLE ticket_email_layout_versions ADD COLUMN IF NOT EXISTS label VARCHAR(120) NULL AFTER name;
CREATE TABLE IF NOT EXISTS ticket_email_snippets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    blocks      MEDIUMTEXT NOT NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NULL,
    updated_at  DATETIME NULL,
    KEY idx_tes_tenant (tenant_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

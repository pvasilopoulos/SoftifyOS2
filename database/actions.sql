-- Κουμπιά ενεργειών στις σελίδες εγγραφών (Ρυθμίσεις → Κουμπιά ενεργειών). Idempotent.

CREATE TABLE IF NOT EXISTS crm_action_buttons (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    entity        VARCHAR(40) NOT NULL,
    name          VARCHAR(80) NOT NULL,
    description   VARCHAR(255) NULL,
    icon          VARCHAR(40) NULL,
    style         VARCHAR(20) NOT NULL DEFAULT 'ghost',
    action        VARCHAR(30) NOT NULL,
    config        JSON NOT NULL,
    roles         JSON NULL,
    conditions    JSON NULL,
    confirm_text  VARCHAR(255) NULL,
    placement     VARCHAR(20) NOT NULL DEFAULT 'header',
    position      INT NOT NULL DEFAULT 0,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    run_count     INT UNSIGNED NOT NULL DEFAULT 0,
    last_run_at   DATETIME NULL,
    created_by    INT UNSIGNED NULL,
    updated_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NULL,
    deleted_at    DATETIME NULL,
    KEY idx_ab_list (tenant_id, entity, deleted_at, active, position),
    CONSTRAINT fk_ab_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ιστορικό εκτελέσεων (ποιος, πότε, σε ποια εγγραφή, αποτέλεσμα)
CREATE TABLE IF NOT EXISTS crm_action_runs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    button_id     INT UNSIGNED NOT NULL,
    entity        VARCHAR(40) NOT NULL,
    record_id     INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NULL,
    status        VARCHAR(20) NOT NULL,
    message       VARCHAR(500) NULL,
    ms            INT UNSIGNED NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL,
    KEY idx_ar_button (tenant_id, button_id, created_at),
    CONSTRAINT fk_ar_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

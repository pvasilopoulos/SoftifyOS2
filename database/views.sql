-- Αποθηκευμένες προβολές λίστας και διατάξεις σελίδας εγγραφής, ανά οργανισμό / ρόλο / χρήστη. Idempotent.

-- Προβολές λίστας: όνομα + στήλες + ορατά φίλτρα + τιμές φίλτρων + ταξινόμηση/διάταξη
CREATE TABLE IF NOT EXISTS crm_saved_views (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    entity       VARCHAR(40) NOT NULL,
    name         VARCHAR(120) NOT NULL,
    description  VARCHAR(500) NULL,
    icon         VARCHAR(40) NULL,
    color        VARCHAR(20) NULL,
    scope        ENUM('tenant','role','user') NOT NULL DEFAULT 'user',
    scope_id     INT UNSIGNED NOT NULL DEFAULT 0,
    config       JSON NOT NULL,
    query        JSON NOT NULL,
    locked       TINYINT(1) NOT NULL DEFAULT 0,
    is_default   TINYINT(1) NOT NULL DEFAULT 0,
    position     INT NOT NULL DEFAULT 0,
    created_by   INT UNSIGNED NULL,
    updated_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NULL,
    deleted_at   DATETIME NULL,
    KEY idx_sv_list (tenant_id, entity, deleted_at, scope, scope_id),
    CONSTRAINT fk_sv_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Διατάξεις σελίδας εγγραφής: καρτέλες, ενότητες, πεδία, στοιχεία
CREATE TABLE IF NOT EXISTS crm_record_layouts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    entity       VARCHAR(40) NOT NULL,
    name         VARCHAR(120) NOT NULL,
    description  VARCHAR(500) NULL,
    scope        ENUM('tenant','role','user') NOT NULL DEFAULT 'user',
    scope_id     INT UNSIGNED NOT NULL DEFAULT 0,
    config       JSON NOT NULL,
    rules        JSON NULL,
    locked       TINYINT(1) NOT NULL DEFAULT 0,
    is_default   TINYINT(1) NOT NULL DEFAULT 0,
    position     INT NOT NULL DEFAULT 0,
    created_by   INT UNSIGNED NULL,
    updated_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NULL,
    deleted_at   DATETIME NULL,
    KEY idx_rl_list (tenant_id, entity, deleted_at, scope, scope_id),
    CONSTRAINT fk_rl_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Προσωπικές επιλογές: τελευταία/προεπιλεγμένη προβολή, καρφιτσωμένες, προσωρινές αλλαγές σε προβολή, διάταξη
CREATE TABLE IF NOT EXISTS crm_view_prefs (
    tenant_id    INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    kind         VARCHAR(20) NOT NULL,
    entity       VARCHAR(40) NOT NULL,
    data         JSON NOT NULL,
    updated_at   DATETIME NULL,
    PRIMARY KEY (tenant_id, user_id, kind, entity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

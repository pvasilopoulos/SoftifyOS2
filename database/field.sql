-- Εφαρμογή επισκέψεων (κινητό): check-in / check-out με GPS, σημειώσεις, φωτογραφίες, υπογραφή.
-- Idempotent: τρέχει με ασφάλεια σε κάθε deploy (database/migrate.php).

CREATE TABLE IF NOT EXISTS crm_visits (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED NOT NULL,
    activity_id     INT UNSIGNED NULL,
    company_id      INT UNSIGNED NULL,
    branch_id       INT UNSIGNED NULL,
    client_uuid     CHAR(36) NOT NULL,
    status          VARCHAR(12) NOT NULL DEFAULT 'in',
    check_in_at     DATETIME NOT NULL,
    check_in_lat    DECIMAL(10,7) NULL,
    check_in_lng    DECIMAL(10,7) NULL,
    check_in_acc    INT UNSIGNED NULL,
    check_in_dist   INT UNSIGNED NULL,
    check_out_at    DATETIME NULL,
    check_out_lat   DECIMAL(10,7) NULL,
    check_out_lng   DECIMAL(10,7) NULL,
    notes           TEXT NULL,
    signer_name     VARCHAR(150) NULL,
    signature_path  VARCHAR(255) NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_visit_uuid (tenant_id, client_uuid),
    KEY idx_visit_user_day (tenant_id, user_id, check_in_at),
    KEY idx_visit_activity (activity_id),
    KEY idx_visit_branch (branch_id),
    CONSTRAINT fk_visit_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_visit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_visit_photos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    visit_id    INT UNSIGNED NOT NULL,
    client_uuid CHAR(36) NOT NULL,
    path        VARCHAR(255) NOT NULL,
    mime        VARCHAR(40) NOT NULL,
    size        INT UNSIGNED NOT NULL DEFAULT 0,
    caption     VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_photo_uuid (tenant_id, client_uuid),
    KEY idx_photo_visit (visit_id),
    CONSTRAINT fk_photo_visit FOREIGN KEY (visit_id) REFERENCES crm_visits (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Συντεταγμένες υποκαταστήματος (συμπληρώνονται από το πρώτο ακριβές check-in)
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS lat DECIMAL(10,7) NULL AFTER country;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS lng DECIMAL(10,7) NULL AFTER lat;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('crm.visits', 'Εφαρμογή επισκέψεων', 'Επισκέψεις από το κινητό: check-in με GPS, φωτογραφίες, υπογραφή', 'crm', 1);

-- Όποιος ρόλος δημιουργεί δραστηριότητες παίρνει και την εφαρμογή επισκέψεων
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.name IN ('crm.activities.create', 'crm.activities.*')
JOIN permissions p ON p.name = 'crm.visits';

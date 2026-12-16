-- Διαχείριση αρχείων: αρχεία σε κάθε εγγραφή (πελάτης, επαφή, ευκαιρία, υποκατάστημα, προσφορά, τιμολόγιο)
-- και γενικά αρχεία οργανισμού. Εκδόσεις, φάκελοι, κάδος. Idempotent.

CREATE TABLE IF NOT EXISTS files (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    entity_type  VARCHAR(30) NOT NULL,
    entity_id    INT UNSIGNED NOT NULL,
    folder       VARCHAR(190) NOT NULL DEFAULT '',
    name         VARCHAR(255) NOT NULL,
    ext          VARCHAR(20) NOT NULL DEFAULT '',
    mime         VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
    size         BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256       CHAR(64) NOT NULL,
    path         VARCHAR(255) NOT NULL,
    version      INT UNSIGNED NOT NULL DEFAULT 1,
    description  VARCHAR(1000) NULL,
    tags         VARCHAR(255) NULL,
    starred      TINYINT(1) NOT NULL DEFAULT 0,
    downloads    INT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by  INT UNSIGNED NULL,
    updated_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NULL,
    deleted_at   DATETIME NULL,
    deleted_by   INT UNSIGNED NULL,
    KEY idx_files_entity (tenant_id, entity_type, entity_id, deleted_at),
    KEY idx_files_tenant (tenant_id, deleted_at, created_at),
    KEY idx_files_hash (tenant_id, sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Προηγούμενες εκδόσεις (η τρέχουσα είναι πάντα στο files)
CREATE TABLE IF NOT EXISTS file_versions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    file_id      INT UNSIGNED NOT NULL,
    version      INT UNSIGNED NOT NULL,
    name         VARCHAR(255) NOT NULL,
    ext          VARCHAR(20) NOT NULL DEFAULT '',
    mime         VARCHAR(120) NOT NULL,
    size         BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256       CHAR(64) NOT NULL,
    path         VARCHAR(255) NOT NULL,
    uploaded_by  INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    KEY idx_fv_file (file_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Φάκελοι (και άδειοι) ανά εγγραφή· η διαδρομή χωρίζεται με /
CREATE TABLE IF NOT EXISTS file_folders (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    entity_type  VARCHAR(30) NOT NULL,
    entity_id    INT UNSIGNED NOT NULL,
    path         VARCHAR(190) NOT NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    UNIQUE KEY uq_folder (tenant_id, entity_type, entity_id, path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('files.view',   'Προβολή αρχείων',    'Προβολή, προεπισκόπηση και λήψη αρχείων στις εγγραφές που βλέπει ο χρήστης', 'files', 1),
('files.upload', 'Ανέβασμα αρχείων',   'Ανέβασμα αρχείων και νέων εκδόσεων, δημιουργία φακέλων', 'files', 1),
('files.edit',   'Διαχείριση αρχείων', 'Μετονομασία, μετακίνηση, περιγραφή, ετικέτες, επαναφορά έκδοσης', 'files', 1),
('files.delete', 'Διαγραφή αρχείων',   'Μεταφορά στον κάδο, επαναφορά και οριστική διαγραφή', 'files', 1);

-- Όποιος βλέπει πελάτες βλέπει και ανεβάζει αρχεία· όποιος επεξεργάζεται πελάτες τα διαχειρίζεται· όποιος διαγράφει, διαγράφει
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.name IN ('crm.companies.view', 'crm.companies.*', 'crm.*')
JOIN permissions p ON p.name IN ('files.view', 'files.upload');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.name IN ('crm.companies.edit', 'crm.companies.*', 'crm.*')
JOIN permissions p ON p.name = 'files.edit';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.name IN ('crm.companies.delete', 'crm.companies.*', 'crm.*')
JOIN permissions p ON p.name = 'files.delete';

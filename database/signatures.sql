-- Ψηφιακές υπογραφές σε εγγραφές (σήμερα: όλα τα παραστατικά του crm_documents — προσφορές, τιμολόγια
-- και όποιος τύπος προστεθεί στο μέλλον). Η εικόνα της υπογραφής φυλάσσεται στο storage/signatures/.
-- Κρατιέται αποτύπωμα (sha256) του παραστατικού τη στιγμή της υπογραφής, ώστε να φαίνεται αν άλλαξε μετά.

CREATE TABLE IF NOT EXISTS crm_signatures (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NOT NULL,
    entity_type   VARCHAR(40)  NOT NULL,
    entity_id     INT UNSIGNED NOT NULL,
    role          VARCHAR(20)  NOT NULL DEFAULT 'customer',
    signer_name   VARCHAR(150) NOT NULL,
    signer_title  VARCHAR(150) NULL,
    signer_email  VARCHAR(190) NULL,
    path          VARCHAR(255) NOT NULL,
    image_sha256  CHAR(64)     NOT NULL,
    doc_hash      CHAR(64)     NULL,
    doc_number    VARCHAR(40)  NULL,
    doc_total     DECIMAL(14,2) NULL,
    lat           DECIMAL(10,7) NULL,
    lng           DECIMAL(10,7) NULL,
    ip            VARCHAR(45)  NULL,
    user_agent    VARCHAR(255) NULL,
    signed_by     INT UNSIGNED NULL,
    signed_at     DATETIME     NOT NULL,
    voided_at     DATETIME     NULL,
    voided_by     INT UNSIGNED NULL,
    void_reason   VARCHAR(255) NULL,
    KEY idx_sig_entity (tenant_id, entity_type, entity_id),
    CONSTRAINT fk_sig_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('crm.documents.sign', 'Λήψη υπογραφής σε παραστατικά', 'Υπογραφή πελάτη ή εκπροσώπου σε προσφορές, τιμολόγια και κάθε παραστατικό, και ακύρωση υπογραφής', 'crm', 1);

-- Όποιος επεξεργάζεται προσφορές ή τιμολόγια παίρνει και τη λήψη υπογραφής (ρόλοι και ατομικά δικαιώματα).
-- Μόνο την πρώτη φορά (σημάδι στο settings), ώστε ένα δικαίωμα που αφαίρεσε ο διαχειριστής να μην ξαναμπαίνει σε κάθε deploy.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT DISTINCT rp.role_id, np.id
FROM role_permissions rp
JOIN permissions op ON op.id = rp.permission_id AND op.name IN ('crm.quotes.edit', 'crm.invoices.edit', 'crm.quotes.*', 'crm.invoices.*')
JOIN permissions np ON np.name = 'crm.documents.sign'
WHERE NOT EXISTS (SELECT 1 FROM settings s WHERE s.`key` = 'grant_crm_documents_sign');

INSERT IGNORE INTO user_permissions (user_id, permission_id, effect, reason, granted_by, expires_at, created_at)
SELECT up.user_id, np.id, up.effect, up.reason, up.granted_by, up.expires_at, NOW()
FROM user_permissions up
JOIN permissions op ON op.id = up.permission_id AND op.name IN ('crm.quotes.edit', 'crm.invoices.edit')
JOIN permissions np ON np.name = 'crm.documents.sign'
WHERE NOT EXISTS (SELECT 1 FROM settings s WHERE s.`key` = 'grant_crm_documents_sign');

INSERT IGNORE INTO settings (`key`, value) VALUES ('grant_crm_documents_sign', '1');

-- AI βοηθός (Claude): καταγραφή χρήσης και δικαίωμα. Idempotent.

CREATE TABLE IF NOT EXISTS ai_requests (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id     INT UNSIGNED NULL,
    user_id       INT UNSIGNED NULL,
    feature       VARCHAR(40) NOT NULL,
    entity_type   VARCHAR(40) NULL,
    entity_id     VARCHAR(190) NULL,
    model         VARCHAR(60) NOT NULL,
    status        VARCHAR(20) NOT NULL,
    input_tokens  INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    duration_ms   INT UNSIGNED NOT NULL DEFAULT 0,
    error         VARCHAR(500) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_tenant (tenant_id, created_at),
    KEY idx_ai_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('ai.use', 'AI βοηθός', 'Σύνοψη πελάτη, πρόταση επόμενης ενέργειας, προσχέδιο απάντησης email, αναζήτηση με φυσική γλώσσα', 'ai', 1);

-- Όποιος βλέπει πελάτες παίρνει και τον AI βοηθό
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT rp.role_id, p.id FROM role_permissions rp
JOIN permissions pa ON pa.id = rp.permission_id AND pa.name IN ('crm.companies.view', 'crm.companies.*', 'crm.*')
JOIN permissions p ON p.name = 'ai.use';

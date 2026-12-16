-- Αναλυτική καταγραφή ενεργειών: πλαίσιο αιτήματος, σοβαρότητα, ετικέτα εγγραφής. Idempotent.

ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS severity VARCHAR(10) NOT NULL DEFAULT 'info' AFTER action;
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS entity_label VARCHAR(190) NULL AFTER entity_id;
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS method VARCHAR(8) NULL AFTER user_agent;
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS url VARCHAR(500) NULL AFTER method;
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS request_id CHAR(16) NULL AFTER url;
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS session_hash CHAR(16) NULL AFTER request_id;

ALTER TABLE audit_logs ADD INDEX IF NOT EXISTS idx_al_request (request_id);
ALTER TABLE audit_logs ADD INDEX IF NOT EXISTS idx_al_severity (severity, created_at);
ALTER TABLE audit_logs ADD INDEX IF NOT EXISTS idx_al_tenant_created (tenant_id, created_at);
ALTER TABLE audit_logs ADD INDEX IF NOT EXISTS idx_al_session (session_hash);

-- Σοβαρότητα για τις παλιές εγγραφές
UPDATE audit_logs SET severity = 'warning'
WHERE severity = 'info' AND (action LIKE '%failed%' OR action LIKE '%deleted%' OR action LIKE 'security.%');
UPDATE audit_logs SET severity = 'notice'
WHERE severity = 'info' AND (action LIKE 'permission.%' OR action LIKE 'role.%' OR action LIKE 'settings.%' OR action LIKE 'user.%'
    OR action LIKE 'tenant.%' OR action LIKE '%exported%' OR action LIKE 'profile.%');
UPDATE audit_logs SET severity = 'critical'
WHERE action IN ('profile.2fa_disabled', 'user.impersonate', 'settings.purged', 'user.deleted', 'role.deleted', 'tenant.deleted', 'permission.deleted');

-- =====================================================================
-- Microsoft 365: σύνδεση με λογαριασμό Microsoft και connector για Email / Ημερολόγιο (Microsoft Graph).
-- Idempotent: τρέχει με ασφάλεια και σε υπάρχουσα βάση (php database/migrate_microsoft.php).
-- =====================================================================

CREATE TABLE IF NOT EXISTS oauth_accounts (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL,
    provider         VARCHAR(20)  NOT NULL,
    provider_uid     VARCHAR(64)  NOT NULL COMMENT 'Microsoft: oid του χρήστη',
    provider_tenant  VARCHAR(64)  NULL     COMMENT 'Microsoft: tid του καταλόγου',
    email            VARCHAR(190) NULL,
    name             VARCHAR(190) NULL,
    access_token     TEXT         NULL     COMMENT 'κρυπτογραφημένο',
    refresh_token    TEXT         NULL     COMMENT 'κρυπτογραφημένο',
    token_expires_at DATETIME     NULL,
    scopes           VARCHAR(500) NULL     COMMENT 'scopes του connector (κενό = μόνο σύνδεση)',
    last_error       VARCHAR(255) NULL,
    last_login_at    DATETIME     NULL,
    connected_at     DATETIME     NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_oauth_provider_uid (provider, provider_uid),
    UNIQUE KEY uq_oauth_user_provider (user_id, provider),
    CONSTRAINT fk_oauth_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('m365.*',        'Microsoft 365: όλα',              'Κάθε δικαίωμα Microsoft 365',                                   'm365', 1),
('m365.connect',  'Σύνδεση λογαριασμού Microsoft',   'Σύνδεση του προσωπικού λογαριασμού Microsoft 365 (Email, Ημερολόγιο)', 'm365', 1),
('m365.mail',     'Email (Outlook)',                 'Ανάγνωση και αποστολή email από τον συνδεδεμένο λογαριασμό',     'm365', 1),
('m365.calendar', 'Ημερολόγιο (Outlook)',            'Προβολή και δημιουργία συναντήσεων στο ημερολόγιο Outlook',     'm365', 1);

-- Κάθε χρήστης μπορεί να συνδέσει τον δικό του λογαριασμό (κληρονομείται από όλους τους ρόλους)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('m365.connect', 'm365.mail', 'm365.calendar')
WHERE r.name = 'user';

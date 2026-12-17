-- Ειδοποιήσεις σε όλη την εφαρμογή: κουδούνι, σελίδα, προτιμήσεις ανά χρήστη, προεπιλογές οργανισμού, ανακοινώσεις.
-- Idempotent: τρέχει ξανά με ασφάλεια (database/migrate.php).

-- Μία γραμμή ανά παραλήπτη. tenant_id NULL = ειδοποίηση λογαριασμού (π.χ. ασφάλεια), φαίνεται σε κάθε οργανισμό.
CREATE TABLE IF NOT EXISTS notifications (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id    INT UNSIGNED  NULL,
    user_id      INT UNSIGNED  NOT NULL,
    category     VARCHAR(30)   NOT NULL,
    type         VARCHAR(60)   NOT NULL,
    title        VARCHAR(200)  NOT NULL,
    body         VARCHAR(600)  NULL,
    url          VARCHAR(500)  NULL,
    icon         VARCHAR(30)   NULL,
    entity_type  VARCHAR(30)   NULL,
    entity_id    INT UNSIGNED  NULL,
    actor_id     INT UNSIGNED  NULL,
    priority     TINYINT       NOT NULL DEFAULT 0,      -- 0 κανονική, 1 υψηλή
    browser      TINYINT(1)    NOT NULL DEFAULT 0,      -- να εμφανιστεί και ως ειδοποίηση browser
    group_key    VARCHAR(120)  NULL,                    -- για να μη διπλασιάζονται (π.χ. υπενθύμιση της ίδιας εργασίας)
    announcement_id INT UNSIGNED NULL,
    created_at   DATETIME      NOT NULL,
    read_at      DATETIME      NULL,
    archived_at  DATETIME      NULL,
    PRIMARY KEY (id),
    KEY idx_ntf_user (user_id, archived_at, id),
    KEY idx_ntf_unread (user_id, read_at),
    KEY idx_ntf_group (user_id, group_key),
    KEY idx_ntf_tenant (tenant_id, created_at),
    KEY idx_ntf_ann (announcement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Προτιμήσεις χρήστη ανά κατηγορία (tenant_id 0 = για όλους τους οργανισμούς)
CREATE TABLE IF NOT EXISTS notification_prefs (
    user_id     INT UNSIGNED NOT NULL,
    tenant_id   INT UNSIGNED NOT NULL DEFAULT 0,
    category    VARCHAR(30)  NOT NULL,
    in_app      TINYINT(1)   NOT NULL DEFAULT 1,
    browser     TINYINT(1)   NOT NULL DEFAULT 0,
    updated_at  DATETIME     NOT NULL,
    PRIMARY KEY (user_id, tenant_id, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Γενικές ρυθμίσεις χρήστη: ώρες ησυχίας, ήχος
CREATE TABLE IF NOT EXISTS notification_user_settings (
    user_id      INT UNSIGNED NOT NULL,
    quiet_from   TIME         NULL,
    quiet_to     TIME         NULL,
    sound        TINYINT(1)   NOT NULL DEFAULT 1,
    updated_at   DATETIME     NOT NULL,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ανακοινώσεις διαχειριστή προς μέλη του οργανισμού
CREATE TABLE IF NOT EXISTS notification_announcements (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id    INT UNSIGNED NOT NULL,
    title        VARCHAR(200) NOT NULL,
    body         VARCHAR(600) NULL,
    url          VARCHAR(500) NULL,
    priority     TINYINT      NOT NULL DEFAULT 0,
    audience     TEXT         NOT NULL,       -- JSON: {"all":true} ή {"roles":[..],"teams":[..],"users":[..]}
    recipients   INT UNSIGNED NOT NULL DEFAULT 0,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL,
    PRIMARY KEY (id),
    KEY idx_nann_tenant (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Δικαίωμα διαχείρισης ειδοποιήσεων οργανισμού (προεπιλογές, υποχρεωτικές κατηγορίες, ανακοινώσεις)
INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('org.notifications.manage', 'Διαχείριση ειδοποιήσεων', 'Προεπιλογές ειδοποιήσεων του οργανισμού και αποστολή ανακοινώσεων στα μέλη', 'notifications', 1);

-- Μόνο την πρώτη φορά, ώστε να μην αναιρούνται αλλαγές του διαχειριστή
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = 'org.notifications.manage'
WHERE r.name IN ('admin', 'org_owner') AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.permission_id = p.id);

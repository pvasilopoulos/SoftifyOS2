-- Μηνύματα μεταξύ χρηστών: προσωπικά (dm), ομαδικές συνομιλίες (group) και κανάλια (channel). Idempotent.

CREATE TABLE IF NOT EXISTS msg_channels (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    type            VARCHAR(10)  NOT NULL,              -- dm | group | channel
    name            VARCHAR(80)  NULL,
    topic           VARCHAR(250) NULL,
    is_private      TINYINT(1)   NOT NULL DEFAULT 1,     -- κανάλι: ιδιωτικό (μόνο μέλη) ή δημόσιο (όλοι μπορούν να μπουν)
    dm_key          VARCHAR(40)  NULL,                   -- dm: "μικρότερο_id:μεγαλύτερο_id", ένα ανά ζεύγος
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL,
    updated_at      DATETIME     NULL,
    last_message_at DATETIME     NULL,
    archived_at     DATETIME     NULL,
    UNIQUE KEY uq_msg_dm (tenant_id, dm_key),
    KEY idx_msg_ch_tenant (tenant_id, type, archived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS msg_members (
    channel_id    INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    role          VARCHAR(10)  NOT NULL DEFAULT 'member', -- owner | member
    last_read_id  INT UNSIGNED NOT NULL DEFAULT 0,
    muted         TINYINT(1)   NOT NULL DEFAULT 0,
    joined_at     DATETIME     NOT NULL,
    PRIMARY KEY (channel_id, user_id),
    KEY idx_msg_mem_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS msg_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    channel_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    body        TEXT         NOT NULL,
    kind        VARCHAR(10)  NOT NULL DEFAULT 'text',     -- text | system (π.χ. «προστέθηκε η Μαρία»)
    pinned_at   DATETIME     NULL,
    pinned_by   INT UNSIGNED NULL,
    edited_at   DATETIME     NULL,
    deleted_at  DATETIME     NULL,
    deleted_by  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL,
    -- Κάθε αλλαγή (επεξεργασία, διαγραφή, αντίδραση, καρφίτσωμα) ενημερώνει το updated_at, ώστε το polling να τη φέρνει
    updated_at  DATETIME(3)  NOT NULL,
    KEY idx_msg_channel (channel_id, id),
    KEY idx_msg_updated (channel_id, updated_at),
    FULLTEXT KEY ft_msg_body (body)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS msg_attachments (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    message_id  INT UNSIGNED NOT NULL,
    name        VARCHAR(255) NOT NULL,
    ext         VARCHAR(20)  NOT NULL DEFAULT '',
    mime        VARCHAR(120) NOT NULL,
    size        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256      CHAR(64)     NOT NULL,
    path        VARCHAR(255) NOT NULL,
    created_at  DATETIME     NOT NULL,
    KEY idx_msg_att (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS msg_reactions (
    message_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    emoji       VARCHAR(16)  NOT NULL,
    created_at  DATETIME     NOT NULL,
    PRIMARY KEY (message_id, user_id, emoji)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Παρουσία και «γράφει…»: ενημερώνονται σε κάθε polling
CREATE TABLE IF NOT EXISTS msg_presence (
    tenant_id      INT UNSIGNED NOT NULL,
    user_id        INT UNSIGNED NOT NULL,
    status         VARCHAR(10)  NOT NULL DEFAULT 'auto',  -- auto | busy | away
    last_seen      DATETIME     NULL,
    typing_channel INT UNSIGNED NULL,
    typing_at      DATETIME     NULL,
    PRIMARY KEY (tenant_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Δικαιώματα με πρόθεμα org. ώστε να τα δίνουν και οι ρόλοι οργανισμού
INSERT IGNORE INTO permissions (name, label, description, module, is_system) VALUES
('org.messages.use',   'Μηνύματα',                'Προσωπικά και ομαδικά μηνύματα, συμμετοχή σε κανάλια', 'messages', 1),
('org.messages.admin', 'Διαχείριση καναλιών',     'Δημιουργία καναλιών, διαχείριση μελών, διαγραφή μηνυμάτων άλλων, αρχειοθέτηση', 'messages', 1);

-- Όλοι οι ρόλοι στέλνουν μηνύματα· οι ιδιοκτήτες οργανισμού και οι διαχειριστές διαχειρίζονται κανάλια.
-- Μόνο την πρώτη φορά (όταν κανένας ρόλος δεν έχει το δικαίωμα), ώστε να μην αναιρούνται αλλαγές του διαχειριστή
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = 'org.messages.use'
WHERE NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.permission_id = p.id);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name = 'org.messages.admin'
WHERE r.name IN ('admin', 'org_owner') AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.permission_id = p.id);

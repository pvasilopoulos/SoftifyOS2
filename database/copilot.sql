-- SoftiAI σε κάθε σελίδα: συνομιλίες. Idempotent.
-- messages: το ιστορικό όπως το δέχεται το Messages API (μαζί με τα μπλοκ thinking/tool_use, αμετάβλητα)

CREATE TABLE IF NOT EXISTS ai_conversations (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NULL,
    user_id     INT UNSIGNED NOT NULL,
    title       VARCHAR(190) NOT NULL DEFAULT '',
    page        VARCHAR(255) NULL,
    messages    LONGTEXT NULL,
    proposals   TEXT NULL,
    turns       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_aic_user (user_id, tenant_id, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Το AI της εφαρμογής ονομάζεται SoftiAI
UPDATE permissions SET label = 'SoftiAI' WHERE name = 'ai.use' AND label = 'AI βοηθός';

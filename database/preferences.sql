-- Προσωπικές προτιμήσεις χρηστών (θέμα, αρχική σελίδα, πυκνότητα, κίνηση)
CREATE TABLE IF NOT EXISTS user_preferences (
    user_id      INT UNSIGNED NOT NULL,
    prefs        TEXT         NOT NULL,
    updated_at   DATETIME     NOT NULL,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

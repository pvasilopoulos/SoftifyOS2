-- Αποστολές email (για έλεγχο και διάγνωση· χωρίς το περιεχόμενο)
CREATE TABLE IF NOT EXISTS mail_log (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    to_address  VARCHAR(190) NOT NULL,
    subject     VARCHAR(200) NOT NULL,
    kind        VARCHAR(40)  NOT NULL DEFAULT 'other',
    driver      VARCHAR(20)  NOT NULL,
    status      ENUM('sent','failed') NOT NULL,
    error       VARCHAR(500) NULL,
    created_at  DATETIME     NOT NULL,
    KEY idx_ml_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Σύνδεσμοι ορισμού / επαναφοράς κωδικού (αποθηκεύεται μόνο το hash του token)
CREATE TABLE IF NOT EXISTS password_resets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    purpose     ENUM('reset','invite') NOT NULL DEFAULT 'reset',
    expires_at  DATETIME     NOT NULL,
    used_at     DATETIME     NULL,
    ip          VARCHAR(45)  NULL,
    created_at  DATETIME     NOT NULL,
    UNIQUE KEY uq_pr_token (token_hash),
    KEY idx_pr_user (user_id),
    CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ημερήσια σύνοψη ειδοποιήσεων με email (επιλογή του χρήστη)
ALTER TABLE notification_user_settings ADD COLUMN IF NOT EXISTS email_digest TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE notification_user_settings ADD COLUMN IF NOT EXISTS digest_sent_at DATETIME NULL;

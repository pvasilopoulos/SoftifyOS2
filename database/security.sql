-- Ιστορικό κωδικών (για την πολιτική «όχι επαναχρησιμοποίηση των τελευταίων N κωδικών»)
CREATE TABLE IF NOT EXISTS user_password_history (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    created_at     DATETIME     NOT NULL,
    KEY idx_uph_user (user_id, id),
    CONSTRAINT fk_uph_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

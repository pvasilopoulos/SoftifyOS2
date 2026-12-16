-- Αρχική οθόνη με widgets: διάταξη ανά οργανισμό, ρόλο ή χρήστη. Idempotent.
-- Σειρά προτεραιότητας: χρήστης → ρόλος → οργανισμός → προεπιλογή εφαρμογής.
-- tenant_id = 0 όταν ο χρήστης δεν έχει ενεργό οργανισμό.

CREATE TABLE IF NOT EXISTS dashboard_layouts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL DEFAULT 0,
    scope       VARCHAR(10) NOT NULL,
    scope_id    INT UNSIGNED NOT NULL DEFAULT 0,
    widgets     JSON NOT NULL,
    locked      TINYINT(1) NOT NULL DEFAULT 0,
    updated_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NULL,
    UNIQUE KEY uq_dash_scope (tenant_id, scope, scope_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
--  SoftifyOS - Database schema (MySQL 8+ / MariaDB 10.5+)
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS api_tokens;
DROP TABLE IF EXISTS remember_tokens;
DROP TABLE IF EXISTS user_sessions;
DROP TABLE IF EXISTS user_permissions;
DROP TABLE IF EXISTS user_roles;
DROP TABLE IF EXISTS role_permissions;
DROP TABLE IF EXISTS permissions;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;
DROP TABLE IF EXISTS settings;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Roles (με ιεραρχία: parent_id = κληρονομιά δικαιωμάτων, level = βαθμίδα)
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(64)  NOT NULL,
    label        VARCHAR(100) NOT NULL,
    description  VARCHAR(255) NULL,
    color        CHAR(7)      NOT NULL DEFAULT '#6366f1',
    level        SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    parent_id    INT UNSIGNED NULL,
    is_system    TINYINT(1)   NOT NULL DEFAULT 0,
    scope        ENUM('global','tenant') NOT NULL DEFAULT 'global',
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_roles_name (name),
    KEY idx_roles_parent (parent_id),
    CONSTRAINT fk_roles_parent FOREIGN KEY (parent_id) REFERENCES roles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Permissions (υποστηρίζουν wildcards: "users.*" και "*")
-- ---------------------------------------------------------------------
CREATE TABLE permissions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL,
    label        VARCHAR(150) NOT NULL,
    description  VARCHAR(255) NULL,
    module       VARCHAR(50)  NOT NULL DEFAULT 'general',
    is_system    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permissions_name (name),
    KEY idx_permissions_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id       INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Users
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid                  CHAR(36)     NOT NULL,
    name                  VARCHAR(120) NOT NULL,
    email                 VARCHAR(190) NOT NULL,
    username              VARCHAR(60)  NULL,
    password_hash         VARCHAR(255) NOT NULL,
    status                ENUM('active','pending','suspended') NOT NULL DEFAULT 'active',
    job_title             VARCHAR(120) NULL,
    phone                 VARCHAR(40)  NULL,
    totp_secret           VARCHAR(64)  NULL,
    totp_enabled          TINYINT(1)   NOT NULL DEFAULT 0,
    failed_logins         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until          DATETIME     NULL,
    must_change_password  TINYINT(1)   NOT NULL DEFAULT 0,
    password_changed_at   DATETIME     NULL,
    last_login_at         DATETIME     NULL,
    last_login_ip         VARCHAR(45)  NULL,
    created_by            INT UNSIGNED NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at            DATETIME     NULL,
    UNIQUE KEY uq_users_uuid (uuid),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_status (status),
    KEY idx_users_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Πολλαπλοί ρόλοι ανά χρήστη, με προαιρετική λήξη (προσωρινή ανάθεση)
CREATE TABLE user_roles (
    user_id     INT UNSIGNED NOT NULL,
    role_id     INT UNSIGNED NOT NULL,
    granted_by  INT UNSIGNED NULL,
    expires_at  DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role_id),
    KEY idx_ur_role (role_id),
    CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ατομικές εξαιρέσεις δικαιωμάτων: allow / deny (το deny υπερισχύει πάντα)
CREATE TABLE user_permissions (
    user_id       INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    effect        ENUM('allow','deny') NOT NULL DEFAULT 'allow',
    reason        VARCHAR(255) NULL,
    granted_by    INT UNSIGNED NULL,
    expires_at    DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, permission_id),
    CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_up_perm FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Sessions / tokens / security
-- ---------------------------------------------------------------------
CREATE TABLE user_sessions (
    id             CHAR(64)     NOT NULL PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL,
    ip             VARCHAR(45)  NULL,
    user_agent     VARCHAR(255) NULL,
    created_at     DATETIME     NOT NULL,
    last_activity  DATETIME     NOT NULL,
    revoked_at     DATETIME     NULL,
    KEY idx_us_user (user_id),
    CONSTRAINT fk_us_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE remember_tokens (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    selector    CHAR(24)     NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    expires_at  DATETIME     NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rt_selector (selector),
    CONSTRAINT fk_rt_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_tokens (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    tenant_id     INT UNSIGNED NULL,
    name          VARCHAR(100) NOT NULL,
    token_hash    CHAR(64)     NOT NULL,
    last_four     CHAR(4)      NOT NULL,
    last_used_at  DATETIME     NULL,
    expires_at    DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_hash (token_hash),
    CONSTRAINT fk_api_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier  VARCHAR(190) NOT NULL,
    ip          VARCHAR(45)  NOT NULL,
    success     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL,
    KEY idx_la_lookup (identifier, ip, created_at),
    KEY idx_la_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NULL,
    tenant_id        INT UNSIGNED NULL,
    impersonator_id  INT UNSIGNED NULL,
    action           VARCHAR(100) NOT NULL,
    entity_type      VARCHAR(50)  NULL,
    entity_id        VARCHAR(64)  NULL,
    description      VARCHAR(500) NULL,
    meta             JSON         NULL,
    ip               VARCHAR(45)  NULL,
    user_agent       VARCHAR(255) NULL,
    created_at       DATETIME     NOT NULL,
    KEY idx_al_user (user_id),
    KEY idx_al_tenant (tenant_id),
    KEY idx_al_action (action),
    KEY idx_al_entity (entity_type, entity_id),
    KEY idx_al_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    `key`       VARCHAR(100) NOT NULL PRIMARY KEY,
    value       TEXT         NULL,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

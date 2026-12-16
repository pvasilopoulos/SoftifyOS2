-- Άντληση στοιχείων πελατών από ΑΑΔΕ (RgWsPublic2) και ΓΕΜΗ (Open Data API)
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS gemi_number VARCHAR(20) NULL AFTER tax_office;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS legal_form VARCHAR(150) NULL AFTER gemi_number;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS kad_code VARCHAR(20) NULL AFTER legal_form;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS kad_descr VARCHAR(255) NULL AFTER kad_code;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS registry_status VARCHAR(100) NULL AFTER kad_descr;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS registry_active TINYINT(1) NULL AFTER registry_status;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS start_date DATE NULL AFTER registry_active;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS stop_date DATE NULL AFTER start_date;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS registry_synced_at DATETIME NULL AFTER stop_date;
ALTER TABLE crm_companies ADD INDEX IF NOT EXISTS idx_co_gemi (tenant_id, gemi_number);

-- Μαζικές εργασίες ενημέρωσης (εκτελούνται σε βήματα από τη σελίδα της εργασίας)
CREATE TABLE IF NOT EXISTS crm_registry_jobs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    sources VARCHAR(30) NOT NULL,
    mode VARCHAR(20) NOT NULL DEFAULT 'fill',
    fields TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    total INT UNSIGNED NOT NULL DEFAULT 0,
    processed INT UNSIGNED NOT NULL DEFAULT 0,
    updated INT UNSIGNED NOT NULL DEFAULT 0,
    failed INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    KEY idx_rj_tenant (tenant_id, created_at),
    CONSTRAINT fk_rj_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS crm_registry_job_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    message VARCHAR(500) NULL,
    changes TEXT NULL,
    processed_at DATETIME NULL,
    KEY idx_rji_job (job_id, status),
    CONSTRAINT fk_rji_job FOREIGN KEY (job_id) REFERENCES crm_registry_jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

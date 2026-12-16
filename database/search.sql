-- =====================================================================
-- Προηγμένη αναζήτηση πελάτη: «Διακριτικός τίτλος» σε πελάτες, υποκαταστήματα και χώρους.
-- Idempotent: php database/migrate_search.php
-- =====================================================================
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS trade_name VARCHAR(190) NULL AFTER name;
ALTER TABLE crm_branches  ADD COLUMN IF NOT EXISTS trade_name VARCHAR(150) NULL AFTER name;
ALTER TABLE crm_spaces    ADD COLUMN IF NOT EXISTS trade_name VARCHAR(150) NULL AFTER name;
CREATE INDEX IF NOT EXISTS idx_co_trade ON crm_companies (tenant_id, trade_name);
CREATE INDEX IF NOT EXISTS idx_br_trade ON crm_branches (tenant_id, trade_name);
CREATE INDEX IF NOT EXISTS idx_sp_trade ON crm_spaces (tenant_id, trade_name);
CREATE INDEX IF NOT EXISTS idx_co_vat ON crm_companies (tenant_id, vat_number);

-- Υποκατάστημα πελάτη σε προσφορές και τιμολόγια
ALTER TABLE crm_documents ADD COLUMN IF NOT EXISTS branch_id INT UNSIGNED NULL AFTER company_id;
CREATE INDEX IF NOT EXISTS idx_doc_branch ON crm_documents (tenant_id, branch_id);

-- Υποκατάστημα πελάτη σε ευκαιρίες και δραστηριότητες
ALTER TABLE crm_deals      ADD COLUMN IF NOT EXISTS branch_id INT UNSIGNED NULL AFTER company_id;
ALTER TABLE crm_activities ADD COLUMN IF NOT EXISTS branch_id INT UNSIGNED NULL AFTER company_id;
CREATE INDEX IF NOT EXISTS idx_deal_branch ON crm_deals (tenant_id, branch_id);
CREATE INDEX IF NOT EXISTS idx_act_branch ON crm_activities (tenant_id, branch_id);

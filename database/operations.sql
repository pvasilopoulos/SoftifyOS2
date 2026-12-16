-- Λειτουργία & σύμβαση σε υποκαταστήματα / χώρους, νομός & κινητό σε πελάτες (idempotent)
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS mobile VARCHAR(40) NULL AFTER phone;
ALTER TABLE crm_companies ADD COLUMN IF NOT EXISTS region_id INT UNSIGNED NULL AFTER city;
ALTER TABLE crm_branches  ADD COLUMN IF NOT EXISTS region_id INT UNSIGNED NULL AFTER region;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS season_months TINYINT UNSIGNED NULL AFTER notes;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS fee_schedule_id INT UNSIGNED NULL AFTER season_months;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS start_year SMALLINT UNSIGNED NULL AFTER fee_schedule_id;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS end_year SMALLINT UNSIGNED NULL AFTER start_year;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS ongoing_status_id INT UNSIGNED NULL AFTER end_year;
ALTER TABLE crm_branches ADD COLUMN IF NOT EXISTS drive_id INT UNSIGNED NULL AFTER ongoing_status_id;
ALTER TABLE crm_spaces ADD COLUMN IF NOT EXISTS season_months TINYINT UNSIGNED NULL AFTER notes;
ALTER TABLE crm_spaces ADD COLUMN IF NOT EXISTS fee_schedule_id INT UNSIGNED NULL AFTER season_months;
ALTER TABLE crm_spaces ADD COLUMN IF NOT EXISTS start_year SMALLINT UNSIGNED NULL AFTER fee_schedule_id;
ALTER TABLE crm_spaces ADD COLUMN IF NOT EXISTS end_year SMALLINT UNSIGNED NULL AFTER start_year;
ALTER TABLE crm_spaces ADD COLUMN IF NOT EXISTS ongoing_status_id INT UNSIGNED NULL AFTER end_year;
ALTER TABLE crm_spaces ADD COLUMN IF NOT EXISTS drive_id INT UNSIGNED NULL AFTER ongoing_status_id;
CREATE INDEX IF NOT EXISTS idx_co_region ON crm_companies (tenant_id, region_id);
CREATE INDEX IF NOT EXISTS idx_br_region ON crm_branches (tenant_id, region_id);
CREATE INDEX IF NOT EXISTS idx_br_status ON crm_branches (tenant_id, ongoing_status_id);
CREATE INDEX IF NOT EXISTS idx_sp_status ON crm_spaces (tenant_id, ongoing_status_id);

-- Λίστα «Νομοί» για κάθε οργανισμό που δεν την έχει
INSERT INTO crm_lists (tenant_id, list, label, color, position)
SELECT t.id, 'region', r.label, '#64748b', r.pos FROM tenants t
JOIN (SELECT 'Αιτωλοακαρνανία' AS label, 0 AS pos
      UNION ALL SELECT 'Αργολίδα' AS label, 1 AS pos
      UNION ALL SELECT 'Αρκαδία' AS label, 2 AS pos
      UNION ALL SELECT 'Άρτα' AS label, 3 AS pos
      UNION ALL SELECT 'Αττική' AS label, 4 AS pos
      UNION ALL SELECT 'Αχαΐα' AS label, 5 AS pos
      UNION ALL SELECT 'Βοιωτία' AS label, 6 AS pos
      UNION ALL SELECT 'Γρεβενά' AS label, 7 AS pos
      UNION ALL SELECT 'Δράμα' AS label, 8 AS pos
      UNION ALL SELECT 'Δωδεκάνησα' AS label, 9 AS pos
      UNION ALL SELECT 'Έβρος' AS label, 10 AS pos
      UNION ALL SELECT 'Εύβοια' AS label, 11 AS pos
      UNION ALL SELECT 'Ευρυτανία' AS label, 12 AS pos
      UNION ALL SELECT 'Ζάκυνθος' AS label, 13 AS pos
      UNION ALL SELECT 'Ηλεία' AS label, 14 AS pos
      UNION ALL SELECT 'Ημαθία' AS label, 15 AS pos
      UNION ALL SELECT 'Ηράκλειο' AS label, 16 AS pos
      UNION ALL SELECT 'Θεσπρωτία' AS label, 17 AS pos
      UNION ALL SELECT 'Θεσσαλονίκη' AS label, 18 AS pos
      UNION ALL SELECT 'Ιωάννινα' AS label, 19 AS pos
      UNION ALL SELECT 'Καβάλα' AS label, 20 AS pos
      UNION ALL SELECT 'Καρδίτσα' AS label, 21 AS pos
      UNION ALL SELECT 'Καστοριά' AS label, 22 AS pos
      UNION ALL SELECT 'Κέρκυρα' AS label, 23 AS pos
      UNION ALL SELECT 'Κεφαλληνία' AS label, 24 AS pos
      UNION ALL SELECT 'Κιλκίς' AS label, 25 AS pos
      UNION ALL SELECT 'Κοζάνη' AS label, 26 AS pos
      UNION ALL SELECT 'Κορινθία' AS label, 27 AS pos
      UNION ALL SELECT 'Κυκλάδες' AS label, 28 AS pos
      UNION ALL SELECT 'Λακωνία' AS label, 29 AS pos
      UNION ALL SELECT 'Λάρισα' AS label, 30 AS pos
      UNION ALL SELECT 'Λασίθι' AS label, 31 AS pos
      UNION ALL SELECT 'Λέσβος' AS label, 32 AS pos
      UNION ALL SELECT 'Λευκάδα' AS label, 33 AS pos
      UNION ALL SELECT 'Μαγνησία' AS label, 34 AS pos
      UNION ALL SELECT 'Μεσσηνία' AS label, 35 AS pos
      UNION ALL SELECT 'Ξάνθη' AS label, 36 AS pos
      UNION ALL SELECT 'Πέλλα' AS label, 37 AS pos
      UNION ALL SELECT 'Πιερία' AS label, 38 AS pos
      UNION ALL SELECT 'Πρέβεζα' AS label, 39 AS pos
      UNION ALL SELECT 'Ρέθυμνο' AS label, 40 AS pos
      UNION ALL SELECT 'Ροδόπη' AS label, 41 AS pos
      UNION ALL SELECT 'Σάμος' AS label, 42 AS pos
      UNION ALL SELECT 'Σέρρες' AS label, 43 AS pos
      UNION ALL SELECT 'Τρίκαλα' AS label, 44 AS pos
      UNION ALL SELECT 'Φθιώτιδα' AS label, 45 AS pos
      UNION ALL SELECT 'Φλώρινα' AS label, 46 AS pos
      UNION ALL SELECT 'Φωκίδα' AS label, 47 AS pos
      UNION ALL SELECT 'Χαλκιδική' AS label, 48 AS pos
      UNION ALL SELECT 'Χανιά' AS label, 49 AS pos
      UNION ALL SELECT 'Χίος' AS label, 50 AS pos) r
WHERE NOT EXISTS (SELECT 1 FROM crm_lists l WHERE l.tenant_id = t.id AND l.list = 'region');

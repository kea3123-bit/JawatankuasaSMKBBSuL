-- V3 additive migration; run once after backup. MariaDB (live dump).
CREATE TABLE IF NOT EXISTS workload_v3_sessions (
 session_year SMALLINT NOT NULL PRIMARY KEY,
 enabled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 enabled_by VARCHAR(191) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE committee_role_templates
 ADD COLUMN IF NOT EXISTS base_points TINYINT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS frequency_points TINYINT UNSIGNED NULL;
ALTER TABLE pelantikan
 ADD COLUMN IF NOT EXISTS base_points TINYINT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS frequency_points TINYINT UNSIGNED NULL;
INSERT IGNORE INTO point_rules(kod_skor,mata,aktif,role_group)
VALUES ('__V3_ROLE__',0,1,'INTERNAL');
-- No existing assignment, committee, or points is changed by this migration.

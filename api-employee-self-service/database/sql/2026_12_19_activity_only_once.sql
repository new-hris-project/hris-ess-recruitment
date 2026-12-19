-- ESS Activity "Only Once" (A5-48, 19-12-2026): 1 = an employee may take this leave or permit only once since the join date.
-- Run on ess_master_api. Safe to run again. Works on MariaDB and MySQL 8.4.

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mst_activity' AND column_name = 'is_only_once') = 0,
  'ALTER TABLE mst_activity ADD COLUMN is_only_once TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = hanya boleh diambil sekali sejak tanggal masuk'' AFTER is_attachment',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

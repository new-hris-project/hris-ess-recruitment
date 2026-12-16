-- Business Trip, partner hotels (15-12-2026): the address the Guarantee Letter is emailed to (one or more, separated by commas).
-- Run on ess_master_api. Safe to run again. Works on MariaDB and MySQL (16-12-2026: MySQL has no ADD COLUMN IF NOT EXISTS).
SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mst_hotel' AND column_name = 'email') = 0,
  'ALTER TABLE mst_hotel ADD COLUMN email VARCHAR(255) NULL AFTER nama',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Business Trip, Issue Rental Car (16-12-2026): driver, car, notes and additional price per passenger of a rental car. Empty for other transports.
-- Run on ess_transaction_api. Safe to run again. Works on MariaDB and MySQL 8.4.

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'rental_tipe_mobil') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN rental_tipe_mobil VARCHAR(100) NULL COMMENT ''Tipe mobil rental, diisi OM saat issue'' AFTER coa',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'rental_plat_nomor') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN rental_plat_nomor VARCHAR(30) NULL COMMENT ''Nomor plat mobil rental, diisi OM saat issue'' AFTER rental_tipe_mobil',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'rental_nama_driver') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN rental_nama_driver VARCHAR(100) NULL COMMENT ''Nama driver rental, diisi OM saat issue'' AFTER rental_plat_nomor',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'rental_hp_driver') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN rental_hp_driver VARCHAR(50) NULL COMMENT ''No. HP driver rental, diisi OM saat issue'' AFTER rental_nama_driver',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'rental_email') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN rental_email VARCHAR(100) NULL COMMENT ''Email rental, diisi OM saat issue'' AFTER rental_hp_driver',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'rental_catatan') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN rental_catatan VARCHAR(500) NULL COMMENT ''Catatan rental, opsional'' AFTER rental_email',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_dinas_transport_passenger' AND column_name = 'harga_tambahan') = 0,
  'ALTER TABLE trn_dinas_transport_passenger ADD COLUMN harga_tambahan INT NULL COMMENT ''Biaya tambahan rental di luar harga, diisi OM sesudah issue'' AFTER harga',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

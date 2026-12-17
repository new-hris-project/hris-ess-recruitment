-- PTK: verification between the superiors and OD, per location (17-12-2026). Old PTKs keep verified_required = 0 (no verification).
-- Run on talent_recruitment_api. Safe to run again. Works on MariaDB and MySQL 8.4.

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_talent_request' AND column_name = 'verified_required') = 0,
  'ALTER TABLE trn_talent_request ADD COLUMN verified_required TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = setelah atasan, PTK menunggu verifikasi sebelum OD; ditentukan dari lokasi saat PTK dibuat'' AFTER jumlah_approver',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_talent_request' AND column_name = 'verified_status') = 0,
  'ALTER TABLE trn_talent_request ADD COLUMN verified_status VARCHAR(10) NULL COMMENT ''verified / rejected; kosong = belum diputuskan'' AFTER verified_required',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_talent_request' AND column_name = 'verified_at') = 0,
  'ALTER TABLE trn_talent_request ADD COLUMN verified_at DATETIME NULL COMMENT ''Waktu keputusan verifikasi'' AFTER verified_status',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_talent_request' AND column_name = 'verified_by') = 0,
  'ALTER TABLE trn_talent_request ADD COLUMN verified_by VARCHAR(20) NULL COMMENT ''NIK yang memverifikasi atau menolak'' AFTER verified_at',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_talent_request' AND column_name = 'verified_catatan') = 0,
  'ALTER TABLE trn_talent_request ADD COLUMN verified_catatan TEXT NULL COMMENT ''Alasan penolakan verifikasi'' AFTER verified_by',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

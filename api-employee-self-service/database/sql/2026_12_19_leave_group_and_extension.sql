-- Leave Regulation per business group (A5-53) and Extend Annual Leave (A5-52), 19-12-2026.
-- Run on ess_transaction_api. Safe to run again. Works on MariaDB and MySQL 8.4.

-- A regulation is for one company (kode_perusahaan) or for one business group (kode_perusahaan = '' and kode_grup_bisnis filled in).
SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'trn_batas_plafon_cuti' AND column_name = 'kode_grup_bisnis') = 0,
  'ALTER TABLE trn_batas_plafon_cuti ADD COLUMN kode_grup_bisnis VARCHAR(10) DEFAULT NULL COMMENT ''Regulasi per grup bisnis (kode_perusahaan kosong); baris per perusahaan menimpa baris grup'' AFTER kode_perusahaan, ADD KEY idx_trn_batas_plafon_cuti_grup_bisnis (kode_grup_bisnis)',
  'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- One row per extension of a leave period: the expiry date before and after. trn_plafon_cuti.exp_date holds the date in force.
CREATE TABLE IF NOT EXISTS `trn_plafon_cuti_extension` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_plafon` bigint(20) unsigned NOT NULL,
  `nik` varchar(10) NOT NULL,
  `exp_date_lama` date NOT NULL COMMENT 'Tanggal expired sebelum diperpanjang',
  `exp_date_baru` date NOT NULL COMMENT 'Extended Until',
  `description` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL COMMENT 'Dihapus di HRIS: exp_date kembali ke exp_date_lama',
  `deleted_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_trn_plafon_cuti_extension_plafon` (`id_plafon`),
  KEY `idx_trn_plafon_cuti_extension_nik` (`nik`),
  CONSTRAINT `FK_trn_plafon_cuti_extension_to_plafon` FOREIGN KEY (`id_plafon`) REFERENCES `trn_plafon_cuti` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

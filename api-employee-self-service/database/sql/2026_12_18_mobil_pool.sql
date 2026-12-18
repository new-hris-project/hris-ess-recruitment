-- Mobil Pool (18-12-2026): requests of a company car, from a business trip or on their own (no approval), processed by
-- Office Management in HRIS. Run on ess_transaction_api, after 2026_12_18_mobil_pool_master.sql on ess_master_api.
-- Safe to run again. Works on MariaDB and MySQL 8.4.

CREATE TABLE IF NOT EXISTS `trn_mobil_pool` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_dinas` varchar(17) DEFAULT NULL COMMENT 'Business trip (trn_dinas_new.id); NULL = diajukan dari menu Mobil Pool, tanpa approval',
  `nik` varchar(10) NOT NULL COMMENT 'Pemohon (NIK karyawan)',
  `kode_lokasi` varchar(20) NOT NULL COMMENT 'Lokasi mobil pool (master HRIS /lokasi)',
  `tanggal` date NOT NULL,
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL,
  `tujuan` varchar(255) NOT NULL,
  `jumlah_penumpang` smallint(5) unsigned NOT NULL,
  `jumlah_mobil` tinyint(3) unsigned NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending / approved / rejected / canceled. Pengajuan dari trip yang dibatalkan atau ditolak dianggap canceled',
  `alasan_tolak` text DEFAULT NULL,
  `diproses_at` datetime DEFAULT NULL COMMENT 'Disetujui atau ditolak OM',
  `diproses_by` varchar(10) DEFAULT NULL COMMENT 'NIK OM',
  `canceled_at` datetime DEFAULT NULL,
  `canceled_by` varchar(10) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `IDX_trn_mobil_pool_dinas` (`id_dinas`),
  KEY `IDX_trn_mobil_pool_nik` (`nik`, `tanggal`),
  KEY `IDX_trn_mobil_pool_tanggal` (`tanggal`, `kode_lokasi`, `status`),
  CONSTRAINT `FK_trn_mobil_pool_dinas` FOREIGN KEY (`id_dinas`) REFERENCES `trn_dinas_new` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_mobil_pool_unit` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_mobil_pool` int(10) unsigned NOT NULL COMMENT 'Pengajuan (trn_mobil_pool.id)',
  `kode_mobil` varchar(10) NOT NULL COMMENT 'Mobil (ess_master_api.mst_mobil_pool.kode)',
  `deskripsi` varchar(500) DEFAULT NULL COMMENT 'Keterangan OM, contoh nama driver',
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `UQ_trn_mobil_pool_unit` (`id_mobil_pool`, `kode_mobil`),
  KEY `IDX_trn_mobil_pool_unit_mobil` (`kode_mobil`),
  CONSTRAINT `FK_trn_mobil_pool_unit_pool` FOREIGN KEY (`id_mobil_pool`) REFERENCES `trn_mobil_pool` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

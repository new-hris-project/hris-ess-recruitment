-- Mobil Pool (18-12-2026): the company cars Office Management lends, per location. Run on ess_master_api.
-- Safe to run again. Works on MariaDB and MySQL 8.4.

CREATE TABLE IF NOT EXISTS `mst_mobil_pool` (
  `kode` varchar(10) NOT NULL COMMENT 'Kode mobil pool, diisi user',
  `tipe_kendaraan` varchar(100) NOT NULL COMMENT 'Tipe kendaraan, contoh Fortuner',
  `plat_nomor` varchar(20) NOT NULL COMMENT 'Nomor plat, unik',
  `kode_lokasi` varchar(20) NOT NULL COMMENT 'Lokasi mobil (master HRIS /lokasi); pengajuan hanya bisa memilih lokasi yang punya mobil aktif',
  `active` tinyint(1) unsigned NOT NULL DEFAULT 1 COMMENT '1 = bisa dipilih OM; 0 = nonaktif',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  UNIQUE KEY `UQ_mst_mobil_pool_plat` (`plat_nomor`),
  KEY `IDX_mst_mobil_pool_lokasi` (`kode_lokasi`, `active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

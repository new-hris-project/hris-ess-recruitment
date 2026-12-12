-- NOT USED since 12-12-2026 (full-api, option 2): api-ess reads HRIS data from the HRIS API v1 at the time of the
-- request (app/Hris/HrisLive); this copy database is not created any more. Kept for history only; do not run.
-- full-api: read-only copy (cache) of the HRIS data that api-ess reads, in its own database (HRIS_CACHE_DATABASE,
-- e.g. ess_hris_cache_api). Filled ONLY by `php artisan hris:cache-sync` from the HRIS API v1; nothing else writes here.
-- Same table and column names as the old hr_master_2026 / hr_transaksi_2026 tables, so the models and queries of
-- api-ess read it unchanged. No foreign keys. Extra column `cache_key` = the HRIS API code of the row where the old
-- table has no code of its own (positions, department/location pairs, histories).

CREATE TABLE IF NOT EXISTS `mst_biodata` (
  `nik` varchar(10) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `tanggal_lahir` date NOT NULL,
  `tempat_lahir` varchar(15) NOT NULL,
  `tanggal_bergabung` date DEFAULT NULL,
  `tanggal_resign` date DEFAULT NULL,
  `jenis_kelamin` enum('P','L') NOT NULL DEFAULT 'L',
  `kode_status_pernikahan` varchar(5) NOT NULL,
  `kode_agama` varchar(10) NOT NULL,
  `kode_etnis` varchar(10) DEFAULT NULL,
  `kewarganegaraan` varchar(3) NOT NULL,
  `email_kantor` varchar(100) DEFAULT NULL,
  `email_pribadi` varchar(100) DEFAULT NULL,
  `no_telp_01` varchar(15) DEFAULT NULL,
  `no_telp_02` varchar(15) DEFAULT NULL,
  `alamat_ktp` varchar(300) DEFAULT NULL,
  `alamat_domisili` varchar(300) DEFAULT NULL,
  `nomor_npwp` varchar(20) DEFAULT '1',
  `alamat_npwp` varchar(300) DEFAULT NULL,
  `nik_superior_01` varchar(10) DEFAULT NULL,
  `nik_superior_02` varchar(10) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`nik`),
  KEY `FK_biodata_karyawan_to_agama` (`kode_agama`),
  KEY `FK_biodata_karyawan_to_etnis` (`kode_etnis`),
  KEY `FK_biodata_karyawan_to_status_pernikahan` (`kode_status_pernikahan`),
  KEY `FK_jenis_kelamin_karyawan` (`jenis_kelamin`),
  KEY `FK_biodata_karyawan_to_negara` (`kewarganegaraan`),
  KEY `FK_biodata_karyawan_to_kota` (`tempat_lahir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_posisi` (
  `kode` varchar(15) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `kode_tingkat_jabatan_awal` varchar(5) DEFAULT NULL,
  `kode_tingkat_jabatan_akhir` varchar(5) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_posisi_to_created_biodata` (`created_by`),
  KEY `FK_posisi_to_updated_biodata` (`updated_by`),
  KEY `FK_posisi_to_tingkat_jabatan_awal` (`kode_tingkat_jabatan_awal`),
  KEY `FK_posisi_to_tingkat_jabatan_akhir` (`kode_tingkat_jabatan_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_posisi_detail` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kode_posisi` varchar(15) NOT NULL,
  `main_desc` text DEFAULT NULL,
  `job_desc` text DEFAULT NULL,
  `job_req_general` text DEFAULT NULL,
  `job_req_core` text DEFAULT NULL,
  `job_req_managerial` text DEFAULT NULL,
  `job_req_teknikal` text DEFAULT NULL,
  `job_req_sertifikasi` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp(),
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_posisi_detail_to_posisi` (`kode_posisi`),
  KEY `FK_posisi_detail_to_created_biodata` (`created_by`),
  KEY `FK_posisi_detail_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_struktur_organisasi_detail` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_so` bigint(20) unsigned DEFAULT NULL,
  `id_trn_posisi` bigint(20) unsigned NOT NULL,
  `alias` varchar(100) DEFAULT NULL COMMENT 'Hanya dipakai untuk coordinated',
  `kode_group_tingkat_jabatan` varchar(5) NOT NULL,
  `allow_request_ptk` tinyint(1) NOT NULL DEFAULT 0,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `id_so_detail` bigint(20) unsigned DEFAULT NULL,
  `budget` int(11) NOT NULL DEFAULT 1,
  `layer` int(11) NOT NULL DEFAULT 1,
  `horizontal` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_so_detail_to_so` (`id_so`),
  KEY `FK_so_detail_to_grup_tingkat_jabatan` (`kode_group_tingkat_jabatan`),
  KEY `FK_so_detail_to_created_biodata` (`created_by`),
  KEY `FK_so_detail_to_updated_biodata` (`updated_by`),
  KEY `FK_so_detail_to_posisi` (`id_trn_posisi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_lokasi` (
  `kode` varchar(15) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `kode_lokasi_grup` varchar(10) NOT NULL,
  `kode_tipe_lokasi` varchar(5) NOT NULL,
  `kode_kota` varchar(15) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_lokasi_to_lokasi_tipe` (`kode_tipe_lokasi`),
  KEY `FK_lokasi_to_created_biodata` (`created_by`),
  KEY `FK_lokasi_to_updated_biodata` (`updated_by`),
  KEY `FK_lokasi_to_lokasi_grup` (`kode_lokasi_grup`),
  KEY `FK_lokasi_to_kota` (`kode_kota`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_department` (
  `kode` varchar(15) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `kode_tipe_organisasi` varchar(5) NOT NULL,
  `parent` varchar(15) DEFAULT NULL,
  `aktif` tinyint(1) DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_department_to_tipe_organisasi` (`kode_tipe_organisasi`),
  KEY `FK_department_to_created_biodata` (`created_by`),
  KEY `FK_department_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_tingkat_jabatan` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `kode_grup_tingkat_jabatan` varchar(5) NOT NULL DEFAULT 'C',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_tingkatan_posisi_to_created_biodata` (`created_by`),
  KEY `FK_tingkatan_posisi_to_updated_biodata` (`updated_by`),
  KEY `FK_tingkat_jabatan_to_grup_tingkat_jabatan` (`kode_grup_tingkat_jabatan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_provinsi` (
  `kode` varchar(20) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `kode_negara` varchar(3) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_provinsi_negara` (`kode_negara`),
  KEY `FK_provinsi_to_created_biodata` (`created_by`),
  KEY `FK_provinsi_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_perusahaan` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `inisial` varchar(5) NOT NULL,
  `kode_grup_bisnis` varchar(5) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_perusahaan_to_grup_bisnis` (`kode_grup_bisnis`),
  KEY `FK_perusahaan_to_created_biodata` (`created_by`),
  KEY `FK_perusahaan_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_kota` (
  `kode` varchar(15) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `kode_provinsi` varchar(20) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  `is_province_level` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = baris tingkat provinsi, disembunyikan dari pilihan kota Dinas (city_only=1); data lama tetap berlaku',
  `is_kota_besar` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = muncul di pemilihan dinas National',
  `tampil_regional` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = muncul di pemilihan dinas Regional (dalam region-nya)',
  PRIMARY KEY (`kode`),
  KEY `FK_kota_provinsi` (`kode_provinsi`),
  KEY `FK_kota_to_created_biodata` (`created_by`),
  KEY `FK_kota_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_tipe_organisasi` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_tipe_organisasi_to_Created_biodata` (`created_by`),
  KEY `FK_tipe_organisasi_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_tipe_lokasi` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_tipe_lokasi_to_created_biodata` (`created_by`),
  KEY `FK_tipe_lokasi_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_tipe_karyawan` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `bulan` int(11) DEFAULT NULL,
  `is_ptk` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Boleh dipilih sebagai jenis karyawan (kind of hire) di Form PTK',
  `check_so` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'PTK: 1 = takes an empty seat of the org structure (no vacant seat = no PTK of this kind), 0 = outside the structure budget, placed on a position below the requester',
  `is_umr` tinyint(4) NOT NULL DEFAULT 1,
  `aktif` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_tipe_karyawan_to_created_biodata` (`created_by`),
  KEY `FK_tipe_karyawan_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_status_pernikahan` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(30) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_status_pernikahan_to_created_biodata` (`created_by`),
  KEY `FK_status_pernikahan_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_jurusan_pendidikan` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_jurusan_pendidikan_to_created_biodata` (`created_by`),
  KEY `FK_jurusan pendidikan_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_institusi_pendidikan` (
  `kode` varchar(10) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `alamat` text DEFAULT NULL,
  `no_telp` varchar(10) DEFAULT NULL,
  `kode_kota` varchar(15) NOT NULL,
  `website` varchar(100) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_institusi_pendidikan_to_kota` (`kode_kota`),
  KEY `FK_institusi_pendidikan_to_created_biodata` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_bank` (
  `kode` varchar(15) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `kode_bi` varchar(7) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_bank_to_created_biodata` (`created_by`),
  KEY `FK_bank_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_agama` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(30) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_agama_to_created_biodata` (`created_by`),
  KEY `FK_agama_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_negara` (
  `kode` varchar(3) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_negara_to_created_biodata` (`created_by`),
  KEY `FK_negara_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_grup_bisnis` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `kode_unit_bisnis` varchar(5) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_grup_bisnis_to_unit_bisnis` (`kode_unit_bisnis`),
  KEY `FK_grup_bisnis_to_created_biodata` (`created_by`),
  KEY `FK_grup_bisnis_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_grup_tingkat_jabatan` (
  `kode` varchar(5) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `urutan_ptk` char(1) DEFAULT NULL COMMENT 'PTK order letter A-J (from HRIS 3200 JL Group); a group without it is compared by its own code',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_group_tingkat_jabatan_to_group_tingkat_jabatan` (`created_by`),
  KEY `FK_group_tingkat_jabatan_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `mst_lokasi_grup` (
  `kode` varchar(10) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`kode`),
  KEY `FK_lokasi_grup_to_created_biodata` (`created_by`),
  KEY `FK_lokasi_grup_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_riwayat_posisi` (
  `id` bigint(11) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `id_posisi` bigint(11) unsigned NOT NULL,
  `tanggal_awal` date NOT NULL,
  `tanggal_akhir` date DEFAULT NULL,
  `tanggal_akhir_kontrak` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_riwayat_posisi_department_to_updated_biodata` (`updated_by`),
  KEY `FK_riwayat_posisi_department_to_created_biodata` (`created_by`),
  KEY `FK_riwayat_posisi_department_to_id_posisi_department` (`id_posisi`),
  KEY `idx_riwayat_posisi_nik_tanggal` (`nik`,`tanggal_awal`,`tanggal_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_riwayat_tingkat_jabatan` (
  `id` bigint(11) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `kode_tingkat_jabatan` varchar(5) NOT NULL,
  `tanggal_awal` date NOT NULL,
  `tanggal_akhir` date DEFAULT NULL,
  `tanggal_akhir_kontrak` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_riwayat_detail_perusahaan_to_created_biodata` (`created_by`),
  KEY `FK_riwayat_tingkatan_jabatan_to_updated_biodata` (`updated_by`),
  KEY `FK_riwayat_tingkatan_posisi_to_code_tingkatan_posisi` (`kode_tingkat_jabatan`),
  KEY `idx_riwayat_tingkat_jabatan_nik_tanggal` (`nik`,`tanggal_awal`,`tanggal_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_posisi` (
  `id` bigint(11) unsigned NOT NULL AUTO_INCREMENT,
  `id_trn_department` bigint(20) unsigned NOT NULL,
  `kode_posisi` varchar(15) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_posisi_to_created_biodata` (`created_by`),
  KEY `FK_posisi_to_updated_biodaa` (`updated_by`),
  KEY `FK_trn_posisi_to_trn_department` (`id_trn_department`),
  KEY `FK_trn_posisi_to_posisi` (`kode_posisi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_riwayat_detail_perusahaan` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `id_detail_perusahaan` bigint(20) unsigned NOT NULL,
  `tanggal_awal` date NOT NULL,
  `tanggal_akhir` date DEFAULT NULL,
  `tanggal_akhir_kontrak` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_riwayat_detail_perusahaan_to_created` (`created_by`),
  KEY `FK_riwayat_detail_perusahaan_to_updated_biodata` (`updated_by`),
  KEY `FK_riwayat_detail_perusahaan_to_detail_perusahaan` (`id_detail_perusahaan`),
  KEY `idx_riwayat_detail_perusahaan_nik_tanggal` (`nik`,`tanggal_awal`,`tanggal_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_riwayat_tipe_karyawan` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `kode_tipe_karyawan` varchar(5) NOT NULL,
  `tanggal_awal` date NOT NULL,
  `tanggal_akhir` date DEFAULT NULL,
  `tanggal_akhir_kontrak` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_riwayat_tipe_karyawan_to_tipe_karyawan` (`kode_tipe_karyawan`),
  KEY `FK_riwayat_tipe_karyawan_to_created_biodata` (`created_by`),
  KEY `FK_riwayat_tipe_karayawan_to_updated_biodata` (`updated_by`),
  KEY `idx_riwayat_tipe_karyawan_nik_tanggal` (`nik`,`tanggal_awal`,`tanggal_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_department` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `kode_department` varchar(15) NOT NULL,
  `kode_lokasi` varchar(15) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_trn_department_to_department` (`kode_department`),
  KEY `FK_trn_department_to_created_biodata` (`created_by`),
  KEY `FK_trn_department_to_updated_biodata` (`updated_by`),
  KEY `FK_trn_department_to_lokasi` (`kode_lokasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_struktur_organisasi` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_so_detail` bigint(20) unsigned NOT NULL,
  `nik` varchar(10) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_trn_so_to_so_detail` (`id_so_detail`),
  KEY `FK_trn_so_to_biodata` (`nik`),
  KEY `FK_trn_so_created_to_biodata` (`created_by`),
  KEY `FK_trn_so_updated_to_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_detail_perusahaan` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `kode_perusahaan` varchar(5) NOT NULL,
  `kode_lokasi` varchar(15) NOT NULL,
  `kode_grup_report` varchar(5) DEFAULT NULL,
  `kode_region_report` varchar(10) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_detail_perusahaan_to_perusahaan` (`kode_perusahaan`),
  KEY `FK_detail_perusahaan_to_created_biodata` (`created_by`),
  KEY `FK_detail_perusahaan_to_updated_biodata` (`updated_by`),
  KEY `FK_detail_perusahaan_to_lokasi` (`kode_lokasi`),
  KEY `FK_detail_perusahaan_to_grup_report` (`kode_grup_report`),
  KEY `FK_detail_perusahaan_to_region_report` (`kode_region_report`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_pengalaman_kerja` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `nama_jabatan` varchar(100) NOT NULL,
  `nama_perusahaan` varchar(100) NOT NULL,
  `tanggal_awal` date NOT NULL,
  `tanggal_akhir` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_trn_pengalaman_kerja_to_biodata` (`nik`),
  KEY `FK_trn_pengalaman_kerja_to_created_biodata` (`created_by`),
  KEY `FK_trn_pengalaman_kerja_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_pendidikan` (
  `id` bigint(11) NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `kode_institusi` varchar(10) NOT NULL,
  `kode_jurusan_pendidikan` varchar(5) NOT NULL,
  `tingkat_pendidikan` enum('BACHELOR','SENIOR HIGH SCHOOL','PRIMARY SCHOOL','JUNIOR HIGH SCHOOL','DIPLOMA','MASTER','CERTIFICATION','DOCTORAL') NOT NULL,
  `nama_fakultas` varchar(100) DEFAULT NULL,
  `nilai` enum('LULUS','TIDAK LULUS','BELUM LULUS') NOT NULL,
  `gpa_score` decimal(5,2) DEFAULT NULL,
  `tahun_mulai` year(4) DEFAULT NULL,
  `tahun_akhir` year(4) DEFAULT NULL,
  `is_last_education` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_institusi_pendidikan_karyawan` (`kode_institusi`),
  KEY `FK_jurusan_pendidikan` (`kode_jurusan_pendidikan`),
  KEY `FK_nik_pendidikan_karyawan` (`nik`),
  KEY `FK_pendidikan_karyawan_to_created_biodata` (`created_by`),
  KEY `FK_pendidikan_karyawan_to_updated_biodata` (`updated_by`),
  KEY `FK_nilai_pendidikan` (`nilai`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_keluarga` (
  `id` bigint(11) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `relasi` enum('Istri','Suami','Ibu','Ayah','Anak') NOT NULL,
  `nama_keluarga` varchar(50) NOT NULL,
  `tanggal_lahir` date NOT NULL,
  `tanggal_nikah` date DEFAULT NULL,
  `kode_status_pernikahan` varchar(5) NOT NULL,
  `hidup` tinyint(1) NOT NULL DEFAULT 1,
  `jenis_kelamin` enum('P','L') NOT NULL,
  `nik_karyawan` varchar(10) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  `is_working` tinyint(1) NOT NULL DEFAULT 0,
  `is_student` tinyint(1) NOT NULL DEFAULT 0,
  `student_until` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_nik_dari_karyawan` (`nik`),
  KEY `FK_keluarga_to_created_biodata` (`created_by`),
  KEY `FK_keluarga_to_updated_biodata` (`updated_by`),
  KEY `FK_keluarga_to_id_jenis_kelamin` (`jenis_kelamin`),
  KEY `FK_keluarga_to_status_pernikahan` (`kode_status_pernikahan`),
  KEY `FK_keluarga_to_karyawan_biodata` (`nik_karyawan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_kartu_tanda_pengenal` (
  `id` bigint(11) unsigned NOT NULL AUTO_INCREMENT,
  `nik` varchar(10) NOT NULL,
  `tipe_kartu` enum('KTP','Kartu Keluarga','KITAS','Paspor') NOT NULL,
  `nomor_kartu` varchar(50) NOT NULL,
  `tanggal_kadaluarsa` date DEFAULT NULL,
  `file_path` varchar(200) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_nik_kartu_tanda_pengenal` (`nik`),
  KEY `FK_kartu_tanda_pengenal_to_created_biodata` (`created_by`),
  KEY `FK_kartu_tanda_pengenal_to_updated_biodata` (`updated_by`),
  KEY `FK_kartu_tanda_pengenal` (`tipe_kartu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `trn_hari_libur` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp(),
  `created_by` varchar(10) DEFAULT NULL,
  `updated_by` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `FK_trn_hari_libur_to_created_biodata` (`created_by`),
  KEY `FK_trn_hari_libur_to_updated_biodata` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- keys hris:cache-sync upserts on (the old tables had only their numeric id)
ALTER TABLE `trn_department` ADD UNIQUE KEY IF NOT EXISTS `cache_dept_loc` (`kode_department`, `kode_lokasi`);
ALTER TABLE `trn_detail_perusahaan` ADD UNIQUE KEY IF NOT EXISTS `cache_comp_loc` (`kode_perusahaan`, `kode_lokasi`);
ALTER TABLE `trn_posisi` ADD UNIQUE KEY IF NOT EXISTS `cache_dept_pos` (`id_trn_department`, `kode_posisi`);
ALTER TABLE `mst_posisi_detail` ADD UNIQUE KEY IF NOT EXISTS `cache_pos` (`kode_posisi`);
ALTER TABLE `trn_struktur_organisasi` ADD UNIQUE KEY IF NOT EXISTS `cache_slot_nik_start` (`id_so_detail`, `nik`, `start_date`);

-- when the copy was last filled, per part (employees, masters, org, details)
CREATE TABLE IF NOT EXISTS `cache_sync_state` (
  `part` varchar(30) NOT NULL PRIMARY KEY,
  `synced_at` datetime NOT NULL,
  `row_count` int unsigned NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- payroll: only what AttendanceCorrectionService reads (TrnGajiFinalModel::sudahDipostingBulanIni). The HRIS API v1 has no
-- source for it yet (see the full-api QA doc, open points): until it has, this table stays empty = never posted.
CREATE TABLE IF NOT EXISTS `trn_gaji_final` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `nik` varchar(10) NOT NULL,
  `tanggal_periode` date NOT NULL,
  `tanggal_posting` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  UNIQUE KEY `cache_nik_periode` (`nik`, `tanggal_periode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

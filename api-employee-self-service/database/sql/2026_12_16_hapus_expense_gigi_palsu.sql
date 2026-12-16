-- UAT 16-12-2026: "Pemasangan Gigi Palsu" tidak boleh lagi dipilih di klaim Rawat Jalan (HRIS dan mobile ESS).
-- Data master, bukan struktur. Aman dijalankan berulang; jalan di MySQL 8.4 dan MariaDB.
-- Baris hanya dihapus bila tidak dipakai klaim atau template. Bila masih dipakai, baris tetap ada dan tampil di hasil SELECT
-- di bawah: jangan dihapus paksa (klaim lama kehilangan nama biayanya), tanyakan dulu ke tim Evan.
DELETE FROM ess_master_api.mst_expense
WHERE nama = 'Pemasangan Gigi Palsu' AND kode_medical_type = 'MT001'
  AND kode NOT IN (SELECT kode_expense FROM ess_transaction_api.trn_medical_detail WHERE kode_expense IS NOT NULL)
  AND kode NOT IN (SELECT kode_expense FROM ess_master_api.mst_template_medical_expense WHERE kode_expense IS NOT NULL);

-- Hasil yang benar: 0 baris.
SELECT e.kode, e.nama,
  (SELECT COUNT(*) FROM ess_transaction_api.trn_medical_detail d WHERE d.kode_expense = e.kode) AS dipakai_klaim,
  (SELECT COUNT(*) FROM ess_master_api.mst_template_medical_expense t WHERE t.kode_expense = e.kode) AS dipakai_template
FROM ess_master_api.mst_expense e
WHERE e.nama = 'Pemasangan Gigi Palsu' AND e.kode_medical_type = 'MT001';

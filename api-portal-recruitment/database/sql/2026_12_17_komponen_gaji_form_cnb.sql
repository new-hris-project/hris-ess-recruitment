-- 17-12-2026, data saja (struktur tidak berubah). Database: talent_recruitment_api. Aman dijalankan ulang. MySQL 8.4 dan MariaDB.
-- Komponen gaji tiga baris Form C&B salah kode, jadi isian kandidat masuk ke komponen yang keliru di C&B Proposal:
--   Tunjangan Makan        I25 (Bantuan Transport)  -> I27 (Bantuan Uang Makan)
--   Tunjangan Transportasi I27 (Bantuan Uang Makan) -> I25 (Bantuan Transport)
--   THR                    I57 (tidak ada di master) -> T01 (THR)
-- Hanya baris yang masih memakai kode lama yang diubah; kode yang sudah diganti HR dibiarkan. C&B Proposal yang sudah dibuat tidak diubah.
-- Cek dulu nama komponennya di master Salary Item (I25, I27, T01) bila master payroll Anda berbeda.

START TRANSACTION;

-- 1. baris di Form Template
UPDATE mst_recruitment_form_field SET kode_komponen_gaji = 'I27' WHERE binding = 'cnb_item.tunjangan_makan' AND kode_komponen_gaji = 'I25';
UPDATE mst_recruitment_form_field SET kode_komponen_gaji = 'I25' WHERE binding = 'cnb_item.tunjangan_transportasi' AND kode_komponen_gaji = 'I27';
UPDATE mst_recruitment_form_field SET kode_komponen_gaji = 'T01' WHERE binding = 'cnb_item.thr' AND kode_komponen_gaji = 'I57';

-- 2. isian kandidat yang sudah tersimpan mengikuti barisnya (sama dengan CnbFormDefinition::syncItems)
UPDATE trn_candidate_cnb_item SET kode_komponen_gaji = 'I27' WHERE kode_field = 'tunjangan_makan' AND kode_komponen_gaji = 'I25';
UPDATE trn_candidate_cnb_item SET kode_komponen_gaji = 'I25' WHERE kode_field = 'tunjangan_transportasi' AND kode_komponen_gaji = 'I27';
UPDATE trn_candidate_cnb_item SET kode_komponen_gaji = 'T01' WHERE kode_field = 'thr' AND kode_komponen_gaji = 'I57';

COMMIT;

-- Cek: harus memberi I27, I25, T01
SELECT DISTINCT binding, kode_komponen_gaji FROM mst_recruitment_form_field
 WHERE binding IN ('cnb_item.tunjangan_makan', 'cnb_item.tunjangan_transportasi', 'cnb_item.thr') ORDER BY binding;

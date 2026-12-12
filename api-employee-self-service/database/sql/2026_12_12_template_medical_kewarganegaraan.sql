-- 12-12-2026: Medical template criterion "kewarganegaraan" (WNI / WNA), so foreign employees can get their own template
-- (e.g. without family cover). Only a new value in the existing enum: no new table or column, existing rows unchanged.
-- Run on the database holding ess_master (full-api: ess_master_api; old layout: ess_master).
ALTER TABLE mst_template_medical_assignment
  MODIFY `field` ENUM('lokasi','jenis_kelamin','status_pernikahan','grup_tingkat_jabatan','tipe_karyawan','kewarganegaraan') NOT NULL;

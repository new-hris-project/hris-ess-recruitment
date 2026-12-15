-- Business Trip, partner hotels (15-12-2026): the address the Guarantee Letter is emailed to (one or more, separated by commas).
-- Run on ess_master_api. Safe to run again.
ALTER TABLE mst_hotel ADD COLUMN IF NOT EXISTS email VARCHAR(255) NULL AFTER nama;

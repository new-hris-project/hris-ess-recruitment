<?php

return [
    'access_prefix' => 'ess_mobile.dinas',

    // mst_kota rows that are a whole country, not a city. Hidden from the city pickers (GET get_city). The rows stay in the table:
    // schools, UMR and old trips still point at them. Brunei Darussalam, Malaysia, Myanmar, Saudi Arabia, Switzerland, Timor Leste, Canada;
    // Singapore (SIN) is a city-state with its own airport, so it stays.
    // '(none)' is the placeholder city "no city" (334 schools in mst_institusi_pendidikan point at it), not a place anyone travels to.
    // Keep in sync with api-hris/config/dinas.php
    // The Indonesian province rows (ACEH, BALI, RIAU, ...) were deleted on 2026-11-16 (docs/sql/2026-11-16-dinas-kota-*.sql);
    // BENGKULU, JAMBI and YOGYA are real cities (Kota Bengkulu, Kota Jambi, Yogyakarta) and must not be hidden.
    'province_level_kota' => [
        'BRSALLAM', 'MALAYSIA', 'Myanmar', 'SAUDIARAB', 'SWI', 'TLESTE', 'KANADA',
        '(none)',
    ],

    // mst_negara.kode of Indonesia. A city is domestic when its province (mst_provinsi) belongs to this country.
    // Used by the domestic=1 flag of GET get_city. Keep in sync with api-hris/config/dinas.php
    'domestic_negara' => 'INA',

    // mst_negara.kode (our own codes) -> two-letter country code shown behind a curated city name in GET get_city ("Jakarta (ID)").
    // '000' is the "(none)" country: those curated rows are almost all Indonesian places, so they get ID.
    // Keep in sync with api-hris/config/dinas.php
    'negara_iso2' => [
        'INA' => 'ID', 'MAL' => 'MY', 'CHN' => 'CN', 'AUS' => 'AU', 'IND' => 'IN', 'ENG' => 'GB', 'SKL' => 'GB', 'BRZ' => 'BR',
        'MYM' => 'MM', 'USA' => 'US', 'FLP' => 'PH', 'ASA' => 'SA', 'KSL' => 'KR', 'TWN' => 'TW', 'BRD' => 'BN', 'SIN' => 'SG',
        'FRA' => 'FR', 'NZ' => 'NZ', 'JPN' => 'JP', 'GRM' => 'DE', 'AUT' => 'AT', 'BEL' => 'BE', 'CAN' => 'CA', '000' => 'ID',
    ],

    // mst_kota.kode -> country code, for a city whose province does not give the right country.
    // WGNG is Wageningen in the Netherlands, but its province EUR is "Europe", not a country.
    // KAILI has no province ("(none)", which would give ID), but it is Kaili in Guizhou, China.
    // Keep in sync with api-hris/config/dinas.php
    'kota_country_override' => [
        'WGNG' => 'NL',
        'KAILI' => 'CN',
    ],
];

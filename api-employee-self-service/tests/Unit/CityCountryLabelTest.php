<?php

namespace Tests\Unit;

use App\Services\CityCountryLabel;
use Tests\TestCase;

/** The country code behind a curated city name (CityCountryLabel). No database. */
class CityCountryLabelTest extends TestCase
{
    private function label(string $nama, string $kode, ?string $kode_negara, bool $domestic = false): string
    {
        return (new CityCountryLabel())->label($nama, $kode, $kode_negara, $domestic);
    }

    // A Domestic trip (domestic=1) shows no country code, neither a curated one nor one already in mst_kota.nama.
    public function test_a_domestic_trip_has_no_country_code(): void
    {
        $this->assertSame('Jakarta Utara', $this->label('Jakarta Utara', 'JAKU', 'INA', true));
        $this->assertSame('Jakarta Utara', $this->label('Jakarta Utara (ID)', 'JAKU', 'INA', true));
        $this->assertSame('Kota (AB) Baru', $this->label('Kota (AB) Baru', 'KB', 'INA', true));
    }

    public function test_an_indonesian_city_gets_id(): void
    {
        $this->assertSame('Jakarta (ID)', $this->label('Jakarta', 'JAKA', 'INA'));
    }

    public function test_a_foreign_city_gets_its_own_code(): void
    {
        $this->assertSame('Los Angeles (US)', $this->label('Los Angeles', 'LA', 'USA'));
        $this->assertSame('Seoul (KR)', $this->label('Seoul', 'SEOUL', 'KSL'));
        $this->assertSame('Berlin (DE)', $this->label('Berlin', 'BER', 'GRM'));
    }

    // Our own codes are not ISO: Brunei is BRD here, and England and Scotland both map to GB.
    public function test_codes_that_differ_from_iso(): void
    {
        $this->assertSame('Bandar (BN)', $this->label('Bandar', 'BSB', 'BRD'));
        $this->assertSame('London (GB)', $this->label('London', 'LONDON', 'ENG'));
        $this->assertSame('Ayr (GB)', $this->label('Ayr', 'AYR', 'SKL'));
    }

    public function test_a_name_that_already_has_a_code_is_left_alone(): void
    {
        $this->assertSame('Seoul (KR)', $this->label('Seoul (KR)', 'WGMP', null));
        $this->assertSame('Los Angeles (CL)', $this->label('Los Angeles (CL)', 'WLSQ', 'INA'));
    }

    // The "(none)" country holds the curated Indonesian villages.
    public function test_the_none_country_gets_id(): void
    {
        $this->assertSame('Airmadidi (ID)', $this->label('Airmadidi', 'AIRMADIDI', '000'));
    }

    public function test_an_unknown_country_leaves_the_name_as_it_is(): void
    {
        $this->assertSame('Somewhere', $this->label('Somewhere', 'XX', 'ZZZ'));
        $this->assertSame('Somewhere', $this->label('Somewhere', 'XX', null));
    }

    // Wageningen's province is EUR ("Europe"), which is not a country, so its code comes from the per-kode override.
    public function test_the_override_wins_over_the_province_country(): void
    {
        $this->assertSame('Wageningen (NL)', $this->label('Wageningen', 'WGNG', 'EUR'));
        $this->assertSame('Wageningen (NL)', $this->label('Wageningen', 'WGNG', null));
    }

    // Kaili has the "(none)" country, which would give ID, but it is the Chinese city.
    public function test_kaili_is_chinese_although_its_country_is_none(): void
    {
        $this->assertSame('Kaili (CN)', $this->label('Kaili', 'KAILI', '000'));
    }

    public function test_only_a_trailing_code_counts_as_a_code(): void
    {
        $this->assertSame('Kota (AB) Baru (ID)', $this->label('Kota (AB) Baru', 'KB', 'INA'));
    }

    public function test_every_configured_code_is_two_capital_letters(): void
    {
        foreach (array_merge(config('dinas.negara_iso2'), config('dinas.kota_country_override')) as $iso) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $iso);
        }
    }
}

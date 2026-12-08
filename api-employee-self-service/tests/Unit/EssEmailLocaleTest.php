<?php

namespace Tests\Unit;

use App\Mail\ESSEmail;
use Tests\TestCase;

/**
 * Renders the ESS email template only: no mail is sent and no database is read.
 */
class EssEmailLocaleTest extends TestCase
{
    private function html(?string $locale, array $extra = []): string
    {
        return (new ESSEmail(
            'Isi pesan', 'Judul', 'Budi', $extra['details'] ?? [], actions: ['Buka' => 'https://example.test'],
            description: $extra['description'] ?? null, language: $locale, attachmentFiles: $extra['files'] ?? [],
        ))->render();
    }

    public function test_indonesian_is_the_default(): void
    {
        $html = $this->html(null);

        $this->assertStringContainsString('Yth. Budi,', $html);
        $this->assertStringContainsString('Terima kasih atas perhatian Anda.', $html);
        $this->assertStringContainsString('Ini adalah pesan otomatis, mohon tidak membalas.', $html);
        $this->assertStringNotContainsString('Dear Budi', $html);
    }

    public function test_english_when_asked(): void
    {
        $html = $this->html('en', ['description' => 'x', 'details' => ['Date' => '1 Nov']]);

        $this->assertStringContainsString('Dear Budi,', $html);
        $this->assertStringContainsString('Thank you for your attention.', $html);
        $this->assertStringContainsString('This is an automated message, please do not reply.', $html);
        $this->assertStringContainsString('Description', $html);
        $this->assertStringNotContainsString('Yth.', $html);
    }

    public function test_indonesian_labels_in_the_date_table(): void
    {
        $html = $this->html('id', ['description' => 'x', 'details' => ['Date' => '1 Nov']]);

        $this->assertStringContainsString('Keterangan', $html);
        $this->assertStringContainsString('Tanggal', $html);
    }

    public function test_an_unsupported_locale_falls_back_to_indonesian(): void
    {
        $this->assertSame('id', ESSEmail::normalize_locale('fr'));
        $this->assertSame('id', ESSEmail::normalize_locale(''));
        $this->assertSame('en', ESSEmail::normalize_locale('EN-us'));
        $this->assertStringContainsString('Yth. Budi,', $this->html('fr'));
    }

    public function test_brand_text_stays_english(): void
    {
        $html = $this->html('id');

        $this->assertStringContainsString('HR Department', $html);
        $this->assertStringContainsString('First Resources Ltd', $html);
    }
}

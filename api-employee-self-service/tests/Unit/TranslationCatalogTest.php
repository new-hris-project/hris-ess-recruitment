<?php

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Tests\TestCase;

class TranslationCatalogTest extends TestCase
{
    public function test_catalogs_have_matching_keys_and_replacement_tokens(): void
    {
        foreach (['messages', 'validation', 'domain', 'request_messages', 'attributes', 'email'] as $group) {
            $this->assertFileExists(base_path("lang/en/$group.php"));
            $this->assertFileExists(base_path("lang/id/$group.php"));
            $english = Arr::dot(require base_path("lang/en/$group.php"));
            $indonesian = Arr::dot(require base_path("lang/id/$group.php"));
            ksort($english);
            ksort($indonesian);
            $this->assertSame(array_keys($english), array_keys($indonesian), $group);
            foreach ($english as $key => $line) {
                if (! is_string($line)) {
                    continue;
                }
                $this->assertIsString($indonesian[$key], "$group.$key");
                $this->assertNotSame('', trim($indonesian[$key]), "$group.$key");
                preg_match_all('/:([a-zA-Z_][a-zA-Z_0-9]*)/', $line, $enTokens);
                preg_match_all('/:([a-zA-Z_][a-zA-Z_0-9]*)/', $indonesian[$key], $idTokens);
                sort($enTokens[1]);
                sort($idTokens[1]);
                $this->assertSame($enTokens[1], $idTokens[1], "$group.$key");
                if ($group !== 'attributes' && ! in_array($line, ['Hotel', 'hotel', 'Operator'], true) && ! str_starts_with($key, 'custom.')) {
                    $this->assertNotSame($line, $indonesian[$key], "$group.$key must have an Indonesian translation");
                }
            }
        }
    }

    public function test_english_validation_catalog_preserves_the_frozen_framework_baseline(): void
    {
        $this->assertFileExists(base_path('lang/en/validation.php'));
        $baseline = json_decode(file_get_contents(base_path('tests/Fixtures/framework-validation-en.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($baseline, require base_path('lang/en/validation.php'));
    }
}

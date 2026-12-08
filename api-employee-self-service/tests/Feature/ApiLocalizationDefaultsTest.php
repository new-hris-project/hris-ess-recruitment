<?php

namespace Tests\Feature;

use Illuminate\Support\Env;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiLocalizationDefaultsTest extends TestCase
{
    #[DataProvider('languages')]
    public function test_default_configuration_localizes_api_messages(?string $header, string $expected): void
    {
        // Load the shipped default independently of local deployment overrides.
        $repository = Env::getRepository();
        $previous = $repository->get('API_LOCALIZATION_ENABLED');
        $repository->clear('API_LOCALIZATION_ENABLED');
        try {
            config(['api_localization' => require config_path('api_localization.php')]);
        } finally {
            $previous === null ? $repository->clear('API_LOCALIZATION_ENABLED') : $repository->set('API_LOCALIZATION_ENABLED', $previous);
        }
        URL::forceRootUrl('http://localhost');
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => null]);
        Route::get('/api/_localization_default', fn () => response()->json([
            'success' => true,
            'message' => __('domain.get_basic_info_successfully_b3e4e9'),
            'data' => [],
        ]));

        $this->getJson('/api/_localization_default', $header === null ? [] : ['Accept-Language' => $header])
            ->assertOk()->assertExactJson(['success' => true, 'message' => $expected, 'data' => []]);
    }

    public static function languages(): array
    {
        return [
            'english' => ['en', 'Get basic info successfully.'],
            'indonesian' => ['id', 'Berhasil mengambil informasi dasar.'],
            'absent defaults to indonesian' => [null, 'Berhasil mengambil informasi dasar.'],
            'unsupported defaults to indonesian' => ['fr', 'Berhasil mengambil informasi dasar.'],
        ];
    }
}

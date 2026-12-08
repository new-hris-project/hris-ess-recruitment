<?php

namespace Tests\Feature;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\AuthFile;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\CheckPermissionMiddleware;
use App\Http\Middleware\ValidateBearerToken;
use App\Support\ApiLocale;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SharedApiMessagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => null]);
        config(['api_localization.enabled' => true]);

        foreach (['permissions' => CheckPermission::class, 'feature' => CheckPermissionMiddleware::class] as $name => $middleware) {
            Route::get("/api/_shared_$name", fn () => response()->json([]))->middleware($middleware);
        }
        Route::get('/api/_shared_file/{scenario}', function (string $scenario) {
            return match ($scenario) {
                'content' => response('not JSON'),
                'unset' => response()->json([]),
                'empty' => response()->json(['file_path' => '']),
                'missing' => response()->json(['file_path' => base_path('tests/Fixtures/does-not-exist.bin')]),
            };
        })->middleware(AuthFile::class);
        Route::get('/api/_shared_validation', fn () => response()->json(Validator::make([], ['name' => 'required'])->errors()->getMessages()));
        Route::get('/api/_shared_conflict', fn () => response()->json(['message' => (new BaseController())->conflict_message([
            ['name' => 'Cuti Tahunan', 'dates' => ['2026-11-03'], 'status' => 'Pending'],
        ])]));
    }

    #[DataProvider('tokenLanguages')]
    public function test_missing_token_uses_the_selected_language_without_changing_the_envelope(?string $language, string $message): void
    {
        $this->getJson('/api/get_holiday', $language === null ? [] : ['Accept-Language' => $language])
            ->assertStatus(401)->assertExactJson(['success' => false, 'expired_token' => true, 'data' => [], 'message' => $message]);
    }

    public static function tokenLanguages(): array
    {
        return [
            'english' => ['en', "Request token can't be empty"],
            'indonesian' => ['id', 'Token permintaan tidak boleh kosong'],
            'default' => [null, 'Token permintaan tidak boleh kosong'],
            'unsupported' => ['fr', 'Token permintaan tidak boleh kosong'],
        ];
    }

    #[DataProvider('languages')]
    public function test_invalid_token_and_expired_route_preserve_flags_and_statuses(string $language): void
    {
        $this->getJson('/api/get_holiday', ['Accept-Language' => $language, 'Authorization' => 'Bearer malformed'])
            ->assertStatus(401)->assertExactJson(['success' => false, 'expired_token' => false, 'data' => [], 'message' => $language === 'en' ? 'Token Invalid' : 'Token tidak valid']);
        $this->getJson('/api/expired', ['Accept-Language' => $language])->assertOk()->assertExactJson([
            'expired_token' => true,
            'message' => $language === 'en' ? 'Token Expired, Please Re login' : 'Token kedaluwarsa, silakan masuk kembali',
        ]);
    }

    #[DataProvider('languages')]
    public function test_permission_middleware_preserves_the_existing_string_success_value(string $language): void
    {
        foreach (['permissions', 'feature'] as $name) {
            $this->getJson("/api/_shared_$name", ['Accept-Language' => $language, 'Authorization' => 'Bearer malformed'])
                ->assertStatus(400)->assertExactJson(['success' => 'false', 'message' => $language === 'en' ? 'Invalid token format' : 'Format token tidak valid']);
        }
    }

    #[DataProvider('languages')]
    public function test_file_authentication_failures_are_localized(string $language): void
    {
        $messages = [
            'content' => ['Content is Empty', 'Konten kosong'],
            'unset' => ['File path not set', 'Lokasi file belum ditentukan'],
            'empty' => ['File path empty', 'Lokasi file kosong'],
            'missing' => ['File not found', 'File tidak ditemukan'],
        ];
        foreach ($messages as $scenario => [$english, $indonesian]) {
            $this->getJson("/api/_shared_file/$scenario", ['Accept-Language' => $language])->assertStatus(401)
                ->assertExactJson(['success' => false, 'message' => $language === 'en' ? $english : $indonesian]);
        }
    }

    #[DataProvider('languages')]
    public function test_default_validation_and_conflict_messages_preserve_field_keys_and_business_values(string $language): void
    {
        $this->getJson('/api/_shared_validation', ['Accept-Language' => $language])->assertOk()->assertExactJson([
            'name' => [$language === 'en' ? 'The name field is required.' : 'Kolom name wajib diisi.'],
        ]);
        $this->getJson('/api/_shared_conflict', ['Accept-Language' => $language])->assertOk()->assertExactJson([
            'message' => $language === 'en'
                ? 'You already have Cuti Tahunan (Pending) on Tue 3 Nov 2026. Cancel the pending request or choose other dates.'
                : 'Anda sudah memiliki Cuti Tahunan (Pending) pada Tue 3 Nov 2026. Batalkan pengajuan yang masih menunggu atau pilih tanggal lain.',
        ]);
    }

    public function test_a_missing_english_entry_uses_indonesian_without_shipping_a_missing_catalog_entry(): void
    {
        $this->app['translator']->addLines(['catalog_probe.only_id' => 'Pesan cadangan.'], 'id');
        Route::get('/api/_catalog_fallback', fn () => response()->json(['message' => __('catalog_probe.only_id')]));
        $this->getJson('/api/_catalog_fallback', ['Accept-Language' => 'en'])->assertJsonPath('message', 'Pesan cadangan.');
    }

    #[DataProvider('languages')]
    public function test_upstream_authentication_messages_are_mapped_without_changing_other_payload_fields(string $language): void
    {
        $request = \Illuminate\Http\Request::create('/api/_upstream_auth', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => $language]);
        $payload = ['success' => false, 'expired_token' => false, 'data' => ['code' => 'unchanged'], 'message' => 'Token Invalid'];
        foreach ([new ValidateBearerToken(), new CheckPermission(), new CheckPermissionMiddleware()] as $middleware) {
            $method = new ReflectionMethod($middleware, 'failed_auth');
            $upstream = new Response(new PsrResponse(401, [], json_encode($payload)));
            $response = $this->app->make(ApiLocale::class)->run($request, fn () => $method->invoke($middleware, $upstream));
            $expected = $payload;
            $expected['message'] = $language === 'en' ? 'Token Invalid' : 'Token tidak valid';
            $this->assertSame(401, $response->getStatusCode());
            $this->assertSame($expected, $response->getData(true));
        }
    }

    public function test_unknown_upstream_authentication_text_gets_a_local_message_and_preserves_array_shape(): void
    {
        $request = \Illuminate\Http\Request::create('/api/_upstream_auth', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'id']);
        $upstream = new Response(new PsrResponse(401, [], json_encode(['message' => ['token' => ['unmapped internal text']], 'data' => []])));
        $method = new ReflectionMethod(new ValidateBearerToken(), 'token_rejected');
        $response = $this->app->make(ApiLocale::class)->run($request, fn () => $method->invoke(new ValidateBearerToken(), $upstream));
        $this->assertSame(['message' => ['token' => ['Permintaan tidak terautentikasi']], 'data' => []], $response->getData(true));
    }

    #[DataProvider('nativeErrors')]
    public function test_legacy_exception_output_is_localized_without_changing_status_or_envelope(string $scenario, string $language, int $status, string $message): void
    {
        [$body, $actualStatus] = $this->native($scenario, $language);
        $this->assertSame($status, $actualStatus);
        if ($scenario === 'server' || $scenario === 'maintenance') {
            $this->assertSame(['message' => $message], $body);
        } else {
            $expected = ['success' => false, 'message' => $message, 'code' => $status];
            if ($scenario === 'session') {
                $expected['expired_token'] = true;
            }
            $this->assertEquals($expected, $body);
        }
    }

    public static function nativeErrors(): array
    {
        $errors = [
            'bad_request' => [400, 'Ops.. Bad Request', 'Ops.. Permintaan tidak valid'],
            'unauthorized' => [401, 'Ops.. unauthorized request', 'Ops.. Permintaan tidak terautentikasi'],
            'session' => [401, 'Ops.. Your Session is expired, please re-login and try again', 'Ops.. Sesi Anda telah berakhir, silakan masuk kembali dan coba lagi'],
            'access' => [403, 'Ops.. Access Denied', 'Ops.. Akses ditolak'],
            'missing' => [404, 'Ops.. Not Found', 'Ops.. Tidak ditemukan'],
            'method' => [405, 'Ops.. Request method not allowed', 'Ops.. Metode permintaan tidak diizinkan'],
            'unacceptable' => [406, 'Ops.. your request is not acceptable', 'Ops.. Permintaan tidak dapat diterima'],
            'conflict' => [409, 'Ops.. Confict Reqest', 'Ops.. Konflik permintaan'],
            'gone' => [410, 'Ops.. Your request has gone', 'Ops.. Sumber daya permintaan tidak lagi tersedia'],
            'length' => [411, 'Ops.. Request Length not meet the requirement', 'Ops.. Panjang permintaan tidak memenuhi persyaratan'],
            'precondition' => [412, 'Ops.. Precondition Failed', 'Ops.. Prasyarat tidak terpenuhi'],
            'media' => [415, 'Ops.. Unsupported Media type', 'Ops.. Jenis media tidak didukung'],
            'unprocessable' => [422, 'Ops.. Unprocessable Entity request', 'Ops.. Permintaan tidak dapat diproses'],
            'throttle' => [429, 'Ops.. Too many request, try again later', 'Ops.. Terlalu banyak permintaan, coba lagi nanti'],
            'query' => [500, 'Ops.. Something Wrong Happen when processing data. Please try again later', 'Ops.. Terjadi kesalahan saat memproses data. Silakan coba lagi nanti'],
            'service' => [503, 'Ops.. Sorry service is not available right now, please try again later', 'Ops.. Maaf, layanan sedang tidak tersedia, silakan coba lagi nanti'],
            'oversize' => [500, 'Ops.. Post Size is too large, Only allowed max 1K', 'Ops.. Ukuran permintaan terlalu besar, maksimum yang diizinkan 1K'],
            'server' => [500, 'Server Error', 'Kesalahan Server'],
            'maintenance' => [503, 'Service Unavailable', 'Layanan tidak tersedia'],
        ];
        $cases = [];
        foreach ($errors as $scenario => [$status, $en, $id]) {
            $cases["$scenario en"] = [$scenario, 'en', $status, $en];
            $cases["$scenario id"] = [$scenario, 'id', $status, $id];
        }

        return $cases;
    }

    #[DataProvider('languages')]
    public function test_native_base_validation_preserves_the_nested_error_array(string $language): void
    {
        [$body, $status] = $this->native('field_validation', $language);
        $this->assertSame(400, $status);
        $this->assertSame(['success' => false, 'message' => $language === 'en' ? 'Attendance validation failed.' : 'Validasi Attendance gagal.', 'data' => ['date' => [$language === 'en' ? 'The date field is required.' : 'Kolom date wajib diisi.']]], $body);
    }

    #[DataProvider('languages')]
    public function test_validation_exception_preserves_its_array_valued_message(string $language): void
    {
        [$body, $status] = $this->native('validation_exception', $language);
        $this->assertSame(422, $status);
        $this->assertSame(['success' => false, 'message' => ['name' => [$language === 'en' ? 'The name field is required.' : 'Kolom name wajib diisi.']], 'code' => 422], $body);
    }

    #[DataProvider('languages')]
    public function test_development_query_diagnostics_keep_their_original_text_after_the_localized_prefix(string $language): void
    {
        [$body, $status] = $this->native('query_development', $language);
        $this->assertSame(500, $status);
        $this->assertStringStartsWith($language === 'en' ? 'Ops.. Something Wrong Happen when processing data. Please try again later' : 'Ops.. Terjadi kesalahan saat memproses data. Silakan coba lagi nanti', $body['message']);
        $this->assertStringContainsString("\n diagnostic marker", $body['message']);
    }

    public function test_non_api_exception_keeps_its_original_english_message(): void
    {
        [$body, $status] = $this->native('web_missing', 'id');
        $this->assertSame(404, $status);
        $this->assertSame('Ops.. Not Found', $body['message']);
    }

    #[DataProvider('languages')]
    public function test_conflict_ranges_preserve_the_original_dates_and_day_count(string $language): void
    {
        Route::get('/api/_shared_range', fn () => response()->json(['message' => (new BaseController())->conflict_message([
            ['name' => 'Cuti', 'dates' => ['2026-11-05', '2026-11-03', '2026-11-04', '2026-11-04'], 'status' => 'Approved'],
        ])]));
        $expected = $language === 'en'
            ? "You already have Cuti (Approved) on Tue 3 Nov 2026 \u{2013} Thu 5 Nov 2026 (3 days). Choose other dates, or contact HRIS if this is not right."
            : "Anda sudah memiliki Cuti (Approved) pada Tue 3 Nov 2026 \u{2013} Thu 5 Nov 2026 (3 hari). Pilih tanggal lain atau hubungi HRIS jika informasi ini tidak sesuai.";
        $this->getJson('/api/_shared_range', ['Accept-Language' => $language])->assertJsonPath('message', $expected);
    }

    #[DataProvider('baseFailures')]
    public function test_shared_helper_failures_keep_their_runtime_parameters(string $scenario, string $language, string $prefix): void
    {
        [$body, $status] = $this->native($scenario, $language);
        $this->assertSame(400, $status);
        $this->assertFalse($body['success']);
        $this->assertStringStartsWith($prefix, $body['message']);
        $this->assertStringNotContainsString('messages.', $body['message']);
    }

    public static function baseFailures(): array
    {
        return [
            ['date_filter', 'en', 'The filter cannot exceed 1 year'],
            ['date_filter', 'id', 'Filter tidak boleh melebihi 1 tahun'],
            ['copy_folder', 'en', 'Failed to process your request when Create Folder target-dir, please try again later'],
            ['copy_folder', 'id', 'Gagal memproses permintaan saat membuat folder target-dir, silakan coba lagi nanti'],
            ['create_folder', 'en', 'Failed create folder '],
            ['create_folder', 'id', 'Gagal membuat folder '],
            ['write_file', 'en', 'Failed Write file response_'],
            ['write_file', 'id', 'Gagal menulis file response_'],
            ['table_missing', 'en', "Failed generate ID demo, Table demo doesn't exist"],
            ['table_missing', 'id', 'Gagal membuat ID demo, tabel demo tidak ditemukan'],
            ['field_missing', 'en', "Failed generate ID demo, Field ID doesn't exist"],
            ['field_missing', 'id', 'Gagal membuat ID demo, kolom ID tidak ditemukan'],
        ];
    }

    public static function languages(): array
    {
        return [['en'], ['id']];
    }

    private function native(string $scenario, string $language): array
    {
        $process = new Process([PHP_BINARY, '-d', 'post_max_size=1K', base_path('tests/Fixtures/shared-api-message.php'), $scenario, $language], base_path(), ['APP_ENV' => 'testing']);
        $process->setTimeout(20);
        $process->mustRun();

        return [json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR), json_decode($process->getErrorOutput(), true, 512, JSON_THROW_ON_ERROR)['status']];
    }
}

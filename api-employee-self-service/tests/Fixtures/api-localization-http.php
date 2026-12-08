<?php

// Loopback-only integration router. Never expose production endpoints.
if (! str_starts_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/api/_wire/')) {
    http_response_code(404);
    exit;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['api_localization.enabled' => true, 'app.debug' => false, 'logging.default' => 'null', 'cache.default' => 'array']);
$app->instance('app_env', 'production');
$app->instance('app_salt', 'wire-localization-test-key');
$request = Illuminate\Http\Request::capture();
$app->instance('user_agent', $request->userAgent());
Illuminate\Support\Facades\Http::preventStrayRequests();
$app->instance(Illuminate\Contracts\Foundation\MaintenanceMode::class, new class implements Illuminate\Contracts\Foundation\MaintenanceMode
{
    public function activate(array $payload): void
    {
    }

    public function deactivate(): void
    {
    }

    public function active(): bool
    {
        return str_starts_with($_SERVER['REQUEST_URI'], '/api/_wire/maintenance');
    }

    public function data(): array
    {
        return ['status' => 503];
    }
});
config(['access.mode' => 'enforce', 'access_routes' => ['GET _wire/access' => ['fixture']], 'services.users_api.url' => 'https://users.fixture']);
Illuminate\Support\Facades\Http::fake(['https://users.fixture/api/access/me' => Illuminate\Support\Facades\Http::response([], 500)]);
$request->attributes->set('nik', 'wire-fixture');
Illuminate\Support\Facades\Route::get('/api/_wire/access', fn () => response()->json([]))->middleware('access');

$success = function (Illuminate\Http\Request $request) {
    $payload = [
        'message' => __('domain.get_basic_info_successfully_b3e4e9'),
        'data' => ['name' => 'Siti — 東京', 'status' => 'Approved', 'review' => 'Memuaskan', 'date' => '2026-11-03', 'amount' => 123.45, 'optional' => null, 'zero' => 0, 'flag' => false],
    ];
    if ($request->has('override')) {
        $payload['is_encrypt'] = $request->boolean('override');
    }
    if ($request->has('note')) {
        $payload['data']['note'] = $request->input('note');
    }

    return (new App\Http\Controllers\BaseController())->jsonTrue($payload);
};
Illuminate\Support\Facades\Route::get('/api/_wire/success', $success);
Illuminate\Support\Facades\Route::post('/api/_wire/encrypted', $success)->middleware('decrypt');
Illuminate\Support\Facades\Route::get('/api/_wire/auth', fn () => response()->json([]))->middleware('validateBearerToken');
Illuminate\Support\Facades\Route::post('/api/_wire/validation', function (Illuminate\Http\Request $request) {
    $request->validate(['name' => 'required']);
});
Illuminate\Support\Facades\Route::post('/api/_wire/size', fn () => response()->json([]));
Illuminate\Support\Facades\Route::get('/api/_wire/server', fn () => throw new RuntimeException('private wire diagnostic'));
Illuminate\Support\Facades\Route::get('/api/_wire/throttle', function (Illuminate\Http\Request $request) {
    return app(Illuminate\Routing\Middleware\ThrottleRequests::class)->handle($request, fn () => response()->json([]), 1, 1);
})->middleware('throttle:1,1');
Illuminate\Support\Facades\Route::post('/api/_wire/upload', fn (Illuminate\Http\Request $request) => (new App\Http\Controllers\UploadController())->upload('unused-path', $request->input('file')));
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);

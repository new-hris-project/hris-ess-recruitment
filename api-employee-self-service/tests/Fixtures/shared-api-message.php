<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['api_localization.enabled' => true, 'app.debug' => false, 'logging.default' => 'null', 'cache.default' => 'array']);
$app->instance('app_env', 'production');
$app->instance('user_agent', 'PostmanRuntime/shared-message-test');
$scenario = $argv[1];
$request = Illuminate\Http\Request::create($scenario === 'web_missing' ? '/_web_missing' : '/api/_shared_message', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => $argv[2], 'HTTP_ACCEPT' => 'application/json']);
$app->instance('request', $request);
register_shutdown_function(fn () => fwrite(STDERR, json_encode(['status' => http_response_code() ?: 200])));

if ($scenario === 'validation_exception') {
    $app->make(App\Support\ApiLocale::class)->run($request, fn () => $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, new Illuminate\Validation\ValidationException(Illuminate\Support\Facades\Validator::make([], ['name' => 'required']))));
    exit;
}
if ($scenario === 'query_development') {
    $app->instance('app_env', 'development');
}

if ($scenario === 'field_validation') {
    $app->make(App\Support\ApiLocale::class)->run($request, fn () => (new App\Http\Controllers\BaseController())->fieldValidation('Attendance', [], ['date' => 'required']));
    exit;
}

if (in_array($scenario, ['date_filter', 'copy_folder', 'create_folder', 'write_file', 'table_missing', 'field_missing'], true)) {
    $app->make(App\Support\ApiLocale::class)->run($request, function () use ($scenario) {
        $base = new App\Http\Controllers\BaseController();
        if ($scenario === 'date_filter') {
            $base->validate_date_range(['start_date' => '2024-01-01', 'end_date' => '2026-01-01']);
        }
        if ($scenario === 'copy_folder') {
            Illuminate\Support\Facades\File::shouldReceive('isDirectory')->with('target-dir')->andReturnFalse();
            Illuminate\Support\Facades\File::shouldReceive('makeDirectory')->with('target-dir', 0777, true)->andReturnFalse();
            $base->copy_file('old-file', 'target-dir', 'new-file');
        }
        if ($scenario === 'create_folder' || $scenario === 'write_file') {
            Illuminate\Support\Facades\File::shouldReceive('exists')->andReturn($scenario === 'write_file');
            Illuminate\Support\Facades\File::shouldReceive('makeDirectory')->andReturnFalse();
            Illuminate\Support\Facades\File::shouldReceive('put')->andReturnFalse();
            $base->setFilePath(['data' => 'unchanged']);
        }
        if ($scenario === 'table_missing' || $scenario === 'field_missing') {
            $tableQuery = Mockery::mock(Illuminate\Database\Query\Builder::class);
            $tableQuery->shouldReceive('selectRaw', 'where')->andReturnSelf();
            $tableQuery->shouldReceive('first')->andReturn($scenario === 'table_missing' ? null : (object) ['TABLE_NAME' => 'demo']);
            $fieldQuery = Mockery::mock(Illuminate\Database\Query\Builder::class);
            $fieldQuery->shouldReceive('selectRaw', 'where')->andReturnSelf();
            $fieldQuery->shouldReceive('first')->andReturnNull();
            Illuminate\Support\Facades\DB::shouldReceive('table')->with('information_schema.TABLES')->andReturn($tableQuery);
            Illuminate\Support\Facades\DB::shouldReceive('table')->with('information_schema.COLUMNS')->andReturn($fieldQuery);
            $base->generateId('demo', 'DEMO');
        }
    });
    exit;
}

$exception = match ($scenario) {
    'bad_request' => new Symfony\Component\HttpKernel\Exception\BadRequestHttpException(),
    'unauthorized' => new Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException('Bearer'),
    'session' => new Illuminate\Auth\AuthenticationException(),
    'access' => new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(),
    'missing', 'web_missing' => new Symfony\Component\HttpKernel\Exception\NotFoundHttpException(),
    'method' => new Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException(['GET']),
    'unacceptable' => new Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException(),
    'conflict' => new Symfony\Component\HttpKernel\Exception\ConflictHttpException(),
    'gone' => new Symfony\Component\HttpKernel\Exception\GoneHttpException(),
    'length' => new Symfony\Component\HttpKernel\Exception\LengthRequiredHttpException(),
    'precondition' => new Symfony\Component\HttpKernel\Exception\PreconditionFailedHttpException(),
    'media' => new Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException(),
    'unprocessable' => new Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(),
    'throttle' => new Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException(),
    'query', 'query_development' => new Illuminate\Database\QueryException('sqlite', 'select baseline', [], new RuntimeException('diagnostic marker')),
    'service' => new Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException(),
    'oversize' => new Illuminate\Http\Exceptions\PostTooLargeException(),
    'maintenance' => new Symfony\Component\HttpKernel\Exception\HttpException(503, 'Service Unavailable'),
    'server' => new RuntimeException('internal diagnostic marker'),
};
$response = $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request, $exception);
http_response_code($response->getStatusCode());
echo $response->getContent();

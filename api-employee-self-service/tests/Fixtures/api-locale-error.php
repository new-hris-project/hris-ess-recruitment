<?php

// Separate process: the legacy exception emitter deliberately exits PHP.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Exceptions\Handler;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['api_localization.enabled' => true, 'logging.default' => 'null', 'cache.default' => 'array', 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
$app['translator']->addLines(['locale_probe.message' => 'English fixture'], 'en');
$app['translator']->addLines(['locale_probe.message' => 'Indonesian fixture', 'locale_probe.id_only' => 'Indonesian fallback fixture'], 'id');

function emitLocaleProbe(int $status, array $body): never
{
    echo json_encode([
        'status' => $status,
        'body' => $body,
        'message_probe' => __('locale_probe.message'),
        'fallback_probe' => __('locale_probe.id_only'),
        'preflight' => app()->bound('test.preflight') ? app('test.preflight') : null,
    ], JSON_THROW_ON_ERROR);
    exit;
}

// Preserve the real handler logic; only capture its terminating output in the fixture envelope.
$app->singleton(ExceptionHandler::class, fn ($app) => new class($app) extends Handler
{
    public function exit($res, $code)
    {
        emitLocaleProbe($code, $res);
    }
});

$scenario = $argv[1];
$app->instance(MaintenanceMode::class, new class($scenario) implements MaintenanceMode
{
    public function __construct(private string $scenario)
    {
    }

    public function activate(array $payload): void
    {
    }

    public function deactivate(): void
    {
    }

    public function active(): bool
    {
        app()->instance('test.preflight', ['locale' => app('translator')->getLocale(), 'fallback' => app('translator')->getFallback()]);

        return $this->scenario === 'maintenance';
    }

    public function data(): array
    {
        return ['status' => 503];
    }
});

$server = ['HTTP_ACCEPT_LANGUAGE' => 'en', 'HTTP_ACCEPT' => 'application/json'];
if ($scenario === 'oversize') {
    $server['CONTENT_LENGTH'] = 2048;
}
$request = Request::create('http://localhost/api/_locale_missing', $scenario === 'oversize' ? 'POST' : 'GET', [], [], [], $server);
$app->instance('request', $request);

if ($scenario === 'handler') {
    $response = $app->make(ExceptionHandler::class)->render($request, new NotFoundHttpException());
} else {
    $response = $app->make(Kernel::class)->handle($request);
}

emitLocaleProbe($response->getStatusCode(), json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR));

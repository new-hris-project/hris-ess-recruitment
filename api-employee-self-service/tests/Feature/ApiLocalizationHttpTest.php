<?php

namespace Tests\Feature;

use App\Http\Controllers\BaseController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiLocalizationHttpTest extends TestCase
{
    private static $server;

    private static $serverLog;

    private static int $port;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if (! $socket) {
            throw new \RuntimeException($error);
        }
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$serverLog = tmpfile();
        // A direct process handle avoids Windows taskkill /T during teardown.
        self::$server = proc_open([PHP_BINARY, '-d', 'post_max_size=1K', '-d', 'display_errors=0', '-d', 'log_errors=0', '-S', '127.0.0.1:'.self::$port, 'tests/Fixtures/api-localization-http.php'], [0 => ['pipe', 'r'], 1 => self::$serverLog, 2 => self::$serverLog], $pipes, dirname(__DIR__, 2), null, ['bypass_shell' => true]);
        if (! is_resource(self::$server)) {
            throw new \RuntimeException('Unable to start loopback test server');
        }
        fclose($pipes[0]);
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $probe = @stream_socket_client('tcp://127.0.0.1:'.self::$port, $errno, $error, 0.1);
            if ($probe) {
                fclose($probe);

                return;
            }
            usleep(50000);
        }
        rewind(self::$serverLog);
        $diagnostic = stream_get_contents(self::$serverLog);
        self::tearDownAfterClass();
        throw new \RuntimeException($diagnostic);
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            fclose(self::$serverLog);
        }
        parent::tearDownAfterClass();
    }

    private function wire(string $path, ?string $language, string $agent = 'PostmanRuntime/test', string $method = 'GET', string $body = '', array $extra = []): array
    {
        $socket = stream_socket_client('tcp://127.0.0.1:'.self::$port, $errno, $error, 5);
        $this->assertIsResource($socket, $error);
        stream_set_timeout($socket, 10);
        $headers = ['Host: localhost', 'Accept: application/json', 'User-Agent: '.$agent, 'Connection: close', 'Content-Length: '.strlen($body)];
        if ($language !== null) {
            $headers[] = 'Accept-Language: '.$language;
        }
        fwrite($socket, $method.' /api/_wire/'.$path." HTTP/1.1\r\n".implode("\r\n", array_merge($headers, $extra))."\r\n\r\n".$body);
        $raw = stream_get_contents($socket);
        $this->assertFalse(stream_get_meta_data($socket)['timed_out']);
        fclose($socket);
        [$head, $content] = explode("\r\n\r\n", $raw, 2);
        $lines = explode("\r\n", $head);
        preg_match('/HTTP\/1\.\d (\d+)/', array_shift($lines), $status);
        $parsed = [];
        foreach ($lines as $line) {
            [$key, $value] = explode(':', $line, 2);
            $parsed[strtolower($key)] = trim($value);
        }
        if (isset($parsed['content-length'])) {
            $this->assertSame(strlen($content), (int) $parsed['content-length'], 'Content-Length must describe the transmitted body');
        }

        return [(int) $status[1], $parsed, $content];
    }

    public static function successCases(): array
    {
        $cases = [];
        foreach (['en', 'id', null, 'fr'] as $language) {
            foreach ([['PostmanRuntime/test', null, false], ['Flutter/test', null, true], ['Flutter/test', false, false], ['PostmanRuntime/test', true, true]] as [$agent, $override, $encrypted]) {
                $cases[] = [$language, $agent, $override, $encrypted];
            }
        }

        return $cases;
    }

    #[DataProvider('successCases')]
    public function test_success_preserves_data_and_actual_http_framing(?string $language, string $agent, ?bool $override, bool $encrypted): void
    {
        [$status, $headers, $body] = $this->wire('success'.($override === null ? '' : '?override='.(int) $override), $language, $agent);
        $this->assertSame(200, $status);
        $this->assertStringStartsWith('application/json', $headers['content-type']);
        $this->assertSame('*', $headers['access-control-allow-origin']);
        $this->assertArrayHasKey('x-elapsed-time', $headers);
        app()->instance('app_salt', 'wire-localization-test-key');
        $payload = json_decode($encrypted ? (new BaseController())->udecode($body) : $body, true, 512, JSON_THROW_ON_ERROR);
        $expected = ['success' => true, 'message' => $language === 'en' ? 'Get basic info successfully.' : 'Berhasil mengambil informasi dasar.', 'data' => ['name' => 'Siti — 東京', 'status' => 'Approved', 'review' => 'Memuaskan', 'date' => '2026-11-03', 'amount' => 123.45, 'optional' => null, 'zero' => 0, 'flag' => false]];
        if ($override !== null) {
            $expected['is_encrypt'] = $override;
        }
        $this->assertSame($expected, $payload);
    }

    public static function failureCases(): array
    {
        $cases = [];
        foreach (['en', 'id'] as $language) {
            foreach ([['auth', 'GET', 401], ['validation', 'POST', 422], ['missing', 'GET', 404], ['success', 'PATCH', 405], ['size', 'POST', 500], ['throttle', 'GET', 429], ['server', 'GET', 500], ['access', 'GET', 503], ['maintenance', 'GET', 503]] as [$path, $method, $status]) {
                $cases[] = [$language, $path, $method, $status];
            }
        }

        return $cases;
    }

    #[DataProvider('failureCases')]
    public function test_early_and_framework_errors(string $language, string $path, string $method, int $expectedStatus): void
    {
        [$status, , $body] = $this->wire($path, $language, 'Flutter/test', $method, $path === 'size' ? str_repeat('x', 4096) : '', ['Content-Type: application/json']);
        $this->assertSame($expectedStatus, $status);
        $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('message', $payload);
        $this->assertStringNotContainsString('private wire diagnostic', $body);
        $expected = [
            'auth' => ['success' => false, 'expired_token' => true, 'data' => [], 'message' => __('messages.auth.token_required', [], $language)],
            'server' => ['message' => __('messages.framework.server_error', [], $language)],
            'access' => ['success' => false, 'data' => [], 'message' => __('messages.errors.access_service_unavailable', [], $language)],
            'maintenance' => ['message' => __('messages.framework.service_unavailable', [], $language)],
        ];
        if (isset($expected[$path])) {
            $this->assertSame($expected[$path], $payload);
        }
        if ($path === 'validation') {
            $this->assertSame(['success' => false, 'message' => ['name' => [__('validation.required', ['attribute' => 'name'], $language)]], 'code' => 422], $payload);
        }
        $errorKeys = ['missing' => 'not_found', 'success' => 'method_not_allowed', 'size' => 'post_too_large', 'throttle' => 'too_many_requests'];
        if (isset($errorKeys[$path])) {
            $this->assertSame(['success' => false, 'message' => __('messages.errors.'.$errorKeys[$path], $path === 'size' ? ['max' => '1K'] : [], $language), 'code' => $expectedStatus], $payload);
        }
    }

    public function test_encrypted_body_does_not_override_header_language(): void
    {
        app()->instance('app_salt', 'wire-localization-test-key');
        $controller = new BaseController();
        foreach (['id', 'en'] as $language) {
            $body = json_encode(['encrypted_data' => $controller->uencode(json_encode(['note' => 'Halo — 東京', 'locale' => $language === 'id' ? 'en' : 'id']))]);
            [$status, , $encoded] = $this->wire('encrypted', $language, 'Flutter/test', 'POST', $body, ['Content-Type: application/json']);
            $payload = json_decode($controller->udecode($encoded), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(200, $status);
            $this->assertSame('Halo — 東京', $payload['data']['note']);
            $this->assertSame($language === 'en' ? 'Get basic info successfully.' : 'Berhasil mengambil informasi dasar.', $payload['message']);
        }
    }

    public function test_cors_preflight_accepts_language_header(): void
    {
        [$status, $headers] = $this->wire('success', 'id', 'Flutter/test', 'OPTIONS', '', ['Origin: https://frontend.test', 'Access-Control-Request-Method: GET', 'Access-Control-Request-Headers: accept-language,content-type']);
        $this->assertSame(204, $status);
        $this->assertStringContainsString('accept-language', strtolower($headers['access-control-allow-headers']));
    }

    public function test_multipart_language_comes_from_header(): void
    {
        foreach (['en', 'id'] as $language) {
            $body = "--wireBoundary\r\nContent-Disposition: form-data; name=\"file\"\r\n\r\n".base64_encode('plain text')."\r\n--wireBoundary\r\nContent-Disposition: form-data; name=\"locale\"\r\n\r\nen\r\n--wireBoundary--\r\n";
            [$status, , $content] = $this->wire('upload', $language, 'PostmanRuntime/test', 'POST', $body, ['Content-Type: multipart/form-data; boundary=wireBoundary']);
            $this->assertSame(200, $status);
            $this->assertSame(['success' => false, 'path' => '', 'message' => $language === 'en' ? "Failed upload file format text/plain doesn't support" : 'Gagal mengunggah file, format text/plain tidak didukung'], json_decode($content, true, 512, JSON_THROW_ON_ERROR));
        }
    }
}

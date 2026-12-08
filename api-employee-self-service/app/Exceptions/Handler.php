<?php

namespace App\Exceptions;

use App\Support\ApiLocale;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\LengthRequiredHttpException;
use Symfony\Component\HttpKernel\Exception\PreconditionFailedHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Illuminate\Support\Facades\Log;
use Throwable;
use Exception;
use Illuminate\Support\Str;
use App\Models\PersonalAccessTokens;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $exception) {

        });

        $this->renderable(function (Exception $exception, $request) {
            $this->error_handler($exception, $request);
        });
    }

    public function render($request, Throwable $e)
    {
        // Also covers errors raised before middleware runs or after its context unwinds.
        return $this->container->make(ApiLocale::class)->run($request, fn ($request) => parent::render($request, $e));
    }

    protected function convertExceptionToArray(Throwable $e)
    {
        $response = parent::convertExceptionToArray($e);
        if (!request()->is('api', 'api/*') || config('app.debug')) return $response;

        $key = 'messages.framework.server_error';
        if ($this->isHttpException($e)) {
            $key = match ($e->getMessage()) {
                'Service Unavailable' => 'messages.framework.service_unavailable',
                'Bad hostname provided.' => 'messages.framework.bad_hostname',
                'Not found.' => 'messages.framework.not_found',
                'CSRF token mismatch.' => 'messages.framework.csrf_mismatch',
                default => 'messages.framework.request_failed',
            };
        }
        $response['message'] = __($key);

        return $response;
    }

    private function message(string $key, array $replace = []): string
    {
        // The API language feature must not change existing web exception wording.
        return __($key, $replace, request()->is('api', 'api/*') ? null : 'en');
    }

    public function logit($msg, $ip, $uri, $code) {
        Log::info($msg);
        Log::info('IP : '.$ip);
        Log::info('URI : '.$uri);
        Log::info('Code : '.$code);
    }

    private function error_handler($exception, $request) {
        $request = request();
        $uri = $request->path();
        $url = $request->url();
        $full_url = $request->fullUrl();
        $ip = $request->ip();
        $res = array();
        $res['success'] = false;
        $res['message'] = '';
        $res['code'] = '';

        if ($exception instanceof BadRequestHttpException) {
            $res['message'] = $this->message('messages.errors.bad_request');
            $res['code'] = 400;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof UnauthorizedHttpException) {
            $res['message'] = $this->message('messages.errors.unauthorized');
            $res['code'] = 401;
            // $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof AuthenticationException) {
            $res['expired_token'] = true;
            $res['message'] = $this->message('messages.errors.session_expired');
            $res['code'] = 401;

            $token = $request->header('Authorization');
            if ($token && Str::startsWith($token, 'Bearer ')) {
                $token = str_replace('Bearer ', '', $token);
                $find = stripos($token, '|');
                if ($find) {
                    $tokens = explode('|', $token);
                    $tokenId = $tokens[0];
                    $exist = PersonalAccessTokens::find($tokenId);
                    if ($exist) {
                        $exist->expires_at = now(resolve('app_timezone'));
                        $exist->save();
                    }
                }
            }
            // $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof AccessDeniedHttpException) {
            $res['message'] = $this->message('messages.errors.access_denied');
            $res['code'] = 403;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof NotFoundHttpException) {
            $res['message'] = $this->message('messages.errors.not_found');
            $res['code'] = 404;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof MethodNotAllowedHttpException) {
            $res['message'] = $this->message('messages.errors.method_not_allowed');
            $res['code'] = 405;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof NotAcceptableHttpException) {
            $res['message'] = $this->message('messages.errors.not_acceptable');
            $res['code'] = 406;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof ConflictHttpException) {
            $res['message'] = $this->message('messages.errors.conflict');
            $res['code'] = 409;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof GoneHttpException) {
            $res['message'] = $this->message('messages.errors.gone');
            $res['code'] = 410;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof LengthRequiredHttpException) {
            $res['message'] = $this->message('messages.errors.length_required');
            $res['code'] = 411;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof PreconditionFailedHttpException) {
            $res['message'] = $this->message('messages.errors.precondition_failed');
            $res['code'] = 412;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof UnsupportedMediaTypeHttpException) {
            $res['message'] = $this->message('messages.errors.unsupported_media');
            $res['code'] = 415;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof ValidationException) {
            $res['message'] = $exception->errors();
            $res['code'] = 422;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof UnprocessableEntityHttpException) {
            $res['message'] = $this->message('messages.errors.unprocessable');
            $res['code'] = 422;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof TooManyRequestsHttpException) {
            $res['message'] = $this->message('messages.errors.too_many_requests');
            $res['code'] = 429;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof QueryException) {
            $res['message'] = $this->message('messages.errors.query_failed');
            $log_message = $exception->getMessage();
            if (strtolower(resolve('app_env')) !== 'production') {
                $res['message'] .= "\n $log_message";
            }
            $res['code'] = 500;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof ServiceUnavailableHttpException) {
            $res['message'] = $this->message('messages.errors.service_unavailable');
            $res['code'] = 503;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
        else if ($exception instanceof PostTooLargeException) {
			$maxPostSize = ini_get('post_max_size');
            $res['message'] = $this->message('messages.errors.post_too_large', ['max' => $maxPostSize]);
            $res['code'] = 500;
            $this->logit($res['message'], $ip, $uri, $res['code']);
            return $this->exit($res,  $res['code']);
        }
    }

    public function exit($res, $code) {

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $content = json_encode($res);
        $contentLength = strlen($content);
        $executionTime = microtime(true) - LARAVEL_START;

        /*Set response header*/
		header("Access-Control-Allow-Origin: *");
        // header("Cache-Control: public");
        // header("Cache-Control: max-age=2592000");
		header("Content-Type: application/json; charset=UTF-8");
        header("Content-Length: $contentLength");
        header("X-Elapsed-Time: $executionTime");
        http_response_code($code);
        exit($content);
    }
}

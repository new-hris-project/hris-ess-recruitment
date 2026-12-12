<?php

namespace App\Providers;

use App\Audit\AuditTrailMiddleware;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('user_agent', function ($app) {
            return null; // Default value if user agent is not captured yet
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Audit trail (app/Audit, config/audit.php): saved after the response is sent, never changes it
        if (!$this->app->runningInConsole() && class_exists(AuditTrailMiddleware::class)) {
            $this->app->make(HttpKernel::class)->pushMiddleware(AuditTrailMiddleware::class);
        }

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Schema::defaultStringLength(150);
        config(['app.locale' => 'id']);
        Carbon::setLocale('id');
        date_default_timezone_set('Asia/Jakarta');
        app()->instance('app_env', env('APP_ENV', 'PRODUCTION'));
        app()->instance('token_ability_single', env('TOKEN_ABILITY_SINGLE', ['read', 'write', 'update']));
        app()->instance('token_ability_multiple', env('TOKEN_ABILITY_MULTIPLE', ['read', 'write', 'update']));
        app()->instance('app_token_setting', env('APP_TOKEN_SETTING', 'multiple'));
        app()->instance('app_salt', env('APP_SALT', '-'));
        app()->instance('app_timezone', env('APP_TIMEZONE', 'Asia/Jakarta'));
        app()->instance('default_password', env('DEFAULT_USER_PASS', 'FR123456'));
        app()->instance('company_group', getenv('COMPANY_GROUP'));
        app()->instance('db_prefix', getenv('DB_PREFIX'));
        // full-api: the database is DB_CONNECTION (psikotes_api); DB_DATABASE is only the connection's name (old "psikotes" database)
        app()->instance('db_default', getenv('DB_CONNECTION'));
        // full-api: login accounts and tokens live in the access database (ACCESS_DB_DATABASE, hr_access_api), owned by api-users-new
        app()->instance('db_access', (getenv('ACCESS_DB_DATABASE') ?: 'hr_access') . '.');
        app()->instance('db_connection', getenv('DB_CONNECTION'));
        app()->instance('db_talent_acquisition', getenv('DB_CONNECTION').'.');
        app()->instance('PUSH_APP_ID', getenv('PUSH_APP_ID'));
        app()->instance('PUSH_TOKEN', getenv('PUSH_TOKEN'));
        app()->instance('PUSH_URL', getenv('PUSH_URL'));
        app()->instance('APP_URL', getenv('APP_URL'));

    }
}

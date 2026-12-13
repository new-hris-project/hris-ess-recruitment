<?php

namespace App\Providers;
use App\Audit\AuditTrailMiddleware;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\ServiceProvider;
use Carbon\Carbon;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // full-api, option 2 (the user, 12-12-2026): HRIS data of one request only (app/Hris/HrisLive), never kept
        $this->app->scoped(\App\Hris\HrisLive::class);
        // the biodata CutiPlafonService read ahead (preload) lives for one request or job only
        $this->app->scoped(\App\Services\CutiPlafonService::class);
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

        // full-api, option 2: the old HRIS tables are read through the connection "hrisv1" (HRIS API v1 at the time of the
        // request). No other connection may name them: the former copy (HRIS_CACHE_DATABASE) is gone.
        \Illuminate\Support\Facades\DB::extend(\App\Hris\HrisLive::DB, fn () => new \App\Hris\HrisLiveConnection());
        $this->app['events']->listen(\Illuminate\Database\Events\ConnectionEstablished::class, function ($e) {
            if ($e->connection->getName() !== \App\Hris\HrisLive::DB) {
                $e->connection->beforeExecuting(function ($sql) {
                    if (preg_match('/[`"\s(,]hrisv1[`"]?\./i', ' ' . $sql)) {
                        throw new \RuntimeException('HRIS tables are read through the hrisv1 connection only (HRIS API v1).');
                    }
                });
            }
        });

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
        app()->instance('db_default', getenv('DB_DATABASE'));
        // full-api, option 2 (the user, 12-12-2026): the hr_master / hr_transaksi / payroll tables are read from the HRIS API v1
        // at the time of the request (connection "hrisv1", app/Hris/HrisLive); no copy, no cache, never the old databases
        app()->instance('db_hr_master', \App\Hris\HrisLive::DB . '.');
        // full-api: login accounts and tokens live in the access database (ACCESS_DB_DATABASE, hr_access_api), owned by api-users-new
        app()->instance('db_access', (getenv('ACCESS_DB_DATABASE') ?: 'hr_access') . '.');
        app()->instance('db_hr_transaksi', \App\Hris\HrisLive::DB . '.');
        app()->instance('db_talent_acquisition', getenv('DB_DATABASE').'.');
        app()->instance('db_psikotes', getenv('DB_PSIKOTES_DATABASE').'.');
        // informance is gone (the user, 10-12-2026): IDP / Talent Development live in talent_development, "see all" in HRIS User Group
        app()->instance('db_ess_mst', getenv('DB_ESS_MASTER_DATABASE').'.');
        app()->instance('db_ess_trn', getenv('DB_ESS_TRANSACTION_DATABASE').'.');
        // Tanpa nilai di .env nama DB kosong ("u1043214_.trn_talent_request"), jadi pakai nama standar
        app()->instance('db_talent_development', (getenv('DB_TALENT_DEVELOPMENT_DATABASE') ?: 'talent_development').'.');
        app()->instance('db_payroll', \App\Hris\HrisLive::DB . '.');
        app()->instance('db_talent_recruitment', (getenv('DB_TALENT_RECRUITMENT_DATABASE') ?: 'talent_recruitment').'.');
        app()->instance('VALIDATE_TOKEN_URL', getenv('VALIDATE_TOKEN_URL'));
        app()->instance('APP_URL', getenv('APP_URL'));
        app()->singleton('user_id', function () {
            return auth()->user()->id;
        });
    }
}

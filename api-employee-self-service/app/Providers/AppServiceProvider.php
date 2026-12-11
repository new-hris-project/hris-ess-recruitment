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
        //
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
        // full-api: the hr_master / hr_transaksi / payroll tables are read from the HRIS copy of api-ess (HRIS_CACHE_DATABASE,
        // filled by php artisan hris:cache-sync from the HRIS API v1), never from the old databases; without it they fail
        $hrisCache = getenv('HRIS_CACHE_DATABASE') ?: '';
        app()->instance('db_hris_cache', $hrisCache);
        app()->instance('db_hr_master', $hrisCache.'.');
        // full-api: login accounts and tokens live in the access database (ACCESS_DB_DATABASE, hr_access_api), owned by api-users-new
        app()->instance('db_access', (getenv('ACCESS_DB_DATABASE') ?: 'hr_access') . '.');
        app()->instance('db_hr_transaksi', $hrisCache.'.');
        app()->instance('db_talent_acquisition', getenv('DB_DATABASE').'.');
        app()->instance('db_psikotes', getenv('DB_PSIKOTES_DATABASE').'.');
        // informance is gone (the user, 10-12-2026): IDP / Talent Development live in talent_development, "see all" in HRIS User Group
        app()->instance('db_ess_mst', getenv('DB_ESS_MASTER_DATABASE').'.');
        app()->instance('db_ess_trn', getenv('DB_ESS_TRANSACTION_DATABASE').'.');
        // Tanpa nilai di .env nama DB kosong ("u1043214_.trn_talent_request"), jadi pakai nama standar
        app()->instance('db_talent_development', (getenv('DB_TALENT_DEVELOPMENT_DATABASE') ?: 'talent_development').'.');
        app()->instance('db_bsc', getenv('DB_BSC_DATABASE').'.');
        // full-api: payroll tables (trn_gaji_final) are read from the HRIS copy too
        app()->instance('db_payroll', $hrisCache.'.');
        app()->instance('db_talent_recruitment', (getenv('DB_TALENT_RECRUITMENT_DATABASE') ?: 'talent_recruitment').'.');
        app()->instance('VALIDATE_TOKEN_URL', getenv('VALIDATE_TOKEN_URL'));
        app()->instance('APP_URL', getenv('APP_URL'));
        app()->singleton('user_id', function () {
            return auth()->user()->id;
        });
    }
}

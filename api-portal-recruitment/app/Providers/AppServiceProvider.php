<?php

namespace App\Providers;

use App\Audit\AuditTrailMiddleware;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Carbon\Carbon;

class AppServiceProvider extends ServiceProvider
{
	/**
	 * Register any application services.
	 */
	public function register(): void
	{
		// The app keeps its own token tables (personal_access_token in the access database ACCESS_DB_DATABASE, trn_candidate_personal_access_token).
		// Sanctum 4 (Laravel 11) no longer runs its own personal_access_tokens migration, so nothing to switch off here.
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
		app()->instance('db_hr_master', getenv('DB_HR_MASTER_DATABASE') . '.');
		// full-api: login accounts and tokens live in the access database (ACCESS_DB_DATABASE, hr_access_api), owned by api-users-new
		app()->instance('db_access', (getenv('ACCESS_DB_DATABASE') ?: 'hr_access') . '.');
		app()->instance('db_hr_transaksi', getenv('DB_HR_TRANSAKSI_DATABASE') . '.');
		app()->instance('db_talent_acquisition', getenv('DB_DATABASE') . '.');
		app()->instance('db_psikotes', getenv('DB_PSIKOTES_DATABASE') . '.');
		app()->instance('db_informance', getenv('DB_INFORMANCE_DATABASE') . '.');
		app()->instance('db_ess_mst', getenv('DB_ESS_MASTER_DATABASE') . '.');
		app()->instance('db_ess_trn', getenv('DB_ESS_TRANSACTION_DATABASE') . '.');
		app()->instance('db_talent_development', getenv('DB_TALENT_DEVELOPMENT_DATABASE') . '.');
		app()->instance('db_bsc', getenv('DB_BSC_DATABASE') . '.');
		app()->instance('db_talent_recruitment', getenv('DB_TALENT_RECRUITMENT_DATABASE') . '.');
		app()->instance('VALIDATE_TOKEN_URL', getenv('VALIDATE_TOKEN_URL'));
		app()->instance('APP_URL', getenv('APP_URL'));
		app()->singleton('user_id', function () {
			return auth()->user()->id;
		});

		$this->blockDestructiveCommands();
	}

	/** Artisan commands that drop every table (or the whole schema) of the default database. */
	private const DESTRUCTIVE_COMMANDS = ['db:wipe', 'migrate:fresh', 'migrate:refresh', 'migrate:reset'];

	/**
	 * Refuse the commands above on any database except SQLite (the in-memory one the tests use), so a stray
	 * `php artisan migrate:fresh` cannot wipe a MySQL server. --force does not bypass this. To run one of them
	 * on purpose, drop the tables by hand in SQL.
	 */
	private function blockDestructiveCommands(): void
	{
		if (!$this->app->runningInConsole()) return;

		Event::listen(CommandStarting::class, function (CommandStarting $event) {
			if (!in_array($event->command, self::DESTRUCTIVE_COMMANDS, true)) return;

			$connection = config('database.default');
			if (config("database.connections.$connection.driver") === 'sqlite') return;

			throw new \RuntimeException(
				"`php artisan {$event->command}` is disabled in this project: it drops every table of the database "
				. "(default connection '$connection'). Use targeted migrations instead (migrate, migrate:rollback --step=1)."
			);
		});
	}
}

<?php

use App\Http\Controllers\CandidateAuthController;
use App\Http\Controllers\CandidatePasswordResetController;
use App\Http\Controllers\CronController;
use Illuminate\Support\Facades\Route;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Candidate login for Portal 2. HR's own login stays in api-users-new; HR generates candidate accounts in
| api-portal-recruitment. All routes are under /api (RouteServiceProvider).
|
*/

Route::get('/', function () {
	$format = 'Y-m-d H:i:s.u\Z';
	$utc = gmdate($format);
	$date = Carbon::parse($utc)->setTimezone('Asia/Jakarta')->toDateTimeString();

	return "$date";
});

// the schedule (the daily account purge), curled every minute by the host's cron (header X-Cron-Key); plain JSON, no decrypt
Route::middleware(['corsAuth', 'captureUA'])->post('cron/run', [CronController::class, 'run']);

Route::middleware(['corsAuth', 'captureUA', 'decrypt'])->prefix('candidate')->group(function () {

	//// public routes (no token needed)
	Route::post('login', [CandidateAuthController::class, 'login']);
	Route::post('forgot-password', [CandidatePasswordResetController::class, 'forgot']);
	Route::post('reset-password', [CandidatePasswordResetController::class, 'reset']);

	//// need a candidate token ("id|token" from login)
	Route::middleware(['candidateToken'])->group(function () {
		Route::post('change-password', [CandidateAuthController::class, 'changePassword']);
		Route::post('logout', [CandidateAuthController::class, 'logout']);
		Route::get('me', [CandidateAuthController::class, 'me']);
	});

});

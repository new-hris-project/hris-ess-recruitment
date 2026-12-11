<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserGrantController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\CaptureUserAgent;
use App\Http\Middleware\CorsAuth;
use App\Http\Middleware\Decrypt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::get('/', function () {
    $format = 'Y-m-d H:i:s.u\Z';
    $utc = gmdate($format);
    $date = Carbon::parse($utc)->setTimezone('Asia/Jakarta')->toDateTimeString();

    return "$date";
});

// Route::middleware(['auth:sanctum'])->group( function () {
// 	Route::get('check_token', [UserController::class, 'check_token']);
// });

Route::get('/expired', function () {
    $res = [
        "success" => false,
        "expired_token" => true,
        "data" => [],
        "message" => 'Token Expired, Please Re login'
    ];

    return response()->json($res, 200);
});

// full-api: webhook of the HRIS API v1 (signed body, no token; see HrisWebhookController)
Route::post('hris/webhook', [\App\Http\Controllers\HrisWebhookController::class, 'receive']);

Route::middleware([Decrypt::class, CorsAuth::class, CaptureUserAgent::class])->group(function () {
    Route::post('login', [LoginController::class, 'index']);

    Route::post('reset_password', [UserController::class, 'reset_password']);
    Route::post('update_password', [UserController::class, 'update_password']);

});

// User access: HR token required
Route::middleware([Decrypt::class, CorsAuth::class, CaptureUserAgent::class, 'validateBearerToken'])->prefix('access')->group(function () {
    Route::get('me', [AccessController::class, 'me']);
    Route::get('users/{nik}', [AccessController::class, 'user']);

    // Grants per user: access.admin.user_access.manage
    Route::middleware('access:access.admin.user_access.manage')->group(function () {
        Route::get('users', [UserGrantController::class, 'index']);
        Route::get('users/{nik}/grants', [UserGrantController::class, 'show']);
        Route::put('users/{nik}/grants', [UserGrantController::class, 'update']);
        // Changes users' access, not the role itself, so it is guarded by user_access.manage.
        Route::post('roles/{id}/users', [UserGrantController::class, 'assignRole'])->whereNumber('id');
        Route::post('users/{nik}/reset-password', [UserController::class, 'admin_reset_password']);
    });

    // Catalog and roles: access.admin.catalog.manage
    Route::middleware('access:access.admin.catalog.manage')->group(function () {
        Route::get('catalog', [CatalogController::class, 'tree']);

        Route::get('roles', [RoleController::class, 'index']);
        Route::post('roles', [RoleController::class, 'store']);
        Route::get('roles/{id}', [RoleController::class, 'show'])->whereNumber('id');
        Route::patch('roles/{id}', [RoleController::class, 'update'])->whereNumber('id');
        Route::delete('roles/{id}', [RoleController::class, 'destroy'])->whereNumber('id');
        Route::put('roles/{id}/actions', [RoleController::class, 'setActions'])->whereNumber('id');

        $levels = 'applications|modules|features|actions';
        Route::post('{level}', [CatalogController::class, 'store'])->where('level', $levels);
        Route::patch('{level}/{id}', [CatalogController::class, 'update'])->where('level', $levels)->whereNumber('id');
        Route::delete('{level}/{id}', [CatalogController::class, 'destroy'])->where('level', $levels)->whereNumber('id');
    });
});

// Route::middleware(['auth:sanctum'])->group(function () {
//     Route::post('updatePasswordMobile', [UserController::class, 'updatePassword']);
// });


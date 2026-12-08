<?php

use App\Http\Controllers\LoginController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PertanyaanController;
use App\Http\Controllers\PesertaController;
use App\Http\Controllers\SoalController;
use App\Http\Controllers\TrnSoalController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\CaptureUserAgent;
use App\Http\Middleware\CorsAuth;
use App\Http\Middleware\Decrypt;
use App\Http\Middleware\ValidateBearerToken;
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

Route::post('/register', [PesertaController::class, 'register']);

Route::get('/expired', function () {
    $res = [
        "success" => false,
        "expired_token" => true,
        "data" => [],
        "message" => 'Token telah kadaluarsa, silahkan hubungi tim HR'
    ];

    return response()->json($res, 200);
})->name('expired');

Route::get('/lewat', function () {
    $res = [
        "success" => false,
        "data" => [],
        "message" => 'Psikotest telah selesai, anda tidak diperkenankan untuk mengumpul'
    ];

    return response()->json($res, 200);
})->name('lewat');

Route::middleware([Decrypt::class, CorsAuth::class, CaptureUserAgent::class])->group(function () {


    Route::middleware(['throttle:5,1'])->group(function () {
        Route::post('login', [PesertaController::class, 'login']);
//         Route::post('resetPassword', [UserController::class, 'resetPassword']);
    });

    Route::middleware([ValidateBearerToken::class])->group(function () {
        
        Route::apiResource('soal', SoalController::class, [
            'only' => ['index', 'show', 'update', 'store']
        ]);

        Route::apiResource('trn_soal', TrnSoalController::class, [
            'only' => ['store']
        ]);

        Route::get('/getInfo', [PesertaController::class, 'getInfo']);

        Route::patch('/update_peserta', [PesertaController::class, 'update_peserta']);
        
    });
});



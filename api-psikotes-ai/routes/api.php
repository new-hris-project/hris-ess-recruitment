<?php

use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PertanyaanController;
use App\Http\Controllers\PesertaController;
use App\Http\Controllers\SoalController;
use App\Http\Controllers\TrnSoalController;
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



// full-api (12-12-2026): the recruitment portal server (header X-Internal-Key = INTERNAL_API_KEY) reads and writes the psikotes data
// here, no longer in this API's database itself (one owner per database). Plain JSON; the portal answers its own clients as before.
Route::middleware([\App\Http\Middleware\PortalInternalKey::class])->prefix('internal/portal')->group(function () {
    Route::post('peserta/register', [\App\Http\Controllers\Portal\PesertaPsikotesController::class, 'register']);
    Route::post('peserta/{email}/reset-login', [\App\Http\Controllers\Portal\PesertaPsikotesController::class, 'resetTokenPsikotes'])->where('email', '[^/]+');
    Route::get('batches', [\App\Http\Controllers\Portal\PsikotesController::class, 'getAllBatchPsikotest']);
    Route::post('batches', [\App\Http\Controllers\Portal\PsikotesController::class, 'batchPsikotest']);
    Route::get('batches/{batch}', [\App\Http\Controllers\Portal\PsikotesController::class, 'getPesertaByBatch']);
    Route::patch('batches/{batch}', [\App\Http\Controllers\Portal\PsikotesController::class, 'updateBatch']);
    Route::get('scores/{email}/{testType}', [\App\Http\Controllers\Portal\PsikotesScoreController::class, 'getTestScore'])->where('email', '[^/]+');
    Route::get('images/{email}', [\App\Http\Controllers\Portal\PsikotesScoreController::class, 'getTestImage'])->where('email', '[^/]+');
    Route::post('scores/search', [\App\Http\Controllers\Portal\PsikotesScoreController::class, 'getTestScoreByEmail']);
    Route::post('scores/kpl/search', [\App\Http\Controllers\Portal\PsikotesScoreController::class, 'getTestScoreByEmailKpl']);
    Route::get('report/excel', [\App\Http\Controllers\Portal\PsikotesScoreController::class, 'getScore']);
    Route::get('report/check', [\App\Http\Controllers\Portal\PsikotesScoreController::class, 'getScoreCheck']);
    Route::get('account', [\App\Http\Controllers\Portal\AttemptController::class, 'show']);
    Route::post('account/reset-login', [\App\Http\Controllers\Portal\AttemptController::class, 'resetLogin']);
    Route::get('invitation', [\App\Http\Controllers\Portal\AttemptController::class, 'invitation']);
    Route::get('attempts', [\App\Http\Controllers\Portal\AttemptController::class, 'index']);
    Route::post('attempts', [\App\Http\Controllers\Portal\AttemptController::class, 'store']);
    Route::get('attempts/{id}', [\App\Http\Controllers\Portal\AttemptController::class, 'one']);
    Route::patch('attempts/{id}', [\App\Http\Controllers\Portal\AttemptController::class, 'update']);
    Route::delete('attempts/{id}', [\App\Http\Controllers\Portal\AttemptController::class, 'destroy']);
});

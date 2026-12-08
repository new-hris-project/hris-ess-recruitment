<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    // return view('welcome');
	return 'Hellow World';
});

// Approve / Reject links in approval request emails (docs/superpowers/specs/2026-11-03-approval-request-email-design.md).
Route::middleware('throttle:30,1')->group(function () {
	Route::get('/approval/{token}', [\App\Http\Controllers\ApprovalLinkController::class, 'show'])->where('token', '[A-Za-z0-9]{40,64}');
	Route::post('/approval/{token}', [\App\Http\Controllers\ApprovalLinkController::class, 'reject'])->where('token', '[A-Za-z0-9]{40,64}');
});

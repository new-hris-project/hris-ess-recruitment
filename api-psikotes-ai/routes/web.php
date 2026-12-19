<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // teks biasa: halaman bawaan Laravel memuat font dari luar
    return response('API Psikotes', 200, ['Content-Type' => 'text/plain']);
});

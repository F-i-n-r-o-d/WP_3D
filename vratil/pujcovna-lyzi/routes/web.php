<?php

use Illuminate\Support\Facades\Route;

Route::get('/lyze', [\App\Http\Controllers\SkiController::class, 'index']);
require __DIR__.'/auth.php';
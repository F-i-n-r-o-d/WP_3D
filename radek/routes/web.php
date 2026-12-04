<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingRunController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // Limit defined in AppServiceProvider, so a password cannot be guessed quickly.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/runs/{run}', [TrainingRunController::class, 'show'])->name('runs.show');
    Route::post('/runs/{run}/train', [TrainingController::class, 'train'])->name('runs.train');
    Route::get('/runs/{run}/generations/{number}/replay', [TrainingController::class, 'replay'])
        ->whereNumber('number')
        ->name('runs.replay');
});

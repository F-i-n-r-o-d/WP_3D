<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingRunController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // Limit defined in AppServiceProvider, so a password cannot be guessed quickly.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/tracks', [TrackController::class, 'index'])->name('tracks.index');
    Route::get('/tracks/{track}', [TrackController::class, 'show'])->name('tracks.show');
    Route::get('/runs/create', [TrainingRunController::class, 'create'])->name('runs.create');
    Route::post('/runs', [TrainingRunController::class, 'store'])->name('runs.store');
    Route::get('/runs/{run}', [TrainingRunController::class, 'show'])->name('runs.show');
    Route::post('/runs/{run}/train', [TrainingController::class, 'train'])->name('runs.train');
    Route::get('/runs/{run}/generations/{number}/replay', [TrainingController::class, 'replay'])
        ->whereNumber('number')
        ->name('runs.replay');
});

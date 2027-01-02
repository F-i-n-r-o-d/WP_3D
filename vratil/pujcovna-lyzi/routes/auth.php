<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminSkiController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/prihlaseni', 'auth.form', ['register' => false])->name('login');
    Route::post('/prihlaseni', [AuthController::class, 'login'])
        ->middleware('throttle:10,1');

    Route::view('/registrace', 'auth.form', ['register' => true])->name('register');
    Route::post('/registrace', [AuthController::class, 'register'])
        ->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::view('/ucet', 'auth.account')->name('dashboard');
    Route::post('/odhlaseni', [AuthController::class, 'logout'])->name('logout');

    Route::prefix('sprava')->name('admin.')->middleware('can:manage-skis')->group(function () {
        Route::get('/', [AdminSkiController::class, 'index'])->name('index');
        Route::post('/lyze', [AdminSkiController::class, 'store'])->name('skis.store');
        Route::get('/lyze/{ski}/upravit', [AdminSkiController::class, 'edit'])->name('skis.edit');
        Route::put('/lyze/{ski}', [AdminSkiController::class, 'update'])->name('skis.update');
        Route::patch('/lyze/{ski}/stav', [AdminSkiController::class, 'setAvailability'])->name('skis.availability');
    });
});

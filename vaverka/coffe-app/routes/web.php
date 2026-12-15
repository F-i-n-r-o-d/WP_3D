<?php

use App\Http\Controllers\BaristaAuthController;
use App\Http\Controllers\CustomerOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CustomerOrderController::class, 'create'])
    ->name('orders.create');

Route::post('/orders', [CustomerOrderController::class, 'store'])
    ->name('orders.store');

Route::get('/orders/{publicId}/confirmation', [CustomerOrderController::class, 'confirmation'])
    ->name('orders.confirmation');

Route::get('/orders/{publicId}/status', [CustomerOrderController::class, 'status'])
    ->name('orders.status');

Route::get('/barista/login', [BaristaAuthController::class, 'create'])
    ->middleware('guest')
    ->name('login');
Route::post('/barista/login', [BaristaAuthController::class, 'store'])
    ->middleware('guest')
    ->name('barista.login.store');
Route::post('/barista/logout', [BaristaAuthController::class, 'destroy'])
    ->middleware('auth')
    ->name('barista.logout');

Route::middleware(['auth', 'can:access-barista'])->prefix('barista')->group(function () {
    Route::view('/', 'barista.home')->name('barista.home');
});

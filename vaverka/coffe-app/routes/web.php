<?php

use App\Http\Controllers\BaristaAuthController;
use App\Http\Controllers\BaristaOrderController;
use App\Http\Controllers\BaristaProductController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\CustomerOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CustomerOrderController::class, 'create'])
    ->name('orders.create');

Route::middleware(['auth', 'can:access-customer'])->group(function () {
    Route::get('/orders', [CustomerOrderController::class, 'index'])->name('orders.index');
    Route::post('/orders', [CustomerOrderController::class, 'store'])->name('orders.store');
    Route::get('/orders/{publicId}/confirmation', [CustomerOrderController::class, 'confirmation'])->name('orders.confirmation');
    Route::get('/orders/{publicId}/status', [CustomerOrderController::class, 'status'])->name('orders.status');
    Route::post('/customer/logout', [CustomerAuthController::class, 'logout'])->name('customer.logout');
});

Route::middleware('guest')->group(function () {
    Route::get('/customer/register', [CustomerAuthController::class, 'create'])->name('customer.register');
    Route::post('/customer/register', [CustomerAuthController::class, 'store'])->name('customer.register.store');
});
Route::get('/customer/login', [CustomerAuthController::class, 'loginForm'])->name('customer.login');
Route::post('/customer/login', [CustomerAuthController::class, 'login'])->name('customer.login.store');

Route::get('/barista/login', [BaristaAuthController::class, 'create'])
    ->name('barista.login');
Route::post('/barista/login', [BaristaAuthController::class, 'store'])
    ->name('barista.login.store');
Route::post('/barista/logout', [BaristaAuthController::class, 'destroy'])
    ->middleware('auth')
    ->name('barista.logout');

Route::middleware(['auth', 'can:access-barista'])->prefix('barista')->group(function () {
    Route::view('/', 'barista.home')->name('barista.home');
    Route::get('/orders', [BaristaOrderController::class, 'index'])->name('barista.orders.index');
    Route::resource('products', BaristaProductController::class)->except(['show'])->names('barista.products');
});

<?php

use App\Http\Controllers\CustomerOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CustomerOrderController::class, 'create'])->name('orders.create');
Route::post('/orders', [CustomerOrderController::class, 'store'])->name('orders.store');
Route::get('/orders/{publicId}/confirmation', [CustomerOrderController::class, 'confirmation'])->name('orders.confirmation');
Route::get('/orders/{publicId}/status', [CustomerOrderController::class, 'status'])->name('orders.status');

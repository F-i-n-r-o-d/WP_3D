<?php

use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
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

    Route::get('/sprava', function (Request $request) {
        abort_unless($request->user()->role === 'admin', 403);

        return view('auth.admin');
    })->name('admin.index');
});

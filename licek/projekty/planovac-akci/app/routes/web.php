<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\ChainController;
use App\Http\Controllers\CheckinController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Veřejné: seznam a detail akcí
Route::get('/', [EventController::class, 'index'])->name('events.index');

// Po přihlášení Breeze přesměruje na „dashboard“ – u nás je to seznam akcí.
Route::redirect('/dashboard', '/')->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');

    Route::post('/events/{event}/registration', [RegistrationController::class, 'store'])->name('registrations.store');
    Route::delete('/events/{event}/registration', [RegistrationController::class, 'destroy'])->name('registrations.destroy');

    Route::post('/events/{event}/checkin', [CheckinController::class, 'store'])->middleware('throttle:10,1')->name('checkin.store');

    Route::get('/my/events', [EventController::class, 'mine'])->name('events.mine');
    Route::get('/my/registrations', [RegistrationController::class, 'mine'])->name('registrations.mine');

    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    });
});

Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');

Route::view('/about', 'about')->name('about');

// Veřejný průzkumník řetězce (ověření je omezené proti zahlcení)
Route::get('/chain', [ChainController::class, 'index'])->name('chain.index');
Route::post('/chain/verify', [ChainController::class, 'verify'])->middleware('throttle:20,1')->name('chain.verify');

require __DIR__.'/auth.php';

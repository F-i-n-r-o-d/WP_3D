<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WorkoutLogController;
use App\Http\Controllers\WorkoutPlanController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('plans.index'));

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', fn () => redirect()->route('plans.index'))->name('dashboard');

    Route::resource('plans', WorkoutPlanController::class)->except(['create', 'edit']);
    Route::post('/plans/{plan}/logs', [WorkoutLogController::class, 'store'])->name('logs.store');
    Route::delete('/logs/{log}', [WorkoutLogController::class, 'destroy'])->name('logs.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

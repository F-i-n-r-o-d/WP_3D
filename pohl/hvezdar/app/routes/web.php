<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SpotController;
use App\Models\Spot;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $spots = Spot::query()
        ->where('is_verified', true)
        ->when(Auth::check(), function ($query) {
            $query->orWhere('user_id', Auth::id());
        })
        ->get();

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'spots' => $spots,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {

    Route::middleware('auth')->group(function () {
    Route::get('/spots/elevation', [SpotController::class, 'elevation'])->name('spots.elevation');
    Route::post('/spots', [SpotController::class, 'store'])->name('spots.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});
});

require __DIR__.'/auth.php';
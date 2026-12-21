<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RaceController;
use App\Http\Controllers\RaceLapController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingRunController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Public explanation of the project for the school defense; no account needed.
Route::view('/jak-to-funguje', 'study')->name('study');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // Limit defined in AppServiceProvider, so a password cannot be guessed quickly.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/kampan', [CampaignController::class, 'page'])->name('campaign.page');
    Route::post('/kampan', [CampaignController::class, 'store'])->middleware('throttle:10,1')->name('campaign.store');
    Route::get('/kampan/{campaign}', [CampaignController::class, 'show'])->name('campaign.show');
    Route::get('/kampan/{campaign}/generace/{number}', [CampaignController::class, 'replay'])
        ->whereNumber('number')
        ->name('campaign.replay');
    Route::get('/kampan/{campaign}/test/{track}', [CampaignController::class, 'exam'])->whereNumber('track')->name('campaign.exam');
    Route::post('/kampan/{campaign}/mozek', [CampaignController::class, 'saveBrain'])->middleware('throttle:10,1')->name('campaign.brain.save');
    Route::delete('/mozky/{brain}', [CampaignController::class, 'deleteBrain'])->name('campaign.brain.delete');
    Route::get('/tracks/create', [TrackController::class, 'create'])->name('tracks.create');
    Route::post('/tracks', [TrackController::class, 'store'])->name('tracks.store');
    Route::get('/tracks/{track}/edit', [TrackController::class, 'edit'])->name('tracks.edit');
    Route::put('/tracks/{track}', [TrackController::class, 'update'])->name('tracks.update');
    Route::delete('/tracks/{track}', [TrackController::class, 'destroy'])->name('tracks.destroy');
    Route::get('/runs/create', [TrainingRunController::class, 'create'])->name('runs.create');
    Route::post('/runs', [TrainingRunController::class, 'store'])->name('runs.store');
    Route::get('/runs', [TrainingRunController::class, 'index'])->name('runs.index');
    Route::patch('/runs/{run}', [TrainingRunController::class, 'update'])->name('runs.update');
    Route::delete('/runs/{run}', [TrainingRunController::class, 'destroy'])->name('runs.destroy');
    Route::get('/runs/{run}', [TrainingRunController::class, 'show'])->name('runs.show');
    Route::get('/runs/{run}/race', RaceController::class)->name('runs.race');
    Route::post('/runs/{run}/laps', [RaceLapController::class, 'store'])->middleware('throttle:30,1')->name('runs.laps.store');
    Route::post('/runs/{run}/train', [TrainingController::class, 'train'])->name('runs.train');
    Route::get('/runs/{run}/progress', [TrainingController::class, 'progress'])->name('runs.progress');
    Route::post('/runs/{run}/stop', [TrainingController::class, 'stop'])->name('runs.stop');
    Route::get('/runs/{run}/chase', [TrainingController::class, 'chase'])->name('runs.chase');
    Route::get('/runs/{run}/generations/{number}/replay', [TrainingController::class, 'replay'])
        ->whereNumber('number')
        ->name('runs.replay');
    Route::get('/runs/{run}/generations/{number}/swarm', [TrainingController::class, 'swarm'])
        ->whereNumber('number')
        ->name('runs.swarm');
    Route::get('/runs/{run}/generations/{number}/cars/{car}/lineage', [TrainingController::class, 'lineage'])
        ->whereNumber(['number', 'car'])
        ->name('runs.lineage');
    Route::get('/runs/{run}/generations/{number}/cars/{car}/ancestry', [TrainingController::class, 'ancestry'])
        ->whereNumber(['number', 'car'])
        ->name('runs.ancestry');
});

Route::get('/tracks', [TrackController::class, 'index'])->name('tracks.index');
Route::get('/tracks/{track}', [TrackController::class, 'show'])->name('tracks.show');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:administer'])->group(function () {
    Route::get('/users', [AdminController::class, 'users'])->name('users');
    Route::patch('/users/{user}', [AdminController::class, 'updateRole'])->whereNumber('user')->name('users.role');
    Route::delete('/users/{user}', [AdminController::class, 'deleteUser'])->whereNumber('user')->name('users.delete');
    Route::get('/tracks', [AdminController::class, 'tracks'])->name('tracks');
    Route::delete('/tracks/{track}', [AdminController::class, 'deleteTrack'])->whereNumber('track')->name('tracks.delete');
    Route::get('/runs', [AdminController::class, 'runs'])->name('runs');
    Route::delete('/runs/{run}', [AdminController::class, 'deleteRun'])->whereNumber('run')->name('runs.delete');
});

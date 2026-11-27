<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ResearchController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('pages.home');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/businesses/create', [BusinessController::class, 'create'])->name('businesses.create');
    Route::post('/businesses', [BusinessController::class, 'store'])->name('businesses.store');
    Route::get('/businesses/{business}', [BusinessController::class, 'show'])->name('businesses.show');

    Route::get('/businesses/{business}/research', [ResearchController::class, 'show'])->name('businesses.research.show');
    Route::post('/businesses/{business}/research', [ResearchController::class, 'start'])
        ->middleware('throttle:20,1')
        ->name('businesses.research.start');
    Route::post('/businesses/{business}/sources/manual', [ResearchController::class, 'addManualSource'])
        ->middleware('throttle:20,1')
        ->name('businesses.sources.manual');
    Route::post('/businesses/{business}/sources/{source}/process', [ResearchController::class, 'processSource'])
        ->middleware('throttle:30,1')
        ->name('businesses.sources.process');
    Route::post('/businesses/{business}/sources/{source}/retry', [ResearchController::class, 'retrySource'])
        ->middleware('throttle:30,1')
        ->name('businesses.sources.retry');
});

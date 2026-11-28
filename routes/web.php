<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FactController;
use App\Http\Controllers\PublicWebsiteController;
use App\Http\Controllers\ResearchController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteEditorController;
use App\Http\Controllers\WebsitePublishingController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('pages.home');
})->name('home');

Route::get('/sites/{slug}', [PublicWebsiteController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('sites.show');
Route::get('/sites/{slug}/images/{token}', [PublicWebsiteController::class, 'image'])
    ->where('slug', '[a-z0-9-]+')
    ->where('token', '[a-f0-9]{32}')
    ->name('sites.images.show');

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
        ->middleware('throttle:20,1,research')
        ->name('businesses.research.start');
    Route::post('/businesses/{business}/sources/manual', [ResearchController::class, 'addManualSource'])
        ->middleware('throttle:20,1,research')
        ->name('businesses.sources.manual');
    Route::post('/businesses/{business}/sources/{source}/process', [ResearchController::class, 'processSource'])
        ->middleware('throttle:30,1,sources')
        ->name('businesses.sources.process');
    Route::post('/businesses/{business}/sources/{source}/retry', [ResearchController::class, 'retrySource'])
        ->middleware('throttle:30,1,sources')
        ->name('businesses.sources.retry');

    Route::get('/businesses/{business}/identity', [FactController::class, 'showIdentity'])->name('businesses.identity.show');
    Route::post('/businesses/{business}/identity', [FactController::class, 'confirmIdentity'])
        ->middleware('throttle:30,1,identity')
        ->name('businesses.identity.confirm');

    Route::get('/businesses/{business}/facts', [FactController::class, 'show'])->name('businesses.facts.show');
    Route::post('/businesses/{business}/facts/extract', [FactController::class, 'extract'])
        ->middleware('throttle:20,1,facts-extract')
        ->name('businesses.facts.extract');
    Route::post('/businesses/{business}/facts/manual', [FactController::class, 'addManualFact'])
        ->middleware('throttle:60,1,facts-review')
        ->name('businesses.facts.manual');
    Route::post('/businesses/{business}/facts/finalize', [FactController::class, 'finalize'])
        ->middleware('throttle:60,1,facts-review')
        ->name('businesses.facts.finalize');
    Route::post('/businesses/{business}/facts/{fact}/confirm', [FactController::class, 'confirmFact'])
        ->middleware('throttle:60,1,facts-review')
        ->name('businesses.facts.confirm');
    Route::post('/businesses/{business}/facts/{fact}/reject', [FactController::class, 'rejectFact'])
        ->middleware('throttle:60,1,facts-review')
        ->name('businesses.facts.reject');

    Route::get('/businesses/{business}/website/generate', [WebsiteController::class, 'showGenerationForm'])
        ->name('businesses.website.create');
    Route::post('/businesses/{business}/website/generate', [WebsiteController::class, 'generate'])
        ->middleware('throttle:10,1,website-generate')
        ->name('businesses.website.generate');

    Route::get('/websites/{website}/preview', [WebsiteController::class, 'preview'])
        ->name('websites.preview');
    Route::get('/websites/{website}/images/{source}', [WebsiteController::class, 'previewImage'])
        ->name('websites.images.show');

    Route::get('/websites/{website}/edit', [WebsiteEditorController::class, 'edit'])
        ->name('websites.edit');
    Route::patch('/websites/{website}/theme', [WebsiteEditorController::class, 'updateTheme'])
        ->middleware('throttle:60,1,website-editor')
        ->name('websites.theme.update');
    Route::post('/websites/{website}/sections', [WebsiteEditorController::class, 'addSection'])
        ->middleware('throttle:60,1,website-editor')
        ->name('websites.sections.store');
    Route::patch('/websites/{website}/sections/{section}', [WebsiteEditorController::class, 'updateSection'])
        ->middleware('throttle:60,1,website-editor')
        ->name('websites.sections.update');
    Route::patch('/websites/{website}/sections/{section}/visibility', [WebsiteEditorController::class, 'toggleVisibility'])
        ->middleware('throttle:60,1,website-editor')
        ->name('websites.sections.visibility');
    Route::post('/websites/{website}/sections/{section}/move', [WebsiteEditorController::class, 'moveSection'])
        ->middleware('throttle:60,1,website-editor')
        ->name('websites.sections.move');
    Route::post('/websites/{website}/sections/{section}/regenerate', [WebsiteEditorController::class, 'regenerateSection'])
        ->middleware('throttle:15,1,website-regenerate')
        ->name('websites.sections.regenerate');
    Route::post('/websites/{website}/synchronize', [WebsiteEditorController::class, 'synchronize'])
        ->middleware('throttle:15,1,website-sync')
        ->name('websites.synchronize');
    Route::post('/websites/{website}/publish', [WebsitePublishingController::class, 'publish'])
        ->middleware('throttle:15,1,website-publish')
        ->name('websites.publish');
    Route::post('/websites/{website}/unpublish', [WebsitePublishingController::class, 'unpublish'])
        ->middleware('throttle:15,1,website-publish')
        ->name('websites.unpublish');
});

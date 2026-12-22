<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

$pages = function () {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('/projects', [SiteController::class, 'projects'])->name('projects');
    Route::get('/projects/category/{category}', [SiteController::class, 'category'])->name('projects.category');
    Route::get('/projects/{project}', [SiteController::class, 'project'])->name('projects.show');
    Route::get('/services', [SiteController::class, 'services'])->name('services');
    Route::get('/services/{service}', [SiteController::class, 'service'])->name('services.show');
    Route::get('/clients', [SiteController::class, 'clients'])->name('clients');
    Route::get('/about', [SiteController::class, 'about'])->name('about');
    Route::get('/contact', [SiteController::class, 'contact'])->name('contact');
    Route::get('/privacy', [SiteController::class, 'privacy'])->name('privacy');
    Route::post('/contact', [EnquiryController::class, 'store'])->name('contact.store');
};

Route::name('en.')->middleware('locale:en')->group($pages);
Route::prefix('ar')->name('ar.')->middleware('locale:ar')->group($pages);

Route::get('/documents/{slot}', DocumentController::class)->name('documents.show');
Route::post('/api/hit', AnalyticsController::class)->middleware('throttle:60,1')->name('analytics.hit');

Route::get('/preview/{token}', [PreviewController::class, 'enter'])->middleware('throttle:20,1')->name('preview.enter');
Route::post('/preview/exit', [PreviewController::class, 'exit'])->name('preview.exit');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

Route::get('/health/ready', HealthController::class)->middleware('throttle:60,1')->name('health.ready')
    ->withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);

// Photos are normally served straight from disk through public/media. This route answers when the host forbids symlinks.
Route::get('/media/{path}', MediaController::class)->where('path', '[a-f0-9]{32}/[0-9]{1,5}\.webp')
    ->withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);

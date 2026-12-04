<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\BrandImageController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderAttachmentController;
use App\Http\Controllers\PrintStudioController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StorefrontSessionController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Shared storefront content contains no session, CSRF token or personalised data.
Route::withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
])->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/catalog/cards', HomeController::class)->name('catalog.cards');
    Route::get('/order-files/{attachment}', [OrderAttachmentController::class, 'publicFile'])->whereUuid('attachment')->name('order-files.public');
    Route::get('/brand/logo.webp', [BrandImageController::class, 'logo'])->name('brand.logo');
    Route::get('/brand/preview.jpg', [BrandImageController::class, 'preview'])->name('brand.preview');
    Route::get('/brand/{variant}.png', BrandImageController::class)->whereIn('variant', ['preview', 'favicon'])->name('brand.image');
});
Route::get('/storefront/session', StorefrontSessionController::class)->middleware('throttle:60,1')->name('storefront.session');
Route::post('/track', AnalyticsController::class)->middleware('throttle:120,1')->name('track');

Route::get('/dashboard', function () {
    return redirect()->route('admin.dashboard');
})->middleware(['auth', 'active'])->name('dashboard');

Route::middleware(['auth', 'active', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('dashboard');
    Route::get('analytics/campaigns.csv', [AdminController::class, 'exportCampaigns'])->name('analytics.campaigns.export');
    Route::post('orders/{id}/restore', [CustomerOrderController::class, 'restore'])->whereNumber('id')->name('orders.restore');
    Route::resource('orders', CustomerOrderController::class);
    Route::post('orders/{order}/print-share', [OrderAttachmentController::class, 'sharePrintFiles'])->name('orders.print-share');
    Route::prefix('orders/{order}/files')->name('orders.files.')->group(function () {
        Route::get('{attachment}/preview', [OrderAttachmentController::class, 'preview'])->name('preview');
        Route::get('{attachment}/download', [OrderAttachmentController::class, 'download'])->name('download');
        Route::patch('{attachment}/visibility', [OrderAttachmentController::class, 'visibility'])->name('visibility');
        Route::delete('{attachment}', [OrderAttachmentController::class, 'archive'])->name('archive');
        Route::post('{id}/restore', [OrderAttachmentController::class, 'restore'])->whereUuid('id')->name('restore');
    });

    // Designs
    Route::get('designs/order', [DesignController::class, 'order'])->name('designs.order');
    Route::put('designs/order', [DesignController::class, 'updateOrder'])->name('designs.order.update');
    Route::resource('designs', DesignController::class);

    Route::prefix('print-studio')->name('print-studio.')->group(function () {
        Route::get('/', [PrintStudioController::class, 'index'])->name('index');
        Route::get('/create', [PrintStudioController::class, 'create'])->name('create');
        Route::post('/assets', [PrintStudioController::class, 'upload'])->middleware('throttle:30,1')->name('assets.store');
        Route::get('/assets/{asset}', [PrintStudioController::class, 'asset'])->name('assets.show');
        Route::post('/projects', [PrintStudioController::class, 'store'])->name('store');
        Route::get('/projects/{project}/edit', [PrintStudioController::class, 'edit'])->name('edit');
        Route::put('/projects/{project}', [PrintStudioController::class, 'update'])->name('update');
        Route::post('/projects/{project}/duplicate', [PrintStudioController::class, 'duplicate'])->name('duplicate');
    });

    // Messages
    Route::get('messages', [ContactMessageController::class, 'index'])->name('messages.index');
    Route::get('messages/{message}', [ContactMessageController::class, 'show'])->name('messages.show');
    Route::delete('messages/{message}', [ContactMessageController::class, 'destroy'])->name('messages.destroy');

    // Settings
    Route::get('settings', [SettingController::class, 'index'])->name('settings');
    Route::match(['post', 'put', 'patch'], 'settings', [SettingController::class, 'update'])->name('settings.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

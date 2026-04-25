<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlogPostController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\StoreSettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — ElectroHome
|--------------------------------------------------------------------------
*/

// ── Auth publique ──────────────────────────────────────────────────────────
Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/blog/posts', [BlogPostController::class, 'index'])->name('blog.index');
Route::get('/blog/posts/{post}', [BlogPostController::class, 'show'])->name('blog.show');
Route::get('/products/{product}/reviews', [ReviewController::class, 'productReviews'])->name('products.reviews');
Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
Route::get('/settings/store', [StoreSettingController::class, 'show'])->name('settings.store');
Route::get('/checkout/options', [CheckoutController::class, 'options'])->name('checkout.options');
Route::post('/checkout/preview', [CheckoutController::class, 'preview'])->name('checkout.preview');

Route::prefix('auth')->name('auth.')->group(function () {

    Route::post('/register', RegisterController::class)->name('register');
    Route::post('/login', LoginController::class)->name('login');
    Route::post('/password/forgot', [PasswordResetController::class, 'sendLink'])->name('password.forgot');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])->name('password.reset');

    // Routes protégées
    Route::middleware(['auth:sanctum', 'not_blocked'])->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::put('/me', [MeController::class, 'update'])->name('me.update');
        Route::put('/me/password', [MeController::class, 'updatePassword'])->name('me.update-password');
        Route::post('/logout', LogoutController::class)->name('logout');
    });
});

// ── Routes authentifiées (clients) ────────────────────────────────────────
Route::middleware(['auth:sanctum', 'not_blocked'])->group(function () {

    Route::get('/checkout/addresses', [CheckoutController::class, 'addresses'])->name('checkout.addresses');

    // Commandes client
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/',          [OrderController::class, 'index'])->name('index');
        Route::post('/',         [OrderController::class, 'store'])->name('store');
        Route::get('/{order}',   [OrderController::class, 'show'])->name('show');
        Route::delete('/{order}',[OrderController::class, 'cancel'])->name('cancel');
    });

    // Retours client
    Route::prefix('returns')->name('returns.')->group(function () {
        Route::get('/reasons', [ReturnController::class, 'reasons'])->name('reasons');
        Route::get('/',        [ReturnController::class, 'index'])->name('index');
        Route::post('/',       [ReturnController::class, 'store'])->name('store');
        Route::get('/{return}',[ReturnController::class, 'show'])->name('show');
    });

    // Avis clients
    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/my', [ReviewController::class, 'myReviews'])->name('my');
        Route::post('/', [ReviewController::class, 'store'])->name('store');
        Route::patch('/{review}', [ReviewController::class, 'update'])
            ->whereNumber('review')
            ->name('update');
        Route::delete('/{review}', [ReviewController::class, 'destroy'])
            ->whereNumber('review')
            ->name('destroy');
        Route::post('/{review}/helpful', [ReviewController::class, 'markHelpful'])
            ->whereNumber('review')
            ->name('helpful');
        Route::post('/{review}/report', [ReviewController::class, 'report'])
            ->whereNumber('review')
            ->name('report');
    });

});

// ── Admin ─────────────────────────────────────────────────────────────────
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth:sanctum', 'admin'])
    ->group(function () {

    // Références (marques + catégories pour selects)
    Route::get('/references', [\App\Http\Controllers\Admin\ReferenceController::class, 'index'])
        ->name('references.index');

    // Notifications admin (temps reel via polling)
    Route::get('/notifications', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::patch('/notifications/read-all', [\App\Http\Controllers\Admin\NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [\App\Http\Controllers\Admin\NotificationController::class, 'markRead'])
        ->whereNumber('notification')
        ->name('notifications.read');
    Route::delete('/notifications', [\App\Http\Controllers\Admin\NotificationController::class, 'destroyAll'])
        ->name('notifications.destroy-all');
    Route::delete('/notifications/{notification}', [\App\Http\Controllers\Admin\NotificationController::class, 'destroy'])
        ->whereNumber('notification')
        ->name('notifications.destroy');

    // Dashboard et analytics
    Route::get('/dashboard', [\App\Http\Controllers\Admin\AnalyticsController::class, 'dashboard'])
        ->name('dashboard');
    Route::get('/analytics/export/pdf', [\App\Http\Controllers\Admin\AnalyticsController::class, 'exportPdf'])
        ->name('analytics.export-pdf');
    Route::get('/analytics', [\App\Http\Controllers\Admin\AnalyticsController::class, 'index'])
        ->name('analytics');

    // Parametres boutique
    Route::get('/settings/store', [\App\Http\Controllers\Admin\StoreSettingController::class, 'show'])
        ->name('settings.store');
    Route::put('/settings/store', [\App\Http\Controllers\Admin\StoreSettingController::class, 'update'])
        ->name('settings.update');

    // Produits
    Route::apiResource('products', \App\Http\Controllers\Admin\ProductController::class);

    // Blog admin
    Route::apiResource('blog/posts', \App\Http\Controllers\Admin\BlogPostController::class)
        ->parameters(['posts' => 'blogPost']);

    // Inventaire
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\InventoryController::class, 'index'])
            ->name('index');
        Route::get('/stats', [\App\Http\Controllers\Admin\InventoryController::class, 'stats'])
            ->name('stats');
        Route::get('/export', [\App\Http\Controllers\Admin\InventoryController::class, 'export'])
            ->name('export');
    });

    // Catégories
    Route::patch('categories/{category}/toggle', [\App\Http\Controllers\Admin\CategoryController::class, 'toggleStatus'])
        ->name('categories.toggle');
    Route::apiResource('categories', \App\Http\Controllers\Admin\CategoryController::class);

    // Marques
    Route::apiResource('brands', \App\Http\Controllers\Admin\BrandController::class);

    // Commandes admin ──────────────────────────────────────────────────────
    Route::prefix('orders')->name('orders.')->group(function () {

        // Statistiques (avant la route show pour éviter conflict de route)
        Route::get('/stats',  [\App\Http\Controllers\Admin\OrderController::class, 'stats'])
            ->name('stats');

        // Export CSV
        Route::get('/export', [\App\Http\Controllers\Admin\OrderController::class, 'export'])
            ->name('export');

        // CRUD
        Route::get('/',             [\App\Http\Controllers\Admin\OrderController::class, 'index'])->name('index');
        Route::get('/{order}',      [\App\Http\Controllers\Admin\OrderController::class, 'show'])->name('show');

        // Changement de statut
        Route::patch('/{order}/status', [\App\Http\Controllers\Admin\OrderController::class, 'updateStatus'])
            ->name('update-status');

        // Notes internes
        Route::patch('/{order}/notes', [\App\Http\Controllers\Admin\OrderController::class, 'updateNotes'])
            ->name('update-notes');
    });

    // Clients admin
    Route::prefix('clients')->name('clients.')->group(function () {
        Route::get('/stats', [\App\Http\Controllers\Admin\ClientController::class, 'stats'])
            ->name('stats');
        Route::get('/export', [\App\Http\Controllers\Admin\ClientController::class, 'export'])
            ->name('export');
        Route::get('/', [\App\Http\Controllers\Admin\ClientController::class, 'index'])
            ->name('index');
        Route::get('/{client}', [\App\Http\Controllers\Admin\ClientController::class, 'show'])
            ->whereNumber('client')
            ->name('show');
        Route::patch('/{client}/status', [\App\Http\Controllers\Admin\ClientController::class, 'updateStatus'])
            ->whereNumber('client')
            ->name('update-status');
    });

    // Retours admin
    Route::prefix('returns')->name('returns.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\ReturnController::class, 'index'])->name('index');
        Route::get('/{return}', [\App\Http\Controllers\Admin\ReturnController::class, 'show'])->name('show');
        Route::patch('/{return}/status', [\App\Http\Controllers\Admin\ReturnController::class, 'updateStatus'])
            ->name('update-status');
        Route::patch('/{return}/notes', [\App\Http\Controllers\Admin\ReturnController::class, 'updateNotes'])
            ->name('update-notes');
    });

    // Avis admin
    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\ReviewController::class, 'index'])->name('index');
        Route::get('/stats', [\App\Http\Controllers\Admin\ReviewController::class, 'stats'])->name('stats');
        Route::patch('/bulk-status', [\App\Http\Controllers\Admin\ReviewController::class, 'bulkUpdateStatus'])
            ->name('bulk-update-status');
        Route::get('/{review}', [\App\Http\Controllers\Admin\ReviewController::class, 'show'])
            ->whereNumber('review')
            ->name('show');
        Route::patch('/{review}/status', [\App\Http\Controllers\Admin\ReviewController::class, 'updateStatus'])
            ->whereNumber('review')
            ->name('update-status');
        Route::patch('/{review}/notes', [\App\Http\Controllers\Admin\ReviewController::class, 'updateNotes'])
            ->whereNumber('review')
            ->name('update-notes');
    });

    // Wilayas (tarifs livraison par wilaya)
    Route::apiResource('wilayas', \App\Http\Controllers\Admin\WilayaController::class);

    // Tarifs de livraison par poids
    Route::apiResource('weight-pricings', \App\Http\Controllers\Admin\WeightPricingController::class);

});

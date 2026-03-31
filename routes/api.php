<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — ElectroHome
|--------------------------------------------------------------------------
*/

// ── Auth publique ──────────────────────────────────────────────────────────
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
Route::get('/checkout/options', [CheckoutController::class, 'options'])->name('checkout.options');
Route::post('/checkout/preview', [CheckoutController::class, 'preview'])->name('checkout.preview');

Route::prefix('auth')->name('auth.')->group(function () {

    Route::post('/register', RegisterController::class)->name('register');
    Route::post('/login', LoginController::class)->name('login');
    Route::post('/password/forgot', [PasswordResetController::class, 'sendLink'])->name('password.forgot');
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])->name('password.reset');

    // Routes protégées
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::post('/logout', LogoutController::class)->name('logout');
    });
});

// ── Routes authentifiées (clients) ────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    Route::get('/checkout/addresses', [CheckoutController::class, 'addresses'])->name('checkout.addresses');

    // Commandes client
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/',          [OrderController::class, 'index'])->name('index');
        Route::post('/',         [OrderController::class, 'store'])->name('store');
        Route::get('/{order}',   [OrderController::class, 'show'])->name('show');
        Route::delete('/{order}',[OrderController::class, 'cancel'])->name('cancel');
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

    // Produits
    Route::apiResource('products', \App\Http\Controllers\Admin\ProductController::class);

    // Catégories
    Route::patch('categories/{category}/toggle', [\App\Http\Controllers\Admin\CategoryController::class, 'toggleStatus'])
        ->name('categories.toggle');
    Route::apiResource('categories', \App\Http\Controllers\Admin\CategoryController::class);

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

});

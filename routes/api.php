<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\MeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — ElectroHome Auth
|--------------------------------------------------------------------------
|
| Routes d'authentification sécurisées avec rate limiting.
|
| Publiques    : register, login, forgot-password, reset-password
| Protégées    : logout, me (→ middleware auth:sanctum)
|
*/

Route::prefix('auth')->name('auth.')->group(function () {

    // ── Routes publiques ───────────────────────────────────────────
    
    // POST /api/auth/register
    Route::post('/register', RegisterController::class)
        ->name('register');

    // POST /api/auth/login
    Route::post('/login', LoginController::class)
        ->name('login');

    // POST /api/auth/password/forgot
    Route::post('/password/forgot', [PasswordResetController::class, 'sendLink'])
        ->name('password.forgot');

    // POST /api/auth/password/reset
    Route::post('/password/reset', [PasswordResetController::class, 'reset'])
        ->name('password.reset');

    // ── Routes protégées (Bearer token Sanctum requis) ────────────
    Route::middleware('auth:sanctum')->group(function () {

        // GET /api/auth/me
        Route::get('/me', MeController::class)
            ->name('me');

        // POST /api/auth/logout
        Route::post('/logout', LogoutController::class)
            ->name('logout');

    });

});

/*
|--------------------------------------------------------------------------
| API Routes — Admin
|--------------------------------------------------------------------------
|
| Routes réservées à l'administration.
|
*/
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'admin'])->group(function () {
    
    // GET /api/admin/references (Marques & Catégories pour les selects)
    Route::get('/references', [\App\Http\Controllers\Admin\ReferenceController::class, 'index'])
        ->name('references.index');

    // CRUD Produits
    Route::apiResource('products', \App\Http\Controllers\Admin\ProductController::class);

    Route::patch('categories/{category}/toggle', [\App\Http\Controllers\Admin\CategoryController::class, 'toggleStatus'])
        ->name('categories.toggle');
    Route::apiResource('categories', \App\Http\Controllers\Admin\CategoryController::class);

});

<?php

namespace App\Providers;

use App\Services\Auth\AuthService;
use App\Services\Auth\Contracts\AuthServiceInterface;
use App\Services\Auth\Contracts\TokenServiceInterface;
use App\Services\Auth\SanctumTokenService;
use Illuminate\Support\ServiceProvider;

/**
 * AuthServiceProvider — Injection de dépendances pour l'authentification
 *
 * Principe SOLID — D (Dependency Inversion) :
 *   On lie les interfaces à leurs implémentations concrètes ici.
 *   Pour passer à JWT : changer SanctumTokenService → JwtTokenService.
 *
 * Principe SOLID — O (Open/Closed) :
 *   Le reste du code n'a pas besoin de changer quand on change
 *   d'implémentation — on modifie uniquement ce Provider.
 */
class AuthServiceProvider extends ServiceProvider
{
    /**
     * Enregistrement des bindings de l'authentification.
     */
    public function register(): void
    {
        // TokenServiceInterface → SanctumTokenService
        // Pour passer à JWT : remplacer par JwtTokenService::class
        $this->app->bind(TokenServiceInterface::class, SanctumTokenService::class);

        // AuthServiceInterface → AuthService
        // AuthService reçoit automatiquement TokenServiceInterface via DI
        $this->app->bind(AuthServiceInterface::class, AuthService::class);
    }

    /**
     * Bootstrap des services (si nécessaire).
     */
    public function boot(): void
    {
        //
    }
}

<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Auth\Contracts\TokenServiceInterface;

/**
 * SanctumTokenService — Implémentation via Laravel Sanctum
 *
 * Principe SOLID — L (Liskov Substitution) :
 *   Cette classe peut être remplacée par JwtTokenService
 *   sans changer le comportement du reste du système.
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Cette classe gère UNIQUEMENT les tokens Sanctum.
 */
class SanctumTokenService implements TokenServiceInterface
{
    /**
     * {@inheritDoc}
     */
    public function createToken(User $user, string $tokenName = 'api-token'): string
    {
        return $user->createToken($tokenName)->plainTextToken;
    }

    /**
     * {@inheritDoc}
     *
     * Révoque le token utilisé pour la requête courante.
     */
    public function revokeCurrentToken(User $user): void
    {
        /** @var \Laravel\Sanctum\PersonalAccessToken|null $currentToken */
        $currentToken = $user->currentAccessToken();

        if ($currentToken) {
            $currentToken->delete();
        }
    }

    /**
     * {@inheritDoc}
     *
     * Utile pour "Déconnexion de tous les appareils".
     */
    public function revokeAllTokens(User $user): void
    {
        $user->tokens()->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function revokeOtherTokens(User $user): void
    {
        /** @var \Laravel\Sanctum\PersonalAccessToken|null $currentToken */
        $currentToken = $user->currentAccessToken();

        if (! $currentToken) {
            $this->revokeAllTokens($user);

            return;
        }

        $user->tokens()
            ->where('id', '!=', $currentToken->id)
            ->delete();
    }
}

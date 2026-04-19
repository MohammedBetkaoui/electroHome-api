<?php

namespace App\Services\Auth\Contracts;

use App\Models\User;

/**
 * Interface TokenServiceInterface
 *
 * Principe SOLID — I (Interface Segregation) :
 *   La gestion des tokens est une responsabilité séparée de l'auth.
 *   On peut changer Sanctum pour JWT en implémentant seulement cette interface.
 *
 * Principe SOLID — L (Liskov Substitution) :
 *   SanctumTokenService et tout autre implémentation doivent
 *   être substituables sans changer le comportement attendu.
 */
interface TokenServiceInterface
{
    /**
     * Crée et retourne un token d'accès API pour l'utilisateur.
     *
     * @param  User   $user
     * @param  string $tokenName  Nom descriptif du token (ex: "mobile-app")
     * @return string             Token en clair (à envoyer au client)
     */
    public function createToken(User $user, string $tokenName = 'api-token'): string;

    /**
     * Révoque le token d'accès courant de l'utilisateur.
     *
     * @param  User $user
     * @return void
     */
    public function revokeCurrentToken(User $user): void;

    /**
     * Révoque tous les tokens de l'utilisateur (déconnexion de tous les appareils).
     *
     * @param  User $user
     * @return void
     */
    public function revokeAllTokens(User $user): void;

    /**
     * Révoque tous les tokens sauf celui utilisé pour la requête courante.
     *
     * @param  User $user
     * @return void
     */
    public function revokeOtherTokens(User $user): void;
}

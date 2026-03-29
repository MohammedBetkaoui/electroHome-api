<?php

namespace App\Services\Auth\Contracts;

use App\Models\User;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;

/**
 * Interface AuthServiceInterface
 *
 * Principe SOLID — D (Dependency Inversion) :
 *   Les controllers dépendent de cette abstraction,
 *   jamais de la classe concrète AuthService.
 *
 * Principe SOLID — O (Open/Closed) :
 *   On peut ajouter OAuth sans modifier cette interface
 *   (on l'étend via une interface dédiée OAuthServiceInterface).
 */
interface AuthServiceInterface
{
    /**
     * Crée un nouvel utilisateur et retourne son token.
     *
     * @param  RegisterRequest $request
     * @return array{user: User, token: string}
     */
    public function register(RegisterRequest $request): array;

    /**
     * Authentifie un utilisateur et retourne son token.
     *
     * @param  LoginRequest $request
     * @return array{user: User, token: string}
     * @throws \Illuminate\Validation\ValidationException  si credentials invalides
     */
    public function login(LoginRequest $request): array;

    /**
     * Révoque le token Sanctum courant de l'utilisateur.
     *
     * @param  User $user
     * @return void
     */
    public function logout(User $user): void;

    /**
     * Envoie un email de réinitialisation de mot de passe.
     *
     * @param  string $email
     * @return void
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function sendPasswordResetLink(string $email): void;

    /**
     * Réinitialise le mot de passe via un token valide.
     *
     * @param  string $token
     * @param  string $email
     * @param  string $newPassword
     * @return void
     * @throws \InvalidArgumentException  si token invalide ou expiré
     */
    public function resetPassword(string $token, string $email, string $newPassword): void;
}

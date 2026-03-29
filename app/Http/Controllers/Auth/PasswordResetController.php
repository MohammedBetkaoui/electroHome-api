<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\Contracts\AuthServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

/**
 * PasswordResetController — Gestion de la réinitialisation du mot de passe
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Ce controller gère uniquement le flux de réinitialisation.
 *
 * Deux méthodes distinctes (sendLink + reset) pour respecter
 * la séparation des responsabilités dans le flux.
 */
class PasswordResetController extends Controller
{
    public function __construct(
        private readonly AuthServiceInterface $authService
    ) {}

    /**
     * POST /api/auth/password/forgot
     *
     * Envoie un email avec le lien de réinitialisation.
     *
     * @param  ForgotPasswordRequest $request
     * @return JsonResponse
     */
    public function sendLink(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->sendPasswordResetLink($request->validated('email'));

            // Toujours retourner 200 même si l'email n'existe pas (sécurité anti-enumeration)
            return response()->json([
                'status'  => 'success',
                'message' => 'Si cette adresse email existe, vous recevrez un lien de réinitialisation.',
            ]);

        } catch (ModelNotFoundException) {
            // On retourne 200 volontairement pour éviter l'énumération des emails
            return response()->json([
                'status'  => 'success',
                'message' => 'Si cette adresse email existe, vous recevrez un lien de réinitialisation.',
            ]);
        }
    }

    /**
     * POST /api/auth/password/reset
     *
     * Réinitialise le mot de passe via le token.
     *
     * @param  ResetPasswordRequest $request
     * @return JsonResponse
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        try {
            $this->authService->resetPassword(
                $request->validated('token'),
                $request->validated('email'),
                $request->validated('password'),
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'Mot de passe réinitialisé avec succès. Veuillez vous reconnecter.',
            ]);

        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 422);

        } catch (\Throwable) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Une erreur est survenue. Veuillez réessayer.',
            ], 500);
        }
    }
}

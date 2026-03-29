<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\Contracts\AuthServiceInterface;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * RegisterController — Gestion de l'inscription
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Ce controller gère uniquement l'action d'inscription.
 *
 * Principe SOLID — D (Dependency Inversion) :
 *   Il dépend de AuthServiceInterface, jamais d'AuthService directement.
 */
class RegisterController extends Controller
{
    public function __construct(
        private readonly AuthServiceInterface $authService
    ) {}

    /**
     * POST /api/auth/register
     *
     * @param  RegisterRequest $request
     * @return JsonResponse
     */
    public function __invoke(RegisterRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->register($request);

            return response()->json([
                'status'  => 'success',
                'message' => 'Compte créé avec succès.',
                'data'    => [
                    'user'  => new UserResource($result['user']),
                    'token' => $result['token'],
                    'token_type' => 'Bearer',
                ],
            ], 201);

        } catch (Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Une erreur est survenue lors de l\'inscription.',
            ], 500);
        }
    }
}

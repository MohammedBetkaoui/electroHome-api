<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\Contracts\AuthServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * LoginController — Gestion de la connexion
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Ce controller gère uniquement la connexion.
 */
class LoginController extends Controller
{
    public function __construct(
        private readonly AuthServiceInterface $authService
    ) {}

    /**
     * POST /api/auth/login
     *
     * @param  LoginRequest $request
     * @return JsonResponse
     */
    public function __invoke(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->login($request);

            return response()->json([
                'status'  => 'success',
                'message' => 'Connexion réussie.',
                'data'    => [
                    'useru'       => new UserResource($result['user']),
                    'token'      => $result['token'],
                    'token_type' => 'Bearer',
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Identifiants incorrects.',
                'errors'  => $e->errors(),
            ], 401);
        }
    }
}

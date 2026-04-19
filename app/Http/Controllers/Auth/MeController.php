<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\Contracts\TokenServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * MeController — Retourne le profil de l'utilisateur connecté
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Ce controller gère uniquement la récupération du profil.
 *   Protégé par auth:sanctum dans les routes.
 */
class MeController extends Controller
{
    public function __construct(
        private readonly TokenServiceInterface $tokenService
    ) {}

    /**
     * GET /api/auth/me
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data'   => [
                'user' => new UserResource($request->user()->load('role')),
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->fill([
            'first_name' => trim($request->string('first_name')->toString()),
            'last_name' => trim($request->string('last_name')->toString()),
            'email' => trim($request->string('email')->toString()),
        ]);

        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Informations administrateur mises a jour avec succes.',
            'data' => [
                'user' => new UserResource($user->fresh()->load('role')),
            ],
        ]);
    }

    public function updatePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $email = trim($request->string('email')->toString());
        $currentPassword = $request->string('current_password')->toString();
        $newPassword = $request->string('password')->toString();

        if (strcasecmp($email, (string) $user->email) !== 0) {
            return response()->json([
                'status' => 'error',
                'message' => "L'email saisi doit correspondre au compte connecte.",
                'errors' => [
                    'email' => ["L'email saisi doit correspondre au compte connecte."],
                ],
            ], 422);
        }

        if (! Hash::check($currentPassword, (string) $user->password_hash)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Le mot de passe actuel est incorrect.',
                'errors' => [
                    'current_password' => ['Le mot de passe actuel est incorrect.'],
                ],
            ], 422);
        }

        if (Hash::check($newPassword, (string) $user->password_hash)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Le nouveau mot de passe doit etre different du mot de passe actuel.',
                'errors' => [
                    'password' => ['Le nouveau mot de passe doit etre different du mot de passe actuel.'],
                ],
            ], 422);
        }

        $user->forceFill([
            'password_hash' => Hash::make($newPassword),
        ])->save();

        $this->tokenService->revokeOtherTokens($user);

        return response()->json([
            'status' => 'success',
            'message' => 'Mot de passe administrateur mis a jour avec succes. Les autres sessions ont ete deconnectees.',
        ]);
    }
}

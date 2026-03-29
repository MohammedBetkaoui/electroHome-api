<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MeController — Retourne le profil de l'utilisateur connecté
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Ce controller gère uniquement la récupération du profil.
 *   Protégé par auth:sanctum dans les routes.
 */
class MeController extends Controller
{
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
}

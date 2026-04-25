<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserNotBlocked
{
    /**
     * Vérifie que l'utilisateur authentifié n'est pas bloqué.
     * Si le compte est bloqué, révoque le token et retourne 403.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->client_status === 'blocked') {
            // Révoquer le token actuel (sécurité supplémentaire)
            $token = $user->currentAccessToken();
            if ($token) {
                $token->delete();
            }

            return response()->json([
                'status'  => 'error',
                'message' => 'Votre compte a été suspendu. Veuillez contacter le support.',
                'code'    => 'account_blocked',
            ], 403);
        }

        return $next($request);
    }
}

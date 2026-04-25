<?php

namespace App\Services\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\PasswordResetToken;
use App\Models\User;
use App\Services\Auth\Contracts\AuthServiceInterface;
use App\Services\Auth\Contracts\TokenServiceInterface;
use App\Services\AdminNotificationService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * AuthService — Logique métier d'authentification
 *
 * Principe SOLID — S (Single Responsibility) :
 *   Cette classe est responsable UNIQUEMENT de la logique métier auth.
 *   Elle délègue la gestion des tokens à TokenServiceInterface.
 *
 * Principe SOLID — D (Dependency Inversion) :
 *   Elle dépend de TokenServiceInterface (abstraction),
 *   pas de la classe concrète SanctumTokenService.
 */
class AuthService implements AuthServiceInterface
{
    /**
     * Durée de validité d'un token de réinitialisation (en minutes).
     */
    private const PASSWORD_RESET_EXPIRY_MINUTES = 60;

    public function __construct(
        private readonly TokenServiceInterface $tokenService,
        private readonly AdminNotificationService $adminNotificationService
    ) {}

    // ──────────────────────────────────────────────────────────────
    // Inscription
    // ──────────────────────────────────────────────────────────────

    /**
     * {@inheritDoc}
     */
    public function register(RegisterRequest $request): array
    {
        $user = User::create([
            'first_name'    => $request->validated('first_name'),
            'last_name'     => $request->validated('last_name'),
            'email'         => strtolower(trim($request->validated('email'))),
            'password_hash' => Hash::make($request->validated('password')),
            'role_id'       => 2, // utilisateur standard par défaut
            'is_verified'   => false,
        ]);

        Log::info('Nouvel utilisateur inscrit', ['user_id' => $user->id, 'email' => $user->email]);
        $this->adminNotificationService->notifyNewClient($user);

        $token = $this->tokenService->createToken($user, 'register');

        return [
            'user'  => $user,
            'token' => $token,
        ];
    }

    // ──────────────────────────────────────────────────────────────
    // Connexion
    // ──────────────────────────────────────────────────────────────

    /**
     * {@inheritDoc}
     */
    public function login(LoginRequest $request): array
    {
        $user = User::where('email', strtolower(trim($request->validated('email'))))->first();

        // Vérification des identifiants (timing-safe via Hash::check)
        if (! $user || ! Hash::check($request->validated('password'), $user->password_hash)) {
            Log::warning('Tentative de connexion échouée', ['email' => $request->email]);

            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        // Vérifier que le compte n'est pas bloqué
        if ($user->client_status === 'blocked') {
            Log::warning('Tentative de connexion d\'un compte bloqué', ['user_id' => $user->id, 'email' => $user->email]);

            throw ValidationException::withMessages([
                'email' => ['Votre compte a été suspendu. Veuillez contacter le support.'],
            ]);
        }

        // Révoquer les anciens tokens pour un seul actif à la fois (optionnel)
        // $this->tokenService->revokeAllTokens($user);

        $token = $this->tokenService->createToken($user, 'login');

        Log::info('Utilisateur connecté', ['user_id' => $user->id]);

        return [
            'user'  => $user,
            'token' => $token,
        ];
    }

    // ──────────────────────────────────────────────────────────────
    // Déconnexion
    // ──────────────────────────────────────────────────────────────

    /**
     * {@inheritDoc}
     */
    public function logout(User $user): void
    {
        $this->tokenService->revokeCurrentToken($user);

        Log::info('Utilisateur déconnecté', ['user_id' => $user->id]);
    }

    // ──────────────────────────────────────────────────────────────
    // Réinitialisation du mot de passe
    // ──────────────────────────────────────────────────────────────

    /**
     * {@inheritDoc}
     */
    public function sendPasswordResetLink(string $email): void
    {
        $user = User::where('email', strtolower(trim($email)))->firstOrFail();

        // Invalider les anciens tokens non utilisés
        PasswordResetToken::where('user_id', $user->id)
            ->whereNull('used_at')
            ->delete();

        $tokenPlain = Str::random(64);

        PasswordResetToken::create([
            'user_id'    => $user->id,
            'token'      => Hash::make($tokenPlain),
            'expires_at' => now()->addMinutes(self::PASSWORD_RESET_EXPIRY_MINUTES),
        ]);

        // TODO: envoyer l'email avec $tokenPlain via Mailable
        // Mail::to($user->email)->send(new PasswordResetMail($user, $tokenPlain));

        Log::info('Lien de réinitialisation envoyé', ['user_id' => $user->id]);
    }

    /**
     * {@inheritDoc}
     */
    public function resetPassword(string $token, string $email, string $newPassword): void
    {
        $user = User::where('email', strtolower(trim($email)))->firstOrFail();

        /** @var PasswordResetToken|null $resetToken */
        $resetToken = PasswordResetToken::where('user_id', $user->id)
            ->whereNull('used_at')
            ->latest('created_at')
            ->first();

        if (! $resetToken || ! Hash::check($token, $resetToken->token) || ! $resetToken->isValid()) {
            throw new \InvalidArgumentException('Le token de réinitialisation est invalide ou expiré.');
        }

        // Mettre à jour le mot de passe
        $user->update([
            'password_hash' => Hash::make($newPassword),
        ]);

        // Marquer le token comme utilisé
        $resetToken->update(['used_at' => now()]);

        // Révoquer tous les tokens Sanctum (sécurité)
        $this->tokenService->revokeAllTokens($user);

        Log::info('Mot de passe réinitialisé', ['user_id' => $user->id]);
    }
}

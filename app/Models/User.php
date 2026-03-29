<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Modèle User — adapté au schéma SQL ElectroHome
 *
 * Colonnes: id, first_name, last_name, email, password_hash,
 *           is_verified, role_id, created_at, updated_at
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * La table associée au modèle.
     */
    protected $table = 'users';

    /**
     * Attributs pouvant être assignés en masse.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password_hash',
        'role_id',
        'is_verified',
    ];

    /**
     * Attributs cachés dans la sérialisation JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
    ];

    /**
     * Nom du champ password dans la BDD (différent du nom Laravel par défaut).
     * Permet à Hash::check() et Auth::attempt() de fonctionner correctement.
     */
    protected $authPasswordName = 'password_hash';

    /**
     * Casts des attributs.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_verified'  => 'boolean',
            'created_at'   => 'datetime',
            'updated_at'   => 'datetime',
        ];
    }

    // ─────────────────────────────────────────
    // Accesseurs
    // ─────────────────────────────────────────

    /**
     * Nom complet de l'utilisateur.
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /**
     * Retourne true si l'utilisateur est admin.
     */
    public function isAdmin(): bool
    {
        return (int) $this->role_id === 1;
    }

    // ─────────────────────────────────────────
    // Relations
    // ─────────────────────────────────────────

    /**
     * Rôle de l'utilisateur.
     */
    public function role(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Providers OAuth liés (Google, Apple).
     */
    public function oauthProviders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OauthProvider::class, 'user_id');
    }

    /**
     * Tokens de réinitialisation de mot de passe.
     */
    public function passwordResetTokens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PasswordResetToken::class, 'user_id');
    }
}

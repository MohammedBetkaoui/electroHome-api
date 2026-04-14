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
        'client_status',
        'admin_notes',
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
            'client_status' => 'string',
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

    /**
     * Commandes du client.
     */
    public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    /**
     * Retours produits du client.
     */
    public function returns(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductReturn::class, 'user_id');
    }

    /**
     * Avis du client.
     */
    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Review::class, 'user_id');
    }

    /**
     * Interactions (utile/signalement) du client sur les avis.
     */
    public function reviewInteractions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReviewInteraction::class, 'user_id');
    }

    /**
     * Adresses de livraison enregistrees.
     */
    public function shippingAddresses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ShippingAddress::class, 'user_id');
    }

    /**
     * Derniere adresse de livraison connue.
     */
    public function latestShippingAddress(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ShippingAddress::class, 'user_id')->latestOfMany('created_at');
    }
}

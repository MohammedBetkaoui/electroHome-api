<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle PasswordResetToken — jetons de réinitialisation de mot de passe
 */
class PasswordResetToken extends Model
{
    protected $table = 'password_reset_tokens';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'token',
        'expires_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at'    => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Vérifie si le token est expiré.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Vérifie si le token a déjà été utilisé.
     */
    public function isUsed(): bool
    {
        return $this->used_at !== null;
    }

    /**
     * Vérifie si le token est valide (non expiré, non utilisé).
     */
    public function isValid(): bool
    {
        return ! $this->isExpired() && ! $this->isUsed();
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

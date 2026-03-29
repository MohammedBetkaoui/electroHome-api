<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle OauthProvider — providers OAuth (google, apple)
 */
class OauthProvider extends Model
{
    protected $table = 'oauth_providers';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'provider',
        'provider_id',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

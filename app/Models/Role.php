<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modèle Role — rôles: admin (1), user (2)
 */
class Role extends Model
{
    protected $table = 'roles';

    public $timestamps = false;

    protected $fillable = ['name', 'description'];

    public function users(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }
}

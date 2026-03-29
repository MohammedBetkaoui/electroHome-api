<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    public const CREATED_AT = 'created_at';
    public const UPDATED_AT = null; // No updated_at in table

    protected $fillable = [
        'name',
        'slug',
        'description',
        'parent_id',
        'is_active',
        'is_enabled',
        'sort_order',
        'icon',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}

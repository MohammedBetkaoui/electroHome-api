<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    public $timestamps = false; // La table brands n'a pas de created_at/updated_at par défaut d'après le dump
    
    protected $fillable = [
        'name',
        'slug',
        'logo_url',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}

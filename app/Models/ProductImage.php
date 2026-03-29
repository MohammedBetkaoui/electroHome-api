<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    public $timestamps = false; // La table product_images n'a pas de created_at d'après le dump
    protected $table = 'product_images'; // Force le nom car c'est pas le pluriel par défaut complet

    protected $fillable = [
        'product_id',
        'url',
        'position',
        'is_main',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

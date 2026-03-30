<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryMethod extends Model
{
    public $timestamps = false;

    protected $table = 'delivery_methods';

    protected $fillable = [
        'name',
        'label',
        'description',
        'price',
        'delay_min',
        'delay_max',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price'     => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
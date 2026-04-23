<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wilaya extends Model
{
    protected $fillable = [
        'name',
        'delivery_price',
        'delivery_price_agency',
        'delivery_price_heavy',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'delivery_price' => 'float',
            'delivery_price_agency' => 'float',
            'delivery_price_heavy' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function shippingAddresses(): HasMany
    {
        return $this->hasMany(ShippingAddress::class);
    }
}

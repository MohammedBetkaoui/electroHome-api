<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromoCode extends Model
{
    public $timestamps = false;

    protected $table = 'promo_codes';

    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'min_order',
        'max_uses',
        'used_count',
        'expires_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_order'      => 'decimal:2',
            'is_active'      => 'boolean',
            'expires_at'     => 'datetime',
            'created_at'     => 'datetime',
        ];
    }

    public function isValid(): bool
    {
        if (! $this->is_active) return false;
        if ($this->expires_at && $this->expires_at->isPast()) return false;
        if ($this->max_uses && $this->used_count >= $this->max_uses) return false;
        return true;
    }

    public function calculateDiscount(float $subtotal): float
    {
        if ($this->min_order && $subtotal < (float)$this->min_order) {
            return 0;
        }

        if ($this->discount_type === 'percent') {
            return round($subtotal * ((float)$this->discount_value / 100), 2);
        }

        return min((float)$this->discount_value, $subtotal);
    }
}
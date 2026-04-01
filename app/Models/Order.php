<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $table = 'orders';

    protected $fillable = [
        'order_number',
        'user_id',
        'shipping_address_id',
        'delivery_method_id',
        'subtotal',
        'delivery_cost',
        'discount_amount',
        'total_ttc',
        'promo_code_id',
        'payment_method',
        'payment_status',
        'paid_at',
        'status',
        'estimated_delivery',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal'         => 'decimal:2',
            'delivery_cost'    => 'decimal:2',
            'discount_amount'  => 'decimal:2',
            'total_ttc'        => 'decimal:2',
            'paid_at'          => 'datetime',
            'estimated_delivery' => 'date',
            'created_at'       => 'datetime',
            'updated_at'       => 'datetime',
        ];
    }

    // ── Relations ────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(ShippingAddress::class, 'shipping_address_id');
    }

    public function deliveryMethod(): BelongsTo
    {
        return $this->belongsTo(DeliveryMethod::class, 'delivery_method_id');
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class, 'promo_code_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    // ── Scopes ───────────────────────────────────────────────

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    // ── Helpers ──────────────────────────────────────────────

    public function canTransitionTo(string $newStatus): bool
    {
        $transitions = [
            'pending'    => ['confirmed', 'cancelled'],
            'confirmed'  => ['processing', 'cancelled'],
            'processing' => ['shipped', 'cancelled'],
            'preparing'  => ['shipped', 'cancelled'],
            'shipped'    => ['delivered', 'returned', 'cancelled'],
            'delivered'  => ['returned'],
        ];

        return in_array($newStatus, $transitions[$this->status] ?? []);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, ['pending', 'confirmed', 'processing', 'preparing']);
    }
}

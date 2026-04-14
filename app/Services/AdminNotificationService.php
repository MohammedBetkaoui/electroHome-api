<?php

namespace App\Services;

use App\Events\AdminNotificationCreated;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class AdminNotificationService
{
    private const ACTIVE_ORDER_STATUSES = [
        'pending',
        'confirmed',
        'processing',
        'preparing',
        'shipped',
    ];

    private const INVENTORY_ALERT_DEDUP_HOURS = 6;
    private const INVENTORY_RECOVERY_DEDUP_HOURS = 6;

    private const INVENTORY_ALERT_STATUSES = [
        'low_stock',
        'out_of_stock',
    ];

    private const INVENTORY_HEALTHY_STATUSES = [
        'in_stock',
        'overstocked',
    ];

    public function notifyNewOrder(Order $order): AdminNotification
    {
        $order->loadMissing([
            'user:id,first_name,last_name',
            'items:id,order_id,product_name',
        ]);

        $customerName = trim((string) ($order->user?->full_name ?? 'Client'));
        $firstProduct = trim((string) ($order->items->first()?->product_name ?? ''));
        $productPart = $firstProduct !== '' ? " Produit: {$firstProduct}." : '';

        return $this->createAndBroadcast([
            'type' => 'order',
            'title' => 'Nouvelle commande ' . $order->order_number,
            'message' => $customerName . ' a passe une commande de '
                . number_format((float) $order->total_ttc, 0, '.', ' ') . ' DA.' . $productPart,
            'payload' => [
                'order_id' => (int) $order->id,
                'order_number' => $order->order_number,
                'user_id' => (int) $order->user_id,
            ],
        ]);
    }

    public function notifyNewClient(User $user): AdminNotification
    {
        return $this->createAndBroadcast([
            'type' => 'client',
            'title' => 'Nouveau client inscrit',
            'message' => $user->full_name . ' vient de creer un compte.',
            'payload' => [
                'user_id' => (int) $user->id,
                'email' => $user->email,
            ],
        ]);
    }

    public function notifyReviewPending(Review $review): ?AdminNotification
    {
        $review->loadMissing([
            'user:id,first_name,last_name,email',
            'product:id,name,slug',
        ]);

        if (AdminNotification::query()
            ->where('type', 'review')
            ->where('payload->event', 'pending_created')
            ->where('payload->review_id', (int) $review->id)
            ->where('created_at', '>=', now()->subHours(24))
            ->exists()) {
            return null;
        }

        return $this->createAndBroadcast([
            'type' => 'review',
            'title' => 'Nouvel avis en attente',
            'message' => ($review->user?->full_name ?? 'Client')
                . ' a laisse un avis sur '
                . ($review->product?->name ?? 'un produit')
                . '. Moderation requise.',
            'payload' => [
                'event' => 'pending_created',
                'review_id' => (int) $review->id,
                'product_id' => (int) $review->product_id,
                'product_name' => $review->product?->name,
                'product_slug' => $review->product?->slug,
                'user_id' => (int) $review->user_id,
                'client_name' => $review->user?->full_name,
                'rating' => (int) $review->rating,
                'status' => $review->status,
            ],
        ]);
    }

    public function notifyReviewAutoFlagged(Review $review): ?AdminNotification
    {
        $review->loadMissing([
            'user:id,first_name,last_name,email',
            'product:id,name,slug',
        ]);

        if (AdminNotification::query()
            ->where('type', 'review')
            ->where('payload->event', 'auto_flagged')
            ->where('payload->review_id', (int) $review->id)
            ->where('created_at', '>=', now()->subHours(24))
            ->exists()) {
            return null;
        }

        return $this->createAndBroadcast([
            'type' => 'review',
            'title' => 'Avis signale automatiquement',
            'message' => 'L\'avis de ' . ($review->user?->full_name ?? 'Client')
                . ' sur ' . ($review->product?->name ?? 'un produit')
                . ' a ete auto-signale suite aux signalements.',
            'payload' => [
                'event' => 'auto_flagged',
                'review_id' => (int) $review->id,
                'product_id' => (int) $review->product_id,
                'product_name' => $review->product?->name,
                'product_slug' => $review->product?->slug,
                'user_id' => (int) $review->user_id,
                'client_name' => $review->user?->full_name,
                'rating' => (int) $review->rating,
                'reported_count' => (int) $review->reported_count,
                'status' => $review->status,
            ],
        ]);
    }

    public function notifyInventoryAlertsForOrder(Order $order): void
    {
        $productIds = $order->items()
            ->whereNotNull('product_id')
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return;
        }

        Product::query()
            ->whereIn('id', $productIds)
            ->get()
            ->each(function (Product $product): void {
                $this->notifyInventoryAlert($product, null, 'order');
            });
    }

    public function notifyInventoryAlert(Product $product, ?int $reserved = null, string $source = 'inventory'): ?AdminNotification
    {
        $stock = max((int) $product->stock, 0);
        $reservedQty = max((int) ($reserved ?? $this->resolveReservedQuantity((int) $product->id)), 0);
        $available = max($stock - $reservedQty, 0);
        $minStock = $this->calculateMinStock($stock);
        $inventoryStatus = $this->resolveInventoryStatus($stock, $available, $minStock);

        $sku = trim((string) ($product->sku ?? ''));
        $skuPart = $sku !== '' ? " (SKU: {$sku})" : '';

        if (in_array($inventoryStatus, self::INVENTORY_ALERT_STATUSES, true)) {
            if ($this->hasRecentInventoryAlert((int) $product->id, $inventoryStatus)) {
                return null;
            }

            $title = $inventoryStatus === 'out_of_stock'
                ? 'Rupture de stock - ' . $product->name
                : 'Alerte stock bas - ' . $product->name;

            $message = $inventoryStatus === 'out_of_stock'
                ? $product->name . $skuPart . ' est en rupture. Disponible: ' . $available . '. Seuil: ' . $minStock . '.'
                : $product->name . $skuPart . ' est en stock bas. Disponible: ' . $available . ', seuil recommande: ' . $minStock . '.';

            return $this->createAndBroadcast([
                'type' => 'inventory',
                'title' => $title,
                'message' => $message,
                'payload' => [
                    'event' => 'alert',
                    'product_id' => (int) $product->id,
                    'product_name' => $product->name,
                    'sku' => $sku,
                    'inventory_status' => $inventoryStatus,
                    'stock' => $stock,
                    'reserved' => $reservedQty,
                    'available' => $available,
                    'min_stock' => $minStock,
                    'source' => $source,
                ],
            ]);
        }

        if (! in_array($inventoryStatus, self::INVENTORY_HEALTHY_STATUSES, true)) {
            return null;
        }

        $lastInventoryNotification = $this->latestInventoryNotification((int) $product->id);

        if (! $lastInventoryNotification) {
            return null;
        }

        $lastEvent = (string) data_get($lastInventoryNotification->payload, 'event', 'alert');
        $lastStatus = (string) data_get($lastInventoryNotification->payload, 'inventory_status', '');

        if ($lastEvent !== 'alert' || ! in_array($lastStatus, self::INVENTORY_ALERT_STATUSES, true)) {
            return null;
        }

        if ($this->hasRecentInventoryRecovery((int) $product->id, $inventoryStatus)) {
            return null;
        }

        $title = 'Reapprovisionnement confirme - ' . $product->name;
        $message = $product->name . $skuPart
            . ' repasse en stock sain. Disponible: ' . $available
            . ', seuil recommande: ' . $minStock . '.';

        return $this->createAndBroadcast([
            'type' => 'inventory',
            'title' => $title,
            'message' => $message,
            'payload' => [
                'event' => 'recovered',
                'product_id' => (int) $product->id,
                'product_name' => $product->name,
                'sku' => $sku,
                'inventory_status' => $inventoryStatus,
                'previous_inventory_status' => $lastStatus,
                'stock' => $stock,
                'reserved' => $reservedQty,
                'available' => $available,
                'min_stock' => $minStock,
                'source' => $source,
            ],
        ]);
    }

    private function createAndBroadcast(array $attributes): AdminNotification
    {
        $notification = AdminNotification::create($attributes);

        try {
            broadcast(new AdminNotificationCreated($notification));
        } catch (\Throwable $exception) {
            Log::warning('Broadcast notification admin impossible.', [
                'notification_id' => $notification->id,
                'type' => $notification->type,
                'error' => $exception->getMessage(),
            ]);
        }

        return $notification;
    }

    private function resolveReservedQuantity(int $productId): int
    {
        return (int) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_id', $productId)
            ->whereIn('orders.status', self::ACTIVE_ORDER_STATUSES)
            ->sum('order_items.quantity');
    }

    private function calculateMinStock(int $stock): int
    {
        if ($stock <= 0) {
            return 5;
        }

        return max(5, (int) ceil($stock * 0.25));
    }

    private function resolveInventoryStatus(int $stock, int $available, int $minStock): string
    {
        if ($stock <= 0) {
            return 'out_of_stock';
        }

        if ($available <= $minStock) {
            return 'low_stock';
        }

        if ($stock >= max($minStock * 3, 30)) {
            return 'overstocked';
        }

        return 'in_stock';
    }

    private function hasRecentInventoryAlert(int $productId, string $inventoryStatus): bool
    {
        return AdminNotification::query()
            ->where('type', 'inventory')
            ->where('payload->product_id', $productId)
            ->where('payload->inventory_status', $inventoryStatus)
            ->where('created_at', '>=', now()->subHours(self::INVENTORY_ALERT_DEDUP_HOURS))
            ->exists();
    }

    private function hasRecentInventoryRecovery(int $productId, string $inventoryStatus): bool
    {
        return AdminNotification::query()
            ->where('type', 'inventory')
            ->where('payload->event', 'recovered')
            ->where('payload->product_id', $productId)
            ->where('payload->inventory_status', $inventoryStatus)
            ->where('created_at', '>=', now()->subHours(self::INVENTORY_RECOVERY_DEDUP_HOURS))
            ->exists();
    }

    private function latestInventoryNotification(int $productId): ?AdminNotification
    {
        return AdminNotification::query()
            ->where('type', 'inventory')
            ->where('payload->product_id', $productId)
            ->latest('created_at')
            ->first();
    }
}

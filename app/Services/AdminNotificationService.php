<?php

namespace App\Services;

use App\Events\AdminNotificationCreated;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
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

        if (! in_array($inventoryStatus, ['low_stock', 'out_of_stock'], true)) {
            return null;
        }

        if ($this->hasRecentInventoryAlert((int) $product->id, $inventoryStatus)) {
            return null;
        }

        $sku = trim((string) ($product->sku ?? ''));
        $skuPart = $sku !== '' ? " (SKU: {$sku})" : '';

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
}

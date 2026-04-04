<?php

namespace App\Services;

use App\Events\AdminNotificationCreated;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class AdminNotificationService
{
    public function notifyNewOrder(Order $order): AdminNotification
    {
        $order->loadMissing([
            'user:id,first_name,last_name',
            'items:id,order_id,product_name',
        ]);

        $customerName = trim((string) ($order->user?->full_name ?? 'Client'));
        $firstProduct = trim((string) ($order->items->first()?->product_name ?? ''));
        $productPart = $firstProduct !== '' ? " Produit: {$firstProduct}." : '';

        $notification = AdminNotification::create([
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

        try {
            broadcast(new AdminNotificationCreated($notification));
        } catch (\Throwable $exception) {
            Log::warning('Broadcast notification commande impossible.', [
                'notification_id' => $notification->id,
                'error' => $exception->getMessage(),
            ]);
        }

        return $notification;
    }

    public function notifyNewClient(User $user): AdminNotification
    {
        $notification = AdminNotification::create([
            'type' => 'client',
            'title' => 'Nouveau client inscrit',
            'message' => $user->full_name . ' vient de creer un compte.',
            'payload' => [
                'user_id' => (int) $user->id,
                'email' => $user->email,
            ],
        ]);

        try {
            broadcast(new AdminNotificationCreated($notification));
        } catch (\Throwable $exception) {
            Log::warning('Broadcast notification client impossible.', [
                'notification_id' => $notification->id,
                'error' => $exception->getMessage(),
            ]);
        }

        return $notification;
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\StoreOrderRequest;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\AdminNotificationService;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly AdminNotificationService $adminNotificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orders = Order::with([
            'items:id,order_id,product_name,product_brand,unit_price,quantity',
            'deliveryMethod:id,label',
            'shippingAddress:id,city,phone',
        ])
            ->where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'status' => 'success',
            'data' => $orders->map(fn ($order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'items_count' => $order->items->sum('quantity'),
                'total_ttc' => (float) $order->total_ttc,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'delivery_label' => $order->deliveryMethod?->label,
                'city' => $order->shippingAddress?->city,
                'created_at' => $order->created_at->toIso8601String(),
            ]),
            'meta' => [
                'total' => $orders->total(),
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Commande introuvable.',
            ], 404);
        }

        $order->load([
            'items:id,order_id,product_id,product_name,product_brand,unit_price,quantity,subtotal',
            'shippingAddress',
            'deliveryMethod',
            'statusHistory' => fn ($query) => $query->orderBy('created_at', 'desc'),
            'promoCode:id,code',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'subtotal' => (float) $order->subtotal,
                'delivery_cost' => (float) $order->delivery_cost,
                'discount_amount' => (float) $order->discount_amount,
                'total_ttc' => (float) $order->total_ttc,
                'promo_code' => $order->promoCode?->code,
                'notes' => $order->notes,
                'estimated_delivery' => $order->estimated_delivery?->format('Y-m-d'),
                'created_at' => $order->created_at->toIso8601String(),
                'address' => $order->shippingAddress ? [
                    'full_name' => $order->shippingAddress->full_name,
                    'address' => $order->shippingAddress->address,
                    'city' => $order->shippingAddress->city,
                    'postal_code' => $order->shippingAddress->postal_code,
                    'phone' => $order->shippingAddress->phone,
                ] : null,
                'delivery_method' => $order->deliveryMethod ? [
                    'label' => $order->deliveryMethod->label,
                    'delay_min' => $order->deliveryMethod->delay_min,
                    'delay_max' => $order->deliveryMethod->delay_max,
                ] : null,
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'product_brand' => $item->product_brand,
                    'unit_price' => (float) $item->unit_price,
                    'quantity' => (int) $item->quantity,
                    'subtotal' => (float) $item->subtotal,
                ])->values(),
                'status_history' => $order->statusHistory->map(fn ($history) => [
                    'status' => $history->status,
                    'note' => $history->note,
                    'created_at' => $history->created_at?->toIso8601String(),
                ])->values(),
                'can_cancel' => $order->isCancellable(),
            ],
        ]);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        if ($request->user() && ($request->user()->isAdmin() || $request->user()->role?->name === 'admin')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Les administrateurs ne sont pas autorisés à passer des commandes.',
            ], 403);
        }

        try {
            $order = $this->orderService->createOrder($request, $request->user());
            $this->adminNotificationService->notifyNewOrder($order);
            $this->adminNotificationService->notifyInventoryAlertsForOrder($order);

            return response()->json([
                'status' => 'success',
                'message' => 'Commande passee avec succes.',
                'data' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'total_ttc' => (float) $order->total_ttc,
                    'estimated_delivery' => $order->estimated_delivery?->format('Y-m-d'),
                    'status' => $order->status,
                ],
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Donnees invalides.',
                'errors' => $exception->errors(),
            ], 422);
        } catch (\Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Une erreur est survenue lors de la commande. Reessayez.',
            ], 500);
        }
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Commande introuvable.',
            ], 404);
        }

        if (! $order->isCancellable()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cette commande ne peut plus etre annulee.',
            ], 422);
        }

        DB::transaction(function () use ($order, $request) {
            $order->update(['status' => 'cancelled']);

            foreach ($order->items as $item) {
                if ($item->product_id) {
                    \App\Models\Product::where('id', $item->product_id)
                        ->increment('stock', $item->quantity);
                }
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => 'cancelled',
                'note' => 'Commande annulee par le client.',
                'created_by' => $request->user()->id,
            ]);
        });

        $this->adminNotificationService->notifyInventoryAlertsForOrder($order);

        return response()->json([
            'status' => 'success',
            'message' => 'Commande annulee.',
        ]);
    }
}

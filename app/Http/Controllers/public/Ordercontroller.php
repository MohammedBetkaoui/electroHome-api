<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\StoreOrderRequest;
use App\Models\Order;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OrderController — Commandes côté client authentifié
 */
class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService
    ) {}

    /**
     * Historique des commandes de l'utilisateur connecté.
     * GET /api/orders
     */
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
            'data'   => $orders->map(fn($o) => [
                'id'             => $o->id,
                'order_number'   => $o->order_number,
                'items_count'    => $o->items->sum('quantity'),
                'total_ttc'      => (float) $o->total_ttc,
                'status'         => $o->status,
                'payment_status' => $o->payment_status,
                'delivery_label' => $o->deliveryMethod?->label,
                'city'           => $o->shippingAddress?->city,
                'created_at'     => $o->created_at->toIso8601String(),
            ]),
            'meta' => [
                'total'        => $orders->total(),
                'current_page' => $orders->currentPage(),
                'last_page'    => $orders->lastPage(),
            ],
        ]);
    }

    /**
     * Détail d'une commande de l'utilisateur connecté.
     * GET /api/orders/{order}
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        // Sécurité : l'utilisateur ne peut voir que ses propres commandes
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Commande introuvable.',
            ], 404);
        }

        $order->load([
            'items:id,order_id,product_id,product_name,product_brand,unit_price,quantity,subtotal',
            'shippingAddress',
            'deliveryMethod',
            'statusHistory' => fn($q) => $q->orderBy('created_at', 'desc'),
            'promoCode:id,code',
        ]);

        return response()->json([
            'status' => 'success',
            'data'   => [
                'id'               => $order->id,
                'order_number'     => $order->order_number,
                'status'           => $order->status,
                'payment_method'   => $order->payment_method,
                'payment_status'   => $order->payment_status,
                'subtotal'         => (float) $order->subtotal,
                'delivery_cost'    => (float) $order->delivery_cost,
                'discount_amount'  => (float) $order->discount_amount,
                'total_ttc'        => (float) $order->total_ttc,
                'promo_code'       => $order->promoCode?->code,
                'notes'            => $order->notes,
                'estimated_delivery' => $order->estimated_delivery?->format('Y-m-d'),
                'created_at'       => $order->created_at->toIso8601String(),
                'address'          => $order->shippingAddress ? [
                    'full_name'   => $order->shippingAddress->full_name,
                    'address'     => $order->shippingAddress->address,
                    'city'        => $order->shippingAddress->city,
                    'postal_code' => $order->shippingAddress->postal_code,
                    'phone'       => $order->shippingAddress->phone,
                ] : null,
                'delivery_method'  => $order->deliveryMethod ? [
                    'label'       => $order->deliveryMethod->label,
                    'delay_min'   => $order->deliveryMethod->delay_min,
                    'delay_max'   => $order->deliveryMethod->delay_max,
                ] : null,
                'items'            => $order->items->map(fn($i) => [
                    'id'            => $i->id,
                    'product_id'    => $i->product_id,
                    'product_name'  => $i->product_name,
                    'product_brand' => $i->product_brand,
                    'unit_price'    => (float) $i->unit_price,
                    'quantity'      => (int) $i->quantity,
                    'subtotal'      => (float) $i->subtotal,
                ])->values(),
                'status_history'   => $order->statusHistory->map(fn($h) => [
                    'status'     => $h->status,
                    'note'       => $h->note,
                    'created_at' => $h->created_at?->toIso8601String(),
                ])->values(),
                'can_cancel'       => $order->isCancellable(),
            ],
        ]);
    }

    /**
     * Passer une commande (checkout).
     * POST /api/orders
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        try {
            $order = $this->orderService->createOrder($request, $request->user());

            return response()->json([
                'status'  => 'success',
                'message' => 'Commande passée avec succès.',
                'data'    => [
                    'order_number'       => $order->order_number,
                    'total_ttc'          => (float) $order->total_ttc,
                    'estimated_delivery' => $order->estimated_delivery?->format('Y-m-d'),
                    'status'             => $order->status,
                ],
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Données invalides.',
                'errors'  => $e->errors(),
            ], 422);

        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Une erreur est survenue lors de la commande. Réessayez.',
            ], 500);
        }
    }

    /**
     * Annuler une commande (si annulable par le client).
     * DELETE /api/orders/{order}
     */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Commande introuvable.',
            ], 404);
        }

        if (! $order->isCancellable()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Cette commande ne peut plus être annulée.',
            ], 422);
        }

        $order->update(['status' => 'cancelled']);

        // Remettre le stock
        foreach ($order->items as $item) {
            if ($item->product_id) {
                \App\Models\Product::where('id', $item->product_id)
                    ->increment('stock', $item->quantity);
            }
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Commande annulée.',
        ]);
    }
}
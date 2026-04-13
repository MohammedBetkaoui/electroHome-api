<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\ReturnItem;
use App\Models\ReturnReason;
use App\Models\ReturnStatusHistory;
use App\Services\AdminNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        private readonly AdminNotificationService $adminNotificationService
    ) {}

    /**
     * Liste paginée des commandes avec filtres et tri.
     * GET /api/admin/orders
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search'   => 'nullable|string|max:100',
            'status'   => 'nullable|string|in:pending,confirmed,processing,preparing,shipped,delivered,cancelled,returned',
            'sort_by'  => 'nullable|string|in:created_at,total_ttc,status',
            'sort_dir' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = Order::with([
            'user:id,first_name,last_name,email',
            'shippingAddress:id,first_name,last_name,address,city,phone',
            'deliveryMethod:id,name,label',
            'items:id,order_id,product_id,product_name,product_brand,unit_price,quantity,subtotal',
        ]);

        // Filtres
        if ($search = $request->search) {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhereHas('user', fn($u) => $u->whereRaw(
                      "CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$search}%"]
                  ))
                  ->orWhereHas('shippingAddress', fn($a) => $a->where('phone', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->status) {
            $query->where('status', $this->normalizeStatus($status));
        }

        // Tri
        $sortBy  = $request->input('sort_by', 'created_at');
        $sortDir = $request->input('sort_dir', 'desc');
        $query->orderBy($sortBy, $sortDir);

        $perPage = $request->input('per_page', 15);
        $orders  = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data'   => $orders->map(fn($o) => $this->formatOrder($o)),
            'meta'   => [
                'total'        => $orders->total(),
                'per_page'     => $orders->perPage(),
                'current_page' => $orders->currentPage(),
                'last_page'    => $orders->lastPage(),
            ],
        ]);
    }

    /**
     * Détail complet d'une commande.
     * GET /api/admin/orders/{order}
     */
    public function show(Order $order): JsonResponse
    {
        $order->load([
            'user:id,first_name,last_name,email',
            'shippingAddress',
            'deliveryMethod',
            'items.product:id,slug,name',
            'statusHistory.createdBy:id,first_name,last_name',
            'promoCode:id,code,discount_type,discount_value',
        ]);

        return response()->json([
            'status' => 'success',
            'data'   => $this->formatOrderDetail($order),
        ]);
    }

    /**
     * Change le statut d'une commande avec validation des transitions.
     * PATCH /api/admin/orders/{order}/status
     */
    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in(['pending', 'confirmed', 'processing', 'preparing', 'shipped', 'delivered', 'cancelled', 'returned']),
            ],
            'note' => 'nullable|string|max:500',
        ]);

        $newStatus = $this->normalizeStatus($validated['status']);
        $oldStatus = $order->status;
        $autoNote = $this->getAutoOrderNote($oldStatus, $newStatus);
        $historyNote = $validated['note'] ?? $autoNote;

        // Vérification de la transition autorisée
        if (! $order->canTransitionTo($newStatus)) {
            return response()->json([
                'status'  => 'error',
                'message' => "Transition invalide : impossible de passer de « {$order->status} » à « {$newStatus} ».",
            ], 422);
        }

        DB::transaction(function () use ($order, $newStatus, $historyNote, $autoNote, $oldStatus, $request) {

            $order->update(['status' => $newStatus]);

            // Historique
            OrderStatusHistory::create([
                'order_id'   => $order->id,
                'status'     => $newStatus,
                'note'       => $historyNote,
                'created_by' => $request->user()->id,
            ]);

            // Remettre le stock si annulée ou retournée
            if (in_array($newStatus, ['cancelled', 'returned'])) {
                foreach ($order->items as $item) {
                    if ($item->product_id) {
                        Product::where('id', $item->product_id)
                            ->increment('stock', $item->quantity);
                    }
                }
            }

            $this->maybeCreateAutoReturn($order, $oldStatus, $newStatus, $autoNote, $request->user()->id);

            Log::info("Commande {$order->order_number} : statut changé de {$oldStatus} à {$newStatus}", [
                'order_id'  => $order->id,
                'admin_id'  => $request->user()->id,
            ]);
        });

        if (in_array($newStatus, ['cancelled', 'returned'], true)) {
            $this->adminNotificationService->notifyInventoryAlertsForOrder($order);
        }

        $order->refresh()->load([
            'statusHistory.createdBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Statut mis à jour avec succès.',
            'data'    => $this->formatOrderDetail($order),
        ]);
    }

    /**
     * Met à jour les notes internes d'une commande.
     * PATCH /api/admin/orders/{order}/notes
     */
    public function updateNotes(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);

        $order->update(['notes' => $validated['notes']]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Notes mises à jour.',
            'data'    => ['notes' => $order->notes],
        ]);
    }

    /**
     * Statistiques globales pour le dashboard.
     * GET /api/admin/orders/stats
     */
    public function stats(): JsonResponse
    {
        $stats = Order::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending'   THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
            SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
            SUM(CASE WHEN status = 'shipped'   THEN 1 ELSE 0 END) as shipped,
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status = 'returned'  THEN 1 ELSE 0 END) as returned,
            SUM(CASE WHEN status = 'delivered' THEN total_ttc ELSE 0 END) as revenue_delivered
        ")->first();

        $todayOrders = Order::whereDate('created_at', today())->count();
        $todayRevenue = Order::whereDate('created_at', today())
            ->where('status', 'delivered')
            ->sum('total_ttc');

        return response()->json([
            'status' => 'success',
            'data'   => [
                'total'             => (int) $stats->total,
                'pending'           => (int) $stats->pending,
                'confirmed'         => (int) $stats->confirmed,
                'processing'        => (int) $stats->processing,
                'preparing'         => (int) $stats->processing,
                'shipped'           => (int) $stats->shipped,
                'delivered'         => (int) $stats->delivered,
                'cancelled'         => (int) $stats->cancelled,
                'returned'          => (int) $stats->returned,
                'revenue_delivered' => (float) $stats->revenue_delivered,
                'today_orders'      => $todayOrders,
                'today_revenue'     => (float) $todayRevenue,
            ],
        ]);
    }

    /**
     * Exporte les commandes filtrées en CSV.
     * GET /api/admin/orders/export
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $request->validate([
            'status'     => 'nullable|string',
            'date_from'  => 'nullable|date',
            'date_to'    => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = Order::with([
            'user:id,first_name,last_name,email',
            'shippingAddress:id,city,phone',
        ]);

        if ($request->status) $query->where('status', $request->status);
        if ($request->date_from) $query->whereDate('created_at', '>=', $request->date_from);
        if ($request->date_to)   $query->whereDate('created_at', '<=', $request->date_to);

        $orders = $query->orderBy('created_at', 'desc')->get();

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="commandes_' . now()->format('Y-m-d') . '.csv"',
        ];

        return response()->streamDownload(function () use ($orders) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 pour Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'N° Commande', 'Client', 'Email', 'Téléphone',
                'Ville', 'Sous-total (DA)', 'Livraison (DA)',
                'Remise (DA)', 'Total TTC (DA)', 'Statut',
                'Paiement', 'Date commande',
            ], ';');

            foreach ($orders as $o) {
                fputcsv($out, [
                    $o->order_number,
                    $o->user?->full_name ?? 'Invité',
                    $o->user?->email ?? '',
                    $o->shippingAddress?->phone ?? '',
                    $o->shippingAddress?->city ?? '',
                    number_format((float)$o->subtotal, 2, '.', ''),
                    number_format((float)$o->delivery_cost, 2, '.', ''),
                    number_format((float)$o->discount_amount, 2, '.', ''),
                    number_format((float)$o->total_ttc, 2, '.', ''),
                    $o->status,
                    $o->payment_method,
                    $o->created_at->format('d/m/Y H:i'),
                ], ';');
            }

            fclose($out);
        }, 'commandes_' . now()->format('Y-m-d') . '.csv', $headers);
    }

    // ── Helpers privés ────────────────────────────────────────

    private function formatOrder(Order $order): array
    {
        $address = $order->shippingAddress;

        return [
            'id'             => $order->id,
            'order_number'   => $order->order_number,
            'client'         => $order->user?->full_name ?? 'Invité',
            'email'          => $order->user?->email ?? null,
            'phone'          => $address?->phone ?? null,
            'city'           => $address?->city ?? null,
            'items_count'    => $order->items->sum('quantity'),
            'items_preview'  => $order->items->take(3)->map(fn($i) => [
                'name'     => $i->product_name,
                'quantity' => $i->quantity,
            ])->values(),
            'subtotal'       => (float) $order->subtotal,
            'delivery_cost'  => (float) $order->delivery_cost,
            'total_ttc'      => (float) $order->total_ttc,
            'status'         => $order->status,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'created_at'     => $order->created_at->toIso8601String(),
            'updated_at'     => $order->updated_at->toIso8601String(),
        ];
    }

    private function formatOrderDetail(Order $order): array
    {
        $base = $this->formatOrder($order);

        $base['address']  = $order->shippingAddress ? [
            'full_name'   => $order->shippingAddress->full_name,
            'address'     => $order->shippingAddress->address,
            'postal_code' => $order->shippingAddress->postal_code,
            'city'        => $order->shippingAddress->city,
            'phone'       => $order->shippingAddress->phone,
        ] : null;

        $base['delivery_method'] = $order->deliveryMethod ? [
            'id'    => $order->deliveryMethod->id,
            'name'  => $order->deliveryMethod->name,
            'label' => $order->deliveryMethod->label,
        ] : null;

        $base['items'] = $order->items->map(fn($i) => [
            'id'            => $i->id,
            'product_id'    => $i->product_id,
            'product_slug'  => $i->product?->slug ?? null,
            'product_name'  => $i->product_name,
            'product_brand' => $i->product_brand,
            'unit_price'    => (float) $i->unit_price,
            'quantity'      => (int) $i->quantity,
            'subtotal'      => (float) $i->subtotal,
        ])->values();

        $base['status_history'] = $order->statusHistory
            ->sortByDesc('created_at')
            ->map(fn($h) => [
                'id'           => $h->id,
                'status'       => $h->status,
                'note'         => $h->note,
                'created_by'   => $h->createdBy ? [
                    'id'       => $h->createdBy->id,
                    'name'     => $h->createdBy->full_name,
                ] : null,
                'created_at'   => $h->created_at?->toIso8601String(),
            ])->values();

        $base['promo_code']         = $order->promoCode?->code;
        $base['discount_amount']    = (float) $order->discount_amount;
        $base['notes']              = $order->notes;
        $base['estimated_delivery'] = $order->estimated_delivery?->format('Y-m-d');
        $base['paid_at']            = $order->paid_at?->toIso8601String();
        $base['next_statuses']      = $this->getAllowedTransitions($order->status);

        return $base;
    }

    private function getAllowedTransitions(string $status): array
    {
        $transitions = [
            'pending'    => ['confirmed', 'cancelled'],
            'confirmed'  => ['processing', 'cancelled'],
            'processing' => ['shipped', 'cancelled'],
            'preparing'  => ['shipped', 'cancelled'],
            'shipped'    => ['delivered', 'returned', 'cancelled'],
            'delivered'  => ['returned'],
        ];

        return $transitions[$status] ?? [];
    }

    private function normalizeStatus(string $status): string
    {
        return $status === 'preparing' ? 'processing' : $status;
    }

    private function getAutoOrderNote(string $oldStatus, string $newStatus): ?string
    {
        if ($oldStatus === 'shipped' && $newStatus === 'cancelled') {
            return 'Client absent lors de la livraison.';
        }

        if ($oldStatus === 'shipped' && $newStatus === 'returned') {
            return 'Refuse a la livraison.';
        }

        return null;
    }

    private function shouldAutoReturn(string $oldStatus, string $newStatus): bool
    {
        return $oldStatus === 'shipped' && in_array($newStatus, ['returned', 'cancelled']);
    }

    private function maybeCreateAutoReturn(Order $order, string $oldStatus, string $newStatus, ?string $note, int $adminId): void
    {
        if (! $this->shouldAutoReturn($oldStatus, $newStatus)) {
            return;
        }

        $reasonCode = $newStatus === 'cancelled' ? 'customer_absent' : 'refused_delivery';
        $reason = ReturnReason::where('code', $reasonCode)->first();

        if (! $reason) {
            return;
        }

        $exists = ProductReturn::query()
            ->where('order_id', $order->id)
            ->whereNotIn('status', ['rejected'])
            ->exists();

        if ($exists) {
            return;
        }

        $order->loadMissing('items.product');

        $return = ProductReturn::create([
            'return_number' => ProductReturn::generateNumber(),
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'reason_id' => $reason->id,
            'reason_detail' => $note ?: $reason->label,
            'refund_amount' => 0,
            'refund_method' => null,
            'status' => 'pending',
            'admin_notes' => $note,
            'photos_count' => 0,
        ]);

        foreach ($order->items as $item) {
            ReturnItem::create([
                'return_id' => $return->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'sku' => $item->product?->sku ?? '',
                'unit_price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
            ]);
        }

        ReturnStatusHistory::create([
            'return_id' => $return->id,
            'status' => 'pending',
            'note' => $note ?: 'Retour cree automatiquement.',
            'created_by' => $adminId,
            'created_at' => now(),
        ]);
    }
}

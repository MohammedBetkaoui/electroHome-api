<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderStatusHistory;
use App\Models\ProductReturn;
use App\Models\ReturnItem;
use App\Models\ReturnPhoto;
use App\Models\ReturnStatusHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReturnController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:pending,approved,pickup,received,inspecting,refunded,rejected',
            'reason' => 'nullable|integer|exists:return_reasons,id',
            'sort_by' => 'nullable|string|in:created_at,refund_amount,status',
            'sort_dir' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);

        $query = ProductReturn::query()->with([
            'reason:id,code,label',
            'user:id,first_name,last_name,email',
            'order:id,order_number,shipping_address_id',
            'order.shippingAddress:id,first_name,last_name,address,city,phone',
            'items.product.mainImage',
        ]);

        if ($search = $request->search) {
            $query->where(function ($q) use ($search) {
                $q->where('return_number', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->whereRaw(
                        "CONCAT(first_name, ' ', last_name) LIKE ?",
                        ["%{$search}%"]
                    ))
                    ->orWhereHas('order.shippingAddress', fn ($a) => $a->where('phone', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->status) {
            $query->where('status', $status);
        }

        if ($reason = $request->reason) {
            $query->where('reason_id', (int) $reason);
        }

        $sortBy = $request->input('sort_by', 'created_at');
        $sortDir = $request->input('sort_dir', 'desc');
        $query->orderBy($sortBy, $sortDir);

        $perPage = $request->input('per_page', 30);
        $returns = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $returns->map(fn (ProductReturn $return) => $this->formatReturn($return)),
            'meta' => [
                'total' => $returns->total(),
                'per_page' => $returns->perPage(),
                'current_page' => $returns->currentPage(),
                'last_page' => $returns->lastPage(),
            ],
        ]);
    }

    public function show(ProductReturn $return): JsonResponse
    {
        $return->load([
            'reason:id,code,label',
            'user:id,first_name,last_name,email',
            'order.shippingAddress',
            'items.product.mainImage',
            'photos:id,return_id,file_path,uploaded_at',
            'statusHistory.createdBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatReturnDetail($return),
        ]);
    }

    public function updateStatus(Request $request, ProductReturn $return): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in(['pending', 'approved', 'pickup', 'received', 'inspecting', 'refunded', 'rejected']),
            ],
            'note' => 'nullable|string|max:500',
            'refund_amount' => 'nullable|numeric|min:0',
            'refund_method' => 'nullable|string|max:100',
        ]);

        $newStatus = $validated['status'];
        $allowed = $this->getAllowedTransitions($return->status);

        if (! in_array($newStatus, $allowed)) {
            return response()->json([
                'status' => 'error',
                'message' => "Transition invalide : {$return->status} -> {$newStatus}.",
            ], 422);
        }

        DB::transaction(function () use ($return, $validated, $newStatus, $request) {
            $update = ['status' => $newStatus];

            if (array_key_exists('refund_amount', $validated)) {
                $update['refund_amount'] = $validated['refund_amount'];
            }

            if (array_key_exists('refund_method', $validated)) {
                $update['refund_method'] = $validated['refund_method'];
            }

            $return->update($update);

            ReturnStatusHistory::create([
                'return_id' => $return->id,
                'status' => $newStatus,
                'note' => $validated['note'] ?? null,
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);

            if ($newStatus === 'refunded' && $return->order) {
                $return->order->update(['status' => 'returned']);
                OrderStatusHistory::create([
                    'order_id' => $return->order->id,
                    'status' => 'returned',
                    'note' => 'Commande retournee suite a remboursement.',
                    'created_by' => $request->user()->id,
                ]);
            }
        });

        $return->refresh()->load([
            'reason:id,code,label',
            'user:id,first_name,last_name,email',
            'order.shippingAddress',
            'items.product.mainImage',
            'photos:id,return_id,file_path,uploaded_at',
            'statusHistory.createdBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Statut mis a jour avec succes.',
            'data' => $this->formatReturnDetail($return),
        ]);
    }

    public function updateNotes(Request $request, ProductReturn $return): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => 'nullable|string|max:2000',
        ]);

        $return->update([
            'admin_notes' => $validated['admin_notes'] ?? null,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Notes mises a jour.',
            'data' => [
                'adminNotes' => $return->admin_notes,
            ],
        ]);
    }

    private function formatReturn(ProductReturn $return): array
    {
        $address = $return->order?->shippingAddress;

        return [
            'returnId' => $return->id,
            'id' => $return->return_number,
            'orderId' => $return->order?->order_number,
            'orderDbId' => $return->order_id,
            'client' => $return->user?->full_name ?? 'Invité',
            'email' => $return->user?->email,
            'phone' => $address?->phone,
            'address' => $address?->address,
            'wilaya' => $address?->city,
            'items' => $return->items->map(fn (ReturnItem $item) => [
                'name' => $item->product_name,
                'sku' => $item->sku,
                'image' => $item->product?->mainImage
                    ? asset('storage/' . $item->product->mainImage->url)
                    : null,
                'price' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
            ])->values(),
            'reason' => $return->reason?->code,
            'reasonLabel' => $return->reason?->label,
            'reasonDetail' => $return->reason_detail,
            'status' => $return->status,
            'refundAmount' => (float) $return->refund_amount,
            'refundMethod' => $return->refund_method,
            'createdAt' => $return->created_at?->toIso8601String(),
            'updatedAt' => $return->updated_at?->toIso8601String(),
            'photos' => (int) $return->photos_count,
            'adminNotes' => $return->admin_notes,
        ];
    }

    private function formatReturnDetail(ProductReturn $return): array
    {
        return array_merge($this->formatReturn($return), [
            'statusHistory' => $return->statusHistory
                ->sortByDesc('created_at')
                ->map(fn (ReturnStatusHistory $history) => [
                    'status' => $history->status,
                    'note' => $history->note,
                    'createdAt' => $history->created_at?->toIso8601String(),
                    'createdBy' => $history->createdBy ? [
                        'id' => $history->createdBy->id,
                        'name' => $history->createdBy->full_name,
                    ] : null,
                ])
                ->values(),
            'photosList' => $return->photos->map(fn (ReturnPhoto $photo) => [
                'id' => $photo->id,
                'url' => asset('storage/' . $photo->file_path),
                'uploadedAt' => $photo->uploaded_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    private function getAllowedTransitions(string $status): array
    {
        $transitions = [
            'pending' => ['approved', 'rejected'],
            'approved' => ['pickup'],
            'pickup' => ['received'],
            'received' => ['inspecting'],
            'inspecting' => ['refunded', 'rejected'],
        ];

        return $transitions[$status] ?? [];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductReturn;
use App\Models\ReturnItem;
use App\Models\ReturnPhoto;
use App\Models\ReturnReason;
use App\Models\ReturnStatusHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReturnController extends Controller
{
    public function reasons(): JsonResponse
    {
        $reasons = ReturnReason::query()
            ->whereNotIn('code', ['refused_delivery', 'customer_absent'])
            ->orderBy('id')
            ->get()
            ->map(fn (ReturnReason $reason) => [
                'id' => $reason->id,
                'code' => $reason->code,
                'label' => $reason->label,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $reasons,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $returns = ProductReturn::query()
            ->with([
                'reason:id,code,label',
                'order:id,order_number',
                'items:id,return_id,product_name,sku,unit_price,quantity',
            ])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ProductReturn $return) => $this->formatReturn($return))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $returns,
        ]);
    }

    public function show(Request $request, ProductReturn $return): JsonResponse
    {
        if ($return->user_id !== $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Retour introuvable.',
            ], 404);
        }

        $return->load([
            'reason:id,code,label',
            'order:id,order_number',
            'items.product:id,sku',
            'photos:id,return_id,file_path,uploaded_at',
            'statusHistory.createdBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatReturnDetail($return),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => 'required|integer|exists:orders,id',
            'reason_id' => 'required|integer|exists:return_reasons,id',
            'reason_detail' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|min:1',
            'photos' => 'nullable|array|max:6',
            'photos.*' => 'image|max:3072',
        ]);

        $order = Order::with(['items.product'])->findOrFail((int) $validated['order_id']);
        $user = $request->user();

        if ($order->user_id !== $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Commande introuvable.',
            ], 404);
        }

        if ($order->status !== 'delivered') {
            return response()->json([
                'status' => 'error',
                'message' => 'La commande doit etre livree pour demander un retour.',
            ], 422);
        }

        $existing = ProductReturn::query()
            ->where('order_id', $order->id)
            ->where('user_id', $user->id)
            ->whereNotIn('status', ['rejected'])
            ->exists();

        if ($existing) {
            return response()->json([
                'status' => 'error',
                'message' => 'Une demande de retour est deja en cours pour cette commande.',
            ], 422);
        }

        $orderItems = $order->items->keyBy('product_id');
        $errors = [];
        $itemsPayload = [];
        $refundTotal = 0.0;

        foreach ($validated['items'] as $index => $item) {
            $productId = (int) $item['product_id'];
            $quantity = (int) $item['quantity'];

            $orderItem = $orderItems->get($productId);

            if (! $orderItem) {
                $errors["items.{$index}.product_id"] = ['Produit introuvable dans la commande.'];
                continue;
            }

            if ($quantity > (int) $orderItem->quantity) {
                $errors["items.{$index}.quantity"] = ['Quantite invalide pour cet article.'];
                continue;
            }

            $unitPrice = (float) $orderItem->unit_price;

            $itemsPayload[] = [
                'product_id' => $productId,
                'product_name' => $orderItem->product_name,
                'sku' => $orderItem->product?->sku ?? '',
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
            ];

            $refundTotal += $unitPrice * $quantity;
        }

        if (! empty($errors)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Donnees invalides.',
                'errors' => $errors,
            ], 422);
        }

        $return = DB::transaction(function () use ($validated, $user, $itemsPayload, $refundTotal, $request, $order) {
            $return = ProductReturn::create([
                'return_number' => ProductReturn::generateNumber(),
                'order_id' => $order->id,
                'user_id' => $user->id,
                'reason_id' => (int) $validated['reason_id'],
                'reason_detail' => $validated['reason_detail'] ?? null,
                'refund_amount' => $refundTotal,
                'refund_method' => null,
                'status' => 'pending',
                'admin_notes' => null,
                'photos_count' => 0,
            ]);

            foreach ($itemsPayload as $payload) {
                ReturnItem::create(array_merge($payload, ['return_id' => $return->id]));
            }

            $photoCount = $this->storePhotos($return, $request->file('photos', []));

            if ($photoCount > 0) {
                $return->update(['photos_count' => $photoCount]);
            }

            ReturnStatusHistory::create([
                'return_id' => $return->id,
                'status' => 'pending',
                'note' => 'Demande de retour creee.',
                'created_by' => $user->id,
                'created_at' => now(),
            ]);

            return $return;
        });

        $return->load([
            'reason:id,code,label',
            'order:id,order_number',
            'items.product:id,sku',
            'photos:id,return_id,file_path,uploaded_at',
            'statusHistory.createdBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Demande de retour envoyee.',
            'data' => $this->formatReturnDetail($return),
        ], 201);
    }

    private function storePhotos(ProductReturn $return, array $files): int
    {
        $count = 0;

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $file->store('returns', 'public');

            ReturnPhoto::create([
                'return_id' => $return->id,
                'file_path' => $path,
                'uploaded_at' => now(),
            ]);

            $count += 1;
        }

        return $count;
    }

    private function formatReturn(ProductReturn $return): array
    {
        return [
            'id' => $return->id,
            'returnNumber' => $return->return_number,
            'orderId' => $return->order_id,
            'orderNumber' => $return->order?->order_number,
            'status' => $return->status,
            'reason' => $return->reason?->code,
            'reasonLabel' => $return->reason?->label,
            'refundAmount' => (float) $return->refund_amount,
            'refundMethod' => $return->refund_method,
            'photos' => (int) $return->photos_count,
            'createdAt' => $return->created_at?->toIso8601String(),
            'updatedAt' => $return->updated_at?->toIso8601String(),
            'items' => $return->items->map(fn (ReturnItem $item) => [
                'name' => $item->product_name,
                'sku' => $item->sku,
                'unitPrice' => (float) $item->unit_price,
                'quantity' => (int) $item->quantity,
            ])->values(),
        ];
    }

    private function formatReturnDetail(ProductReturn $return): array
    {
        return array_merge($this->formatReturn($return), [
            'reasonDetail' => $return->reason_detail,
            'adminNotes' => $return->admin_notes,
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
}

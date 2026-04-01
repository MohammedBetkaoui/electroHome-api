<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\PreviewOrderRequest;
use App\Models\DeliveryMethod;
use App\Models\ShippingAddress;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService
    ) {}

    public function options(): JsonResponse
    {
        $rule = DB::table('delivery_rules')->first();

        $deliveryMethods = DeliveryMethod::query()
            ->where('is_active', 1)
            ->orderBy('id')
            ->get()
            ->map(fn (DeliveryMethod $method) => [
                'id' => $method->id,
                'name' => $method->name,
                'label' => $method->label,
                'description' => $method->description,
                'price' => (float) $method->price,
                'delay_min' => (int) $method->delay_min,
                'delay_max' => (int) $method->delay_max,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'delivery_methods' => $deliveryMethods,
                'delivery_rules' => [
                    'free_threshold' => $rule ? (float) $rule->free_threshold : 70000.0,
                    'standard_fee' => $rule ? (float) $rule->standard_fee : 4000.0,
                ],
                'payment_methods' => [
                    [
                        'value' => 'cash_on_delivery',
                        'label' => 'Paiement a la livraison',
                        'description' => 'Vous payez en especes a la reception de votre commande.',
                    ],
                ],
            ],
        ]);
    }

    public function preview(PreviewOrderRequest $request): JsonResponse
    {
        if ($request->user() && ($request->user()->isAdmin() || $request->user()->role?->name === 'admin')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Les administrateurs ne sont pas autorisés à passer des commandes.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->orderService->preview($request->validated()),
        ]);
    }

    public function addresses(Request $request): JsonResponse
    {
        $addresses = ShippingAddress::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ShippingAddress $address) => [
                'id' => $address->id,
                'first_name' => $address->first_name,
                'last_name' => $address->last_name,
                'full_name' => $address->full_name,
                'address' => $address->address,
                'postal_code' => $address->postal_code,
                'city' => $address->city,
                'wilaya_id' => $address->wilaya_id,
                'phone' => $address->phone,
                'is_default' => (bool) $address->is_default,
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $addresses,
        ]);
    }
}

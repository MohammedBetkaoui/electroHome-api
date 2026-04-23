<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\PreviewOrderRequest;
use App\Models\DeliveryMethod;
use App\Models\ShippingAddress;
use App\Models\WeightPricing;
use App\Models\Wilaya;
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

        $wilayas = Wilaya::where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Wilaya $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'delivery_price' => $w->delivery_price,
                'delivery_price_agency' => $w->delivery_price_agency,
            ])
            ->values();

        $weightPricings = WeightPricing::orderBy('max_weight_kg')
            ->get()
            ->map(fn (WeightPricing $t) => [
                'id' => $t->id,
                'max_weight_kg' => $t->max_weight_kg,
                'price' => $t->price,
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
                'wilayas' => $wilayas,
                'weight_pricings' => $weightPricings,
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
            ->with('wilaya:id,name')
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
                'wilaya_name' => $address->wilaya?->name,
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

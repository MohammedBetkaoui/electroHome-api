<?php

namespace App\Services\Order;

use App\Http\Requests\Order\StoreOrderRequest;
use App\Models\DeliveryMethod;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\ShippingAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function preview(array $payload): array
    {
        $checkout = $this->buildCheckoutSummary(
            (int) $payload['delivery_method_id'],
            $payload['items'],
            $payload['promo_code'] ?? null
        );

        return [
            'items_count' => array_sum(array_map(fn ($item) => $item['quantity'], $checkout['cartItems'])),
            'subtotal' => $checkout['subtotal'],
            'delivery_cost' => $checkout['deliveryCost'],
            'discount_amount' => $checkout['discountAmount'],
            'total_ttc' => $checkout['totalTtc'],
            'promo_code' => $checkout['promoCode']?->code,
            'delivery_method' => [
                'id' => $checkout['deliveryMethod']->id,
                'name' => $checkout['deliveryMethod']->name,
                'label' => $checkout['deliveryMethod']->label,
                'description' => $checkout['deliveryMethod']->description,
                'delay_min' => (int) $checkout['deliveryMethod']->delay_min,
                'delay_max' => (int) $checkout['deliveryMethod']->delay_max,
            ],
        ];
    }

    /**
     * Cree une nouvelle commande en validant stock, prix et promo.
     *
     * @throws \Illuminate\Validation\ValidationException
     * @throws \Throwable
     */
    public function createOrder(StoreOrderRequest $request, User $user): Order
    {
        return DB::transaction(function () use ($request, $user) {
            $shippingAddress = $this->resolveShippingAddress($request, $user);

            $checkout = $this->buildCheckoutSummary(
                (int) $request->delivery_method_id,
                $request->items,
                $request->promo_code
            );

            /** @var DeliveryMethod $deliveryMethod */
            $deliveryMethod = $checkout['deliveryMethod'];
            $cartItems = $checkout['cartItems'];
            $subtotal = $checkout['subtotal'];
            $deliveryCost = $checkout['deliveryCost'];
            $discountAmount = $checkout['discountAmount'];
            $promoCodeId = $checkout['promoCodeId'];
            $totalTtc = $checkout['totalTtc'];

            $order = Order::create([
                'user_id' => $user->id,
                'shipping_address_id' => $shippingAddress->id,
                'delivery_method_id' => $deliveryMethod->id,
                'subtotal' => $subtotal,
                'delivery_cost' => $deliveryCost,
                'discount_amount' => $discountAmount,
                'total_ttc' => $totalTtc,
                'promo_code_id' => $promoCodeId,
                'payment_method' => $request->payment_method,
                'payment_status' => 'pending',
                'status' => 'pending',
                'notes' => $request->notes,
                'estimated_delivery' => now()->addDays(($deliveryMethod->delay_min ?? 1) + 1),
            ]);

            foreach ($cartItems as $item) {
                /** @var Product $product */
                $product = $item['product'];

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_brand' => $product->brand?->name ?? '',
                    'unit_price' => (float) $product->price,
                    'quantity' => $item['quantity'],
                    'subtotal' => (float) $product->price * $item['quantity'],
                ]);

                $product->decrement('stock', $item['quantity']);

                if ($product->fresh()->stock <= 0) {
                    $product->update(['status' => 'outofstock']);
                }
            }

            if ($promoCodeId) {
                PromoCode::where('id', $promoCodeId)->increment('used_count');
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => 'pending',
                'note' => 'Commande creee.',
                'created_by' => $user->id,
            ]);

            Log::info('Nouvelle commande creee', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'user_id' => $user->id,
                'total' => $totalTtc,
            ]);

            return $order->load(['items', 'shippingAddress', 'deliveryMethod']);
        });
    }

    private function resolveShippingAddress(StoreOrderRequest $request, User $user): ShippingAddress
    {
        if ($request->shipping_address_id) {
            $address = ShippingAddress::findOrFail($request->shipping_address_id);

            if ($address->user_id && $address->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'shipping_address_id' => ['Adresse de livraison non autorisee.'],
                ]);
            }

            return $address;
        }

        $addressData = $request->input('address');

        return ShippingAddress::create([
            'user_id' => $user->id,
            'first_name' => $addressData['first_name'],
            'last_name' => $addressData['last_name'],
            'address' => $addressData['address'],
            'city' => $addressData['city'],
            'phone' => $addressData['phone'],
            'postal_code' => $addressData['postal_code'] ?? null,
            'wilaya_id' => $addressData['wilaya_id'] ?? null,
            'is_default' => $addressData['save'] ?? false,
        ]);
    }

    /**
     * @return array<int, array{product: Product, quantity: int}>
     *
     * @throws ValidationException
     */
    private function resolveCartItems(array $items): array
    {
        $productIds = array_column($items, 'product_id');
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $resolved = [];
        $errors = [];

        foreach ($items as $index => $item) {
            $productId = $item['product_id'];
            $quantity = (int) $item['quantity'];

            /** @var Product|null $product */
            $product = $products->get($productId);

            if (! $product) {
                $errors["items.{$index}.product_id"] = ['Produit introuvable.'];
                continue;
            }

            if ($product->status !== 'active') {
                $errors["items.{$index}.product_id"] = ["Le produit \"{$product->name}\" n'est plus disponible."];
                continue;
            }

            if ($product->stock < $quantity) {
                $errors["items.{$index}.quantity"] = [
                    "Stock insuffisant pour \"{$product->name}\". Disponible : {$product->stock}.",
                ];
                continue;
            }

            $resolved[] = ['product' => $product, 'quantity' => $quantity];
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return $resolved;
    }

    private function calculateSubtotal(array $cartItems): float
    {
        return array_reduce(
            $cartItems,
            fn ($carry, $item) => $carry + ((float) $item['product']->price * $item['quantity']),
            0.0
        );
    }

    private function calculateDeliveryCost(DeliveryMethod $method, float $subtotal): float
    {
        $rule = $this->getDeliveryRule();
        $freeThreshold = $rule ? (float) $rule->free_threshold : 70000.0;

        if ($subtotal >= $freeThreshold && $method->name === 'standard') {
            return 0.0;
        }

        if ($method->name === 'standard') {
            return $rule ? (float) $rule->standard_fee : 4000.0;
        }

        return (float) $method->price;
    }

    /**
     * @return array{float, int, PromoCode}
     *
     * @throws ValidationException
     */
    private function applyPromoCode(string $code, float $subtotal): array
    {
        $promo = PromoCode::where('code', strtoupper(trim($code)))->first();

        if (! $promo || ! $promo->isValid()) {
            throw ValidationException::withMessages([
                'promo_code' => ['Code promo invalide ou expire.'],
            ]);
        }

        $discount = $promo->calculateDiscount($subtotal);

        if ($discount <= 0) {
            throw ValidationException::withMessages([
                'promo_code' => [
                    'Le code promo necessite un minimum de commande de '
                    . number_format((float) $promo->min_order, 0, ',', ' ')
                    . ' DA.',
                ],
            ]);
        }

        return [$discount, $promo->id, $promo];
    }

    private function resolveDeliveryMethod(int $deliveryMethodId): DeliveryMethod
    {
        $deliveryMethod = DeliveryMethod::findOrFail($deliveryMethodId);

        if (! $deliveryMethod->is_active) {
            throw ValidationException::withMessages([
                'delivery_method_id' => ['Cette methode de livraison n\'est pas disponible.'],
            ]);
        }

        return $deliveryMethod;
    }

    private function buildCheckoutSummary(int $deliveryMethodId, array $items, ?string $promoCode = null): array
    {
        $deliveryMethod = $this->resolveDeliveryMethod($deliveryMethodId);
        $cartItems = $this->resolveCartItems($items);
        $subtotal = $this->calculateSubtotal($cartItems);
        $deliveryCost = $this->calculateDeliveryCost($deliveryMethod, $subtotal);
        $discountAmount = 0.0;
        $promoCodeId = null;
        $resolvedPromoCode = null;

        if ($promoCode) {
            [$discountAmount, $promoCodeId, $resolvedPromoCode] = $this->applyPromoCode($promoCode, $subtotal);
        }

        return [
            'deliveryMethod' => $deliveryMethod,
            'cartItems' => $cartItems,
            'subtotal' => $subtotal,
            'deliveryCost' => $deliveryCost,
            'discountAmount' => $discountAmount,
            'promoCodeId' => $promoCodeId,
            'promoCode' => $resolvedPromoCode,
            'totalTtc' => $subtotal + $deliveryCost - $discountAmount,
        ];
    }

    private function getDeliveryRule(): ?object
    {
        return DB::table('delivery_rules')->first();
    }
}

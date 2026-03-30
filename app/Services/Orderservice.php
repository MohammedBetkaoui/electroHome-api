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
    /**
     * Crée une nouvelle commande en validant stock, prix et promo.
     *
     * @throws \Illuminate\Validation\ValidationException
     * @throws \Throwable
     */
    public function createOrder(StoreOrderRequest $request, User $user): Order
    {
        return DB::transaction(function () use ($request, $user) {

            // 1. Résoudre l'adresse de livraison
            $shippingAddress = $this->resolveShippingAddress($request, $user);

            // 2. Méthode de livraison
            $deliveryMethod = DeliveryMethod::findOrFail($request->delivery_method_id);
            if (! $deliveryMethod->is_active) {
                throw ValidationException::withMessages([
                    'delivery_method_id' => ['Cette méthode de livraison n\'est pas disponible.'],
                ]);
            }

            // 3. Charger et valider les produits
            $cartItems = $this->resolveCartItems($request->items);

            // 4. Calculer les totaux
            $subtotal       = $this->calculateSubtotal($cartItems);
            $deliveryCost   = $this->calculateDeliveryCost($deliveryMethod, $subtotal);
            $discountAmount = 0.0;
            $promoCodeId    = null;

            // 5. Appliquer le code promo (si fourni)
            if ($request->promo_code) {
                [$discountAmount, $promoCodeId] = $this->applyPromoCode(
                    $request->promo_code,
                    $subtotal
                );
            }

            $totalTtc = $subtotal + $deliveryCost - $discountAmount;

            // 6. Créer la commande (order_number généré par trigger SQL)
            $order = Order::create([
                'user_id'             => $user->id,
                'shipping_address_id' => $shippingAddress->id,
                'delivery_method_id'  => $deliveryMethod->id,
                'subtotal'            => $subtotal,
                'delivery_cost'       => $deliveryCost,
                'discount_amount'     => $discountAmount,
                'total_ttc'           => $totalTtc,
                'promo_code_id'       => $promoCodeId,
                'payment_method'      => $request->payment_method,
                'payment_status'      => 'pending',
                'status'              => 'pending',
                'notes'               => $request->notes,
                'estimated_delivery'  => now()->addDays(
                    ($deliveryMethod->delay_min ?? 1) + 1
                ),
            ]);

            // 7. Créer les articles de commande + décrémenter le stock
            foreach ($cartItems as $item) {
                /** @var Product $product */
                $product = $item['product'];

                OrderItem::create([
                    'order_id'      => $order->id,
                    'product_id'    => $product->id,
                    'product_name'  => $product->name,
                    'product_brand' => $product->brand?->name ?? '',
                    'unit_price'    => (float) $product->price,
                    'quantity'      => $item['quantity'],
                    'subtotal'      => (float) $product->price * $item['quantity'],
                ]);

                // Décrémenter le stock
                $product->decrement('stock', $item['quantity']);

                // Mettre à jour le statut si rupture
                if ($product->fresh()->stock <= 0) {
                    $product->update(['status' => 'outofstock']);
                }
            }

            // 8. Incrémenter l'utilisation du code promo
            if ($promoCodeId) {
                PromoCode::where('id', $promoCodeId)->increment('used_count');
            }

            // 9. Historique du statut initial
            OrderStatusHistory::create([
                'order_id'   => $order->id,
                'status'     => 'pending',
                'note'       => 'Commande créée.',
                'created_by' => $user->id,
            ]);

            Log::info("Nouvelle commande créée", [
                'order_id'     => $order->id,
                'order_number' => $order->order_number,
                'user_id'      => $user->id,
                'total'        => $totalTtc,
            ]);

            return $order->load(['items', 'shippingAddress', 'deliveryMethod']);
        });
    }

    // ── Private helpers ───────────────────────────────────────

    private function resolveShippingAddress(StoreOrderRequest $request, User $user): ShippingAddress
    {
        // Adresse existante
        if ($request->shipping_address_id) {
            $address = ShippingAddress::findOrFail($request->shipping_address_id);
            // Vérifier que l'adresse appartient bien à l'utilisateur
            if ($address->user_id && $address->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'shipping_address_id' => ['Adresse de livraison non autorisée.'],
                ]);
            }
            return $address;
        }

        // Créer une nouvelle adresse
        $addressData = $request->input('address');
        $address = ShippingAddress::create([
            'user_id'     => $user->id,
            'first_name'  => $addressData['first_name'],
            'last_name'   => $addressData['last_name'],
            'address'     => $addressData['address'],
            'city'        => $addressData['city'],
            'phone'       => $addressData['phone'],
            'postal_code' => $addressData['postal_code'] ?? null,
            'wilaya_id'   => $addressData['wilaya_id'] ?? null,
            'is_default'  => $addressData['save'] ?? false,
        ]);

        return $address;
    }

    /**
     * Charge les produits, valide stock et statut.
     *
     * @return array<int, array{product: Product, quantity: int}>
     * @throws ValidationException
     */
    private function resolveCartItems(array $items): array
    {
        $productIds = array_column($items, 'product_id');
        $products   = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $resolved = [];
        $errors   = [];

        foreach ($items as $index => $item) {
            $productId = $item['product_id'];
            $quantity  = (int) $item['quantity'];

            /** @var Product|null $product */
            $product = $products->get($productId);

            if (! $product) {
                $errors["items.{$index}.product_id"] = ["Produit introuvable."];
                continue;
            }

            if ($product->status !== 'active') {
                $errors["items.{$index}.product_id"] = ["Le produit « {$product->name} » n'est plus disponible."];
                continue;
            }

            if ($product->stock < $quantity) {
                $errors["items.{$index}.quantity"] = [
                    "Stock insuffisant pour « {$product->name} ». Disponible : {$product->stock}."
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
        return array_reduce($cartItems, fn($carry, $item) =>
            $carry + ((float) $item['product']->price * $item['quantity']),
            0.0
        );
    }

    private function calculateDeliveryCost(DeliveryMethod $method, float $subtotal): float
    {
        // Livraison gratuite si le sous-total dépasse le seuil configuré
        $rule = DB::table('delivery_rules')->first();
        $freeThreshold = $rule ? (float) $rule->free_threshold : 70000.0;

        if ($subtotal >= $freeThreshold && $method->name === 'standard') {
            return 0.0;
        }

        return (float) $method->price;
    }

    /**
     * Applique un code promo et retourne [montant_remise, promo_code_id].
     *
     * @return array{float, int}
     * @throws ValidationException
     */
    private function applyPromoCode(string $code, float $subtotal): array
    {
        $promo = PromoCode::where('code', strtoupper(trim($code)))->first();

        if (! $promo || ! $promo->isValid()) {
            throw ValidationException::withMessages([
                'promo_code' => ['Code promo invalide ou expiré.'],
            ]);
        }

        $discount = $promo->calculateDiscount($subtotal);

        if ($discount <= 0) {
            throw ValidationException::withMessages([
                'promo_code' => [
                    "Le code promo nécessite un minimum de commande de "
                    . number_format((float)$promo->min_order, 0, ',', ' ') . " DA."
                ],
            ]);
        }

        return [$discount, $promo->id];
    }
}
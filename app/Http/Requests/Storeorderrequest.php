<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

/**
 * StoreOrderRequest — Validation pour créer une commande (checkout public)
 */
class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Auth gérée par le middleware sanctum en route
    }

    public function rules(): array
    {
        return [
            // Adresse de livraison (existante ou nouvelle)
            'shipping_address_id'    => 'nullable|integer|exists:shipping_addresses,id',

            // Si pas d'adresse existante → créer à la volée
            'address.first_name'     => 'required_without:shipping_address_id|string|max:50',
            'address.last_name'      => 'required_without:shipping_address_id|string|max:50',
            'address.address'        => 'required_without:shipping_address_id|string|max:255',
            'address.city'           => 'required_without:shipping_address_id|string|max:100',
            'address.phone'          => 'required_without:shipping_address_id|string|max:20',
            'address.postal_code'    => 'nullable|string|max:10',
            'address.wilaya_id'      => 'nullable|integer|exists:wilayas,id',
            'address.save'           => 'nullable|boolean',

            // Méthode de livraison
            'delivery_method_id'     => 'required|integer|exists:delivery_methods,id',

            // Articles du panier
            'items'                  => 'required|array|min:1',
            'items.*.product_id'     => 'required|integer|exists:products,id',
            'items.*.quantity'       => 'required|integer|min:1|max:99',

            // Code promo optionnel
            'promo_code'             => 'nullable|string|max:50',

            // Méthode de paiement
            'payment_method'         => 'required|string|in:cash_on_delivery',

            // Notes
            'notes'                  => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required'                 => 'Votre panier est vide.',
            'items.min'                      => 'Votre panier est vide.',
            'items.*.product_id.exists'      => 'Un produit du panier est introuvable.',
            'items.*.quantity.min'           => 'La quantité minimale est 1.',
            'delivery_method_id.exists'      => 'Méthode de livraison invalide.',
            'payment_method.in'              => 'Méthode de paiement non supportée.',
        ];
    }
}
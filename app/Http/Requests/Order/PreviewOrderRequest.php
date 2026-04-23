<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class PreviewOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'delivery_method_id' => 'nullable|integer|exists:delivery_methods,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1|max:99',
            'promo_code' => 'nullable|string|max:50',
            'wilaya_id' => 'nullable|integer|exists:wilayas,id',
            'delivery_type' => 'nullable|in:home,agency',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Votre panier est vide.',
            'items.min' => 'Votre panier est vide.',
            'items.*.product_id.exists' => 'Un produit du panier est introuvable.',
            'items.*.quantity.min' => 'La quantite minimale est 1.',
            'delivery_method_id.exists' => 'Methode de livraison invalide.',
        ];
    }
}

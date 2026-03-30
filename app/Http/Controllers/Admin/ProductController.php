<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    /**
     * Lister les produits (Admin) avec pagination
     */
    public function index(): JsonResponse
    {
        // On charge les relations pour avoir le nom de marque et categorie + image principale
        $products = Product::with(['brand:id,name', 'category:id,name', 'mainImage'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'slug' => $product->slug,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'brand_id' => $product->brand_id,
                    'category_id' => $product->category_id,
                    'brand' => $product->brand?->name,
                    'category' => $product->category?->name,
                    'price' => (float) $product->price,
                    'oldPrice' => $product->old_price ? (float) $product->old_price : null,
                    'stock' => (int) $product->stock,
                    'status' => $product->status,
                    // Si on a une image locale, on génère l'URL complète
                    'image' => $product->mainImage 
                                ? asset('storage/' . $product->mainImage->url) 
                                : null,
                    'energy' => $product->energy_class,
                    'specs' => $product->specs,
                    'description' => $product->description,
                    'createdAt' => $product->created_at ? $product->created_at->format('Y-m-d') : null,
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $products
        ]);
    }

    /**
     * Stocker un nouveau produit
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:50|unique:products,sku',
            'brand_id' => 'required|integer|exists:brands,id',
            'category_id' => 'required|integer|exists:categories,id',
            'price' => 'required|numeric|min:0',
            'oldPrice' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'status' => 'required|in:active,draft,outofstock',
            'energy' => 'nullable|string|max:10',
            'specs' => 'nullable|string',
            'description' => 'nullable|string',
            'image_file' => 'nullable|image|max:2048', // Validation de l'image (2MB max)
        ]);

        $product = Product::create([
            'slug' => Str::slug($validated['name']) . '-' . uniqid(),
            'name' => $validated['name'],
            'sku' => $validated['sku'],
            'brand_id' => $validated['brand_id'],
            'category_id' => $validated['category_id'],
            'price' => $validated['price'],
            'old_price' => $validated['oldPrice'] ?? null,
            'stock' => $validated['stock'],
            'status' => $validated['status'],
            'energy_class' => $validated['energy'] ?? null,
            'specs' => $validated['specs'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        // Gestion de l'upload d'image
        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('products', 'public');
            ProductImage::create([
                'product_id' => $product->id,
                'url' => $path,
                'position' => 0,
                'is_main' => 1
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Produit ajouté avec succès'
        ], 201);
    }

    /**
     * Mettre à jour un produit
     */
    public function update(Request $request, $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:50|unique:products,sku,' . $product->id,
            'brand_id' => 'required|integer|exists:brands,id',
            'category_id' => 'required|integer|exists:categories,id',
            'price' => 'required|numeric|min:0',
            'oldPrice' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'status' => 'required|in:active,draft,outofstock',
            'energy' => 'nullable|string|max:10',
            'specs' => 'nullable|string',
            'description' => 'nullable|string',
            'image_file' => 'nullable|image|max:2048',
        ]);

        $product->update([
            'name' => $validated['name'],
            'slug' => $product->name !== $validated['name'] ? Str::slug($validated['name']) . '-' . Str::random(5) : $product->slug,
            'sku' => $validated['sku'],
            'brand_id' => $validated['brand_id'],
            'category_id' => $validated['category_id'],
            'price' => $validated['price'],
            'old_price' => $validated['oldPrice'] ?? null,
            'stock' => $validated['stock'],
            'status' => $validated['status'],
            'energy_class' => $validated['energy'] ?? null,
            'specs' => $validated['specs'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        // Si une nouvelle image est envoyée, on supprime l'ancienne et on upload la nouvelle
        if ($request->hasFile('image_file')) {
            $oldMain = call_user_func([$product, 'mainImage'])->first();
            if ($oldMain && method_exists($oldMain, 'delete')) {
                Storage::disk('public')->delete($oldMain->url);
                $oldMain->delete();
            }

            $path = $request->file('image_file')->store('products', 'public');
            ProductImage::create([
                'product_id' => $product->id,
                'url' => $path,
                'position' => 0,
                'is_main' => 1
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Produit mis à jour avec succès'
        ]);
    }

    /**
     * Supprimer un produit
     */
    public function destroy($id): JsonResponse
    {
        $product = Product::findOrFail($id);

        // Supprimer toutes les images liées du stockage
        $images = ProductImage::where('product_id', $product->id)->get();
        foreach ($images as $img) {
            /** @var ProductImage $img */
            Storage::disk('public')->delete($img->url);
            $img->delete();
        }

        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Produit supprimé avec succès'
        ]);
    }
}

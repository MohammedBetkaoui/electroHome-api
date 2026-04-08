<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = max(0, min((int) $request->query('limit', 0), 24));
        $categorySlug = trim((string) $request->query('category', ''));
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn (string $id) => trim($id))
            ->filter(fn (string $id) => $id !== '' && ctype_digit($id))
            ->map(fn (string $id) => (int) $id)
            ->unique()
            ->values();

        $query = $this->catalogQuery()
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($ids->isNotEmpty()) {
            $query->whereIn('id', $ids->all());
        }

        if ($categorySlug !== '') {
            $query->whereHas('category', function ($query) use ($categorySlug) {
                $query->where('slug', $categorySlug)
                    ->where(function ($query) {
                        $query->whereNull('is_active')
                            ->orWhere('is_active', 1);
                    })
                    ->where(function ($query) {
                        $query->whereNull('is_enabled')
                            ->orWhere('is_enabled', 1);
                    });
            });
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $products = $query->get()
            ->map(fn (Product $product) => $this->transformProduct($product))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $products,
        ]);
    }

    public function show(string $product): JsonResponse
    {
        $catalogProduct = $this->catalogQuery()
            ->where(function ($query) use ($product) {
                $query->where('slug', $product);

                if (ctype_digit($product)) {
                    $query->orWhere('id', (int) $product);
                }
            })
            ->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $this->transformProduct($catalogProduct),
        ]);
    }

    private function catalogQuery()
    {
        return Product::with([
            'brand:id,name',
            'category:id,name,slug',
            'images',
        ])
            ->where('status', 'active')
            ->where(function ($query) {
                $query->whereNull('is_active')
                    ->orWhere('is_active', 1);
            });
    }

    private function transformProduct(Product $product): array
    {
        $images = $product->images
            ->sortBy('position')
            ->map(fn ($image) => asset('storage/' . $image->url))
            ->values();

        $mainImage = $images->first();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'brand' => $product->brand?->name,
            'category' => $product->category?->name,
            'categorySlug' => $product->category?->slug,
            'price' => (float) $product->price,
            'oldPrice' => $product->old_price ? (float) $product->old_price : null,
            'stock' => (int) $product->stock,
            'image' => $mainImage,
            'images' => $images,
            'energy' => $product->energy_class,
            'specs' => $product->specs,
            'description' => $product->description,
            'createdAt' => $product->created_at?->format('Y-m-d'),
        ];
    }
}

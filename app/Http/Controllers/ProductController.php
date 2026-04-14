<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = max(0, min((int) $request->query('limit', 0), 120));
        $categorySlug = trim((string) $request->query('category', ''));
        $queryText = trim((string) $request->query('q', ''));
        $brandFilters = collect(explode(',', (string) $request->query('brand', '')))
            ->map(fn (string $brand) => trim($brand))
            ->filter(fn (string $brand) => $brand !== '')
            ->unique()
            ->values();
        $minPrice = $request->query('min_price');
        $maxPrice = $request->query('max_price');
        $minPrice = is_numeric($minPrice) ? (float) $minPrice : null;
        $maxPrice = is_numeric($maxPrice) ? (float) $maxPrice : null;
        $inStockOnly = filter_var($request->query('in_stock', null), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $hasDiscountOnly = filter_var($request->query('has_discount', null), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $sort = trim((string) $request->query('sort', $queryText !== '' ? 'relevance' : 'newest'));
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn (string $id) => trim($id))
            ->filter(fn (string $id) => $id !== '' && ctype_digit($id))
            ->map(fn (string $id) => (int) $id)
            ->unique()
            ->values();

        $query = $this->catalogQuery();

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

        if ($queryText !== '') {
            $queryTextLike = '%' . $this->escapeLike($queryText) . '%';

            $query->where(function ($query) use ($queryTextLike) {
                $query->where('name', 'like', $queryTextLike)
                    ->orWhere('sku', 'like', $queryTextLike)
                    ->orWhere('specs', 'like', $queryTextLike)
                    ->orWhere('description', 'like', $queryTextLike)
                    ->orWhereHas('brand', function ($query) use ($queryTextLike) {
                        $query->where('name', 'like', $queryTextLike);
                    })
                    ->orWhereHas('category', function ($query) use ($queryTextLike) {
                        $query->where('name', 'like', $queryTextLike)
                            ->orWhere('slug', 'like', $queryTextLike);
                    });
            });
        }

        if ($brandFilters->isNotEmpty()) {
            $query->whereHas('brand', function ($query) use ($brandFilters) {
                $query->whereIn('name', $brandFilters->all());
            });
        }

        if ($minPrice !== null) {
            $query->where('price', '>=', $minPrice);
        }

        if ($maxPrice !== null) {
            $query->where('price', '<=', $maxPrice);
        }

        if ($inStockOnly === true) {
            $query->where('stock', '>', 0);
        }

        if ($hasDiscountOnly === true) {
            $query->whereNotNull('old_price')
                ->whereColumn('old_price', '>', 'price');
        }

        switch ($sort) {
            case 'price_asc':
                $query->orderBy('price')->orderByDesc('id');
                break;

            case 'price_desc':
                $query->orderByDesc('price')->orderByDesc('id');
                break;

            case 'name_asc':
                $query->orderBy('name')->orderByDesc('id');
                break;

            case 'discount_desc':
                $query->orderByRaw('(CASE WHEN old_price IS NOT NULL AND old_price > 0 THEN (old_price - price) / old_price ELSE 0 END) DESC')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id');
                break;

            case 'relevance':
                if ($queryText !== '') {
                    $queryPrefix = $this->escapeLike($queryText) . '%';
                    $queryContains = '%' . $this->escapeLike($queryText) . '%';

                    $query->orderByRaw(
                        'CASE
                            WHEN products.name LIKE ? THEN 0
                            WHEN products.name LIKE ? THEN 1
                            WHEN products.sku LIKE ? THEN 2
                            WHEN products.specs LIKE ? THEN 3
                            ELSE 4
                        END',
                        [$queryPrefix, $queryContains, $queryContains, $queryContains]
                    );
                }

                $query->orderByDesc('created_at')->orderByDesc('id');
                break;

            case 'newest':
            default:
                $query->orderByDesc('created_at')->orderByDesc('id');
                break;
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
            ->withCount([
                'approvedReviews as review_count',
            ])
            ->withAvg([
                'approvedReviews as rating' => fn ($query) => $query,
            ], 'rating')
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
            'rating' => round((float) ($product->rating ?? 0), 1),
            'reviewCount' => (int) ($product->review_count ?? 0),
            'energy' => $product->energy_class,
            'specs' => $product->specs,
            'description' => $product->description,
            'createdAt' => $product->created_at?->format('Y-m-d'),
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = max(0, min((int) $request->query('limit', 0), 40));

        $query = Brand::query()
            ->whereHas('products', function ($query) {
                $query->where('status', 'active')
                    ->where(function ($query) {
                        $query->whereNull('is_active')
                            ->orWhere('is_active', 1);
                    });
            })
            ->withCount([
                'products as products_count' => function ($query) {
                    $query->where('status', 'active')
                        ->where(function ($query) {
                            $query->whereNull('is_active')
                                ->orWhere('is_active', 1);
                        });
                },
            ])
            ->orderByDesc('products_count')
            ->orderBy('name');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $brands = $query->get()->map(function (Brand $brand) {
            return [
                'id' => $brand->id,
                'name' => $brand->name,
                'slug' => $brand->slug,
                'logoUrl' => $brand->logo_url,
                'productsCount' => (int) $brand->products_count,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'data' => $brands,
        ]);
    }
}

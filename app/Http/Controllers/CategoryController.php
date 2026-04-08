<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = max(0, min((int) $request->query('limit', 0), 20));

        $query = Category::query()
            ->whereNull('parent_id')
            ->where(function ($query) {
                $query->whereNull('is_active')
                    ->orWhere('is_active', 1);
            })
            ->where(function ($query) {
                $query->whereNull('is_enabled')
                    ->orWhere('is_enabled', 1);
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
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $categories = $query->get()->map(function (Category $category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'icon' => $category->icon,
                'productsCount' => (int) $category->products_count,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'data' => $categories,
        ]);
    }
}

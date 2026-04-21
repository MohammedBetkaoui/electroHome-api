<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class ReferenceController extends Controller
{
    /**
     * Retourne les listes de catégories et marques pour alimenter les select côté Frontend.
     */
    public function index(): JsonResponse
    {
        $categories = Category::select('id', 'name', 'slug')->where('is_enabled', true)->orderBy('name')->get();
        $brands = Brand::select('id', 'name')->orderBy('name')->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'categories' => $categories,
                'brands' => $brands,
            ],
        ]);
    }
}

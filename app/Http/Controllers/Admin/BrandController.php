<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BrandController extends Controller
{
    public function index(): JsonResponse
    {
        $brands = Brand::withCount('products')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $brands,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:brands,name',
            'slug' => 'nullable|string|max:100|unique:brands,slug',
            'logo_url' => 'nullable|string|max:500',
        ]);

        $brand = Brand::create([
            'name' => trim($validated['name']),
            'slug' => empty($validated['slug']) ? Str::slug($validated['name']) : Str::slug($validated['slug']),
            'logo_url' => $validated['logo_url'] ?? null,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $brand->loadCount('products'),
            'message' => 'Marque creee',
        ], 201);
    }

    public function show(Brand $brand): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $brand->loadCount('products'),
        ]);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100|unique:brands,name,' . $brand->id,
            'slug' => 'nullable|string|max:100|unique:brands,slug,' . $brand->id,
            'logo_url' => 'nullable|string|max:500',
        ]);

        $brand->update([
            'name' => trim($validated['name']),
            'slug' => empty($validated['slug']) ? Str::slug($validated['name']) : Str::slug($validated['slug']),
            'logo_url' => $validated['logo_url'] ?? null,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $brand->fresh()->loadCount('products'),
            'message' => 'Marque mise a jour',
        ]);
    }

    public function destroy(Brand $brand): JsonResponse
    {
        $productsCount = $brand->products()->withTrashed()->count();

        if ($productsCount > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Impossible de supprimer cette marque car elle est liee a des produits.',
            ], 422);
        }

        $brand->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Marque supprimee',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    /**
     * Liste des catégories avec le décompte des produits et les enfants.
     */
    public function index(): JsonResponse
    {
        $categories = Category::withCount('products')
            ->orderBy('sort_order', 'asc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $categories
        ]);
    }

    /**
     * Crée une nouvelle catégorie.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:categories,slug',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:categories,id',
        ]);

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => empty($validated['slug']) ? Str::slug($validated['name']) : Str::slug($validated['slug']),
            'description' => $validated['description'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
            'is_enabled' => true,
            'is_active' => true,
            'icon' => '📁', // default icon
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $category,
            'message' => 'Catégorie créée'
        ], 201);
    }

    /**
     * Affiche une catégorie (non utilisé spécifiquement, mais garde standard).
     */
    public function show(Category $category): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $category
        ]);
    }

    /**
     * Met à jour la catégorie.
     */
    public function update(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:categories,slug,' . $category->id,
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:categories,id',
        ]);

        // Eviter de s'assigner soi-même comme parent
        if (isset($validated['parent_id']) && (int)$validated['parent_id'] === $category->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Une catégorie ne peut être son propre parent.'
            ], 422);
        }

        $category->update([
            'name' => $validated['name'],
            'slug' => empty($validated['slug']) ? Str::slug($validated['name']) : Str::slug($validated['slug']),
            'description' => $validated['description'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $category,
            'message' => 'Catégorie mise à jour'
        ]);
    }

    /**
     * Supprime la catégorie.
     */
    public function destroy(Category $category): JsonResponse
    {
        // Optionnel : on pourrait vérifier s'il a des enfants et bloquer
        if (Category::where('parent_id', $category->id)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Impossible de supprimer cette catégorie car elle contient des sous-catégories.'
            ], 422);
        }

        if ($category->products()->count() > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Impossible de supprimer cette catégorie car elle contient des produits.'
            ], 422);
        }

        $category->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Catégorie supprimée'
        ]);
    }

    /**
     * Inverse l'état actif/inactif
     */
    public function toggleStatus(Category $category): JsonResponse
    {
        $category->is_enabled = !$category->is_enabled;
        $category->save();

        return response()->json([
            'status' => 'success',
            'data' => $category,
            'message' => 'Statut modifié'
        ]);
    }
}

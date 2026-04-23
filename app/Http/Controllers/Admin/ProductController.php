<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\AdminNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function __construct(
        private readonly AdminNotificationService $adminNotificationService
    ) {}

    public function index(): JsonResponse
    {
        $products = Product::with(['brand:id,name', 'category:id,name', 'mainImage', 'images'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Product $product) => $this->transformAdminProduct($product))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $products,
        ]);
    }

    public function show($id): JsonResponse
    {
        $product = Product::with(['brand:id,name', 'category:id,name', 'mainImage', 'images'])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $this->transformAdminProduct($product),
        ]);
    }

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
            'weight_kg' => 'nullable|numeric|min:0',
            'image_file' => 'nullable|image|max:2048',
            'image_files' => 'nullable|array|max:8',
            'image_files.*' => 'image|max:2048',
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
            'weight_kg' => $validated['weight_kg'] ?? null,
        ]);

        $this->storeProductImages($product, $this->extractImageFiles($request));

        $this->adminNotificationService->notifyInventoryAlert($product);

        return response()->json([
            'status' => 'success',
            'message' => 'Produit ajoute avec succes',
            'data' => $this->transformAdminProduct($product->fresh(['brand', 'category', 'mainImage', 'images'])),
        ], 201);
    }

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
            'weight_kg' => 'nullable|numeric|min:0',
            'image_file' => 'nullable|image|max:2048',
            'image_files' => 'nullable|array|max:8',
            'image_files.*' => 'image|max:2048',
        ]);

        $product->update([
            'name' => $validated['name'],
            'slug' => $product->name !== $validated['name']
                ? Str::slug($validated['name']) . '-' . Str::random(5)
                : $product->slug,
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
            'weight_kg' => $validated['weight_kg'] ?? null,
        ]);

        $uploadedImages = $this->extractImageFiles($request);

        if ($uploadedImages !== []) {
            $this->deleteProductImages($product);
            $this->storeProductImages($product, $uploadedImages);
        }

        $this->adminNotificationService->notifyInventoryAlert($product);

        return response()->json([
            'status' => 'success',
            'message' => 'Produit mis a jour avec succes',
            'data' => $this->transformAdminProduct($product->fresh(['brand', 'category', 'mainImage', 'images'])),
        ]);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        
        // Grâce au SoftDeletes ajouté dans le modèle Product, la méthode delete()
        // ne supprime plus la ligne physiquement mais renseigne "deleted_at".
        // Ainsi le produit disparaît du BO mais reste dans la DB pour l'historique des commandes.
        
        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Produit supprimé avec succès (Soft Delete)',
        ]);
    }

    /**
     * @return UploadedFile[]
     */
    private function extractImageFiles(Request $request): array
    {
        $files = [];

        if ($request->hasFile('image_files')) {
            foreach ((array) $request->file('image_files', []) as $file) {
                if ($file instanceof UploadedFile) {
                    $files[] = $file;
                }
            }
        }

        if ($request->hasFile('image_file')) {
            $singleFile = $request->file('image_file');

            if ($singleFile instanceof UploadedFile) {
                array_unshift($files, $singleFile);
            }
        }

        return array_values($files);
    }

    /**
     * @param UploadedFile[] $files
     */
    private function storeProductImages(Product $product, array $files): void
    {
        foreach ($files as $index => $file) {
            $path = $file->store('products', 'public');

            ProductImage::create([
                'product_id' => $product->id,
                'url' => $path,
                'position' => $index,
                'is_main' => $index === 0 ? 1 : 0,
            ]);
        }
    }

    private function deleteProductImages(Product $product): void
    {
        $images = ProductImage::where('product_id', $product->id)->get();

        foreach ($images as $image) {
            Storage::disk('public')->delete($image->url);
            $image->delete();
        }
    }

    private function transformAdminProduct(Product $product): array
    {
        $images = $product->images
            ->sortBy('position')
            ->map(fn (ProductImage $image) => asset('storage/' . $image->url))
            ->values();

        $mainImageUrl = $product->mainImage
            ? asset('storage/' . $product->mainImage->url)
            : $images->first();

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
            'image' => $mainImageUrl,
            'images' => $images,
            'energy' => $product->energy_class,
            'specs' => $product->specs,
            'description' => $product->description,
            'weight_kg' => $product->weight_kg ? (float) $product->weight_kg : null,
            'createdAt' => $product->created_at ? $product->created_at->format('Y-m-d') : null,
        ];
    }
}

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

        $normalizedLogoUrl = $this->normalizeLogoUrl($validated['logo_url'] ?? null);

        $brand = Brand::create([
            'name' => trim($validated['name']),
            'slug' => empty($validated['slug']) ? Str::slug($validated['name']) : Str::slug($validated['slug']),
            'logo_url' => $normalizedLogoUrl,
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

        $normalizedLogoUrl = $this->normalizeLogoUrl($validated['logo_url'] ?? null);

        $brand->update([
            'name' => trim($validated['name']),
            'slug' => empty($validated['slug']) ? Str::slug($validated['name']) : Str::slug($validated['slug']),
            'logo_url' => $normalizedLogoUrl,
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

    private function normalizeLogoUrl(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'data:image/')) {
            return $trimmed;
        }

        $withProtocol = preg_match('/^[a-zA-Z][a-zA-Z\d+\-.]*:/', $trimmed)
            ? $trimmed
            : (str_starts_with($trimmed, '//') ? 'https:' . $trimmed : 'https://' . $trimmed);

        if (! filter_var($withProtocol, FILTER_VALIDATE_URL)) {
            return $trimmed;
        }

        $parts = parse_url($withProtocol);

        if (! is_array($parts) || empty($parts['host'])) {
            return $withProtocol;
        }

        $host = strtolower((string) $parts['host']);
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        if (str_contains($host, 'drive.google.com')) {
            $fileId = $query['id'] ?? null;

            if (! $fileId && preg_match('#/file/d/([^/]+)#', $path, $matches)) {
                $fileId = $matches[1] ?? null;
            }

            if ($fileId) {
                return 'https://drive.google.com/uc?export=view&id=' . $fileId;
            }
        }

        if (str_contains($host, 'dropbox.com')) {
            unset($query['dl']);
            $query['raw'] = '1';

            return $this->buildUrl([
                'scheme' => $parts['scheme'] ?? 'https',
                'host' => $parts['host'],
                'path' => $path,
                'query' => http_build_query($query),
            ]);
        }

        if ($host === 'github.com' && str_contains($path, '/blob/')) {
            return 'https://raw.githubusercontent.com' . str_replace('/blob/', '/', $path);
        }

        return $withProtocol;
    }

    private function buildUrl(array $parts): string
    {
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '';
        $query = $parts['query'] ?? '';

        return $scheme . '://' . $host . $path . ($query !== '' ? '?' . $query : '');
    }
}

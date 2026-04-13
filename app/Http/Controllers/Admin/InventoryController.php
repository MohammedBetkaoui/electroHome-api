<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    private const ACTIVE_ORDER_STATUSES = [
        'pending',
        'confirmed',
        'processing',
        'preparing',
        'shipped',
    ];

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:in_stock,low_stock,out_of_stock,overstocked',
            'category' => 'nullable|string|max:255',
            'sort_by' => 'nullable|string|in:name,stock,price,updated_at',
            'sort_dir' => 'nullable|string|in:asc,desc',
        ]);

        $products = $this->buildFilteredQuery($validated)
            ->get()
            ->map(fn (Product $product) => $this->transformInventoryItem($product))
            ->filter(function (array $item) use ($validated) {
                if (empty($validated['status'])) {
                    return true;
                }

                return $item['status'] === $validated['status'];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $products,
            'meta' => [
                'total' => $products->count(),
            ],
        ]);
    }

    public function stats(): JsonResponse
    {
        $items = $this->baseInventoryQuery()
            ->get()
            ->map(fn (Product $product) => $this->transformInventoryItem($product))
            ->values();

        $stats = [
            'total_value' => (float) $items->sum(fn (array $item) => $item['price'] * $item['stock']),
            'total_items' => (int) $items->sum('stock'),
            'low_stock_count' => (int) $items->filter(function (array $item) {
                return in_array($item['status'], ['low_stock', 'out_of_stock'], true);
            })->count(),
            'references_count' => (int) $items->count(),
        ];

        return response()->json([
            'status' => 'success',
            'data' => $stats,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:in_stock,low_stock,out_of_stock,overstocked',
            'category' => 'nullable|string|max:255',
            'sort_by' => 'nullable|string|in:name,stock,price,updated_at',
            'sort_dir' => 'nullable|string|in:asc,desc',
        ]);

        $items = $this->buildFilteredQuery($validated)
            ->get()
            ->map(fn (Product $product) => $this->transformInventoryItem($product))
            ->filter(function (array $item) use ($validated) {
                if (empty($validated['status'])) {
                    return true;
                }

                return $item['status'] === $validated['status'];
            })
            ->values();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="inventaire_' . now()->format('Y-m-d') . '.csv"',
        ];

        return response()->streamDownload(function () use ($items) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Produit',
                'SKU',
                'Catégorie',
                'Stock',
                'Réservé',
                'Disponible',
                'Seuil',
                'Fournisseur',
                'Statut',
                'Prix',
                'Dernier réassort',
            ], ';');

            foreach ($items as $item) {
                fputcsv($out, [
                    $item['name'],
                    $item['sku'],
                    $item['category'],
                    $item['stock'],
                    $item['reserved'],
                    $item['available'],
                    $item['minStock'],
                    $item['supplier'],
                    $item['status'],
                    number_format((float) $item['price'], 2, '.', ''),
                    $item['lastRestocked'],
                ], ';');
            }

            fclose($out);
        }, 'inventaire_' . now()->format('Y-m-d') . '.csv', $headers);
    }

    private function buildFilteredQuery(array $filters)
    {
        $query = $this->baseInventoryQuery();

        if (! empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('sku', 'like', '%' . $search . '%');
            });
        }

        if (! empty($filters['category']) && $filters['category'] !== 'all') {
            $category = $filters['category'];

            $query->whereHas('category', function ($q) use ($category) {
                $q->where('name', $category);
            });
        }

        $sortBy = $filters['sort_by'] ?? 'updated_at';
        $sortDir = $filters['sort_dir'] ?? 'desc';

        $query->orderBy($sortBy, $sortDir)->orderByDesc('id');

        return $query;
    }

    private function baseInventoryQuery()
    {
        $reservedSubquery = OrderItem::query()
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0)')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereColumn('order_items.product_id', 'products.id')
            ->whereIn('orders.status', self::ACTIVE_ORDER_STATUSES);

        return Product::query()
            ->with(['brand:id,name', 'category:id,name'])
            ->select('products.*')
            ->selectSub($reservedSubquery, 'reserved_quantity');
    }

    private function transformInventoryItem(Product $product): array
    {
        $stock = (int) $product->stock;
        $reserved = (int) ($product->reserved_quantity ?? 0);
        $available = max($stock - $reserved, 0);
        $minStock = $this->calculateMinStock($stock);
        $status = $this->determineStatus($stock, $available, $minStock);

        return [
            'id' => (int) $product->id,
            'name' => $product->name,
            'sku' => $product->sku ?? '',
            'category' => $product->category?->name ?? '—',
            'stock' => $stock,
            'reserved' => $reserved,
            'available' => $available,
            'minStock' => $minStock,
            'price' => (float) $product->price,
            'supplier' => $product->brand?->name ?? '—',
            'lastRestocked' => $product->updated_at ? $product->updated_at->format('Y-m-d') : null,
            'status' => $status,
        ];
    }

    private function calculateMinStock(int $stock): int
    {
        if ($stock <= 0) {
            return 5;
        }

        return max(5, (int) ceil($stock * 0.25));
    }

    private function determineStatus(int $stock, int $available, int $minStock): string
    {
        if ($stock <= 0) {
            return 'out_of_stock';
        }

        if ($available <= $minStock) {
            return 'low_stock';
        }

        if ($stock >= max($minStock * 3, 30)) {
            return 'overstocked';
        }

        return 'in_stock';
    }
}

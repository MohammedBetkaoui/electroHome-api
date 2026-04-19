<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\Review;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class AnalyticsController extends Controller
{
    private const OPEN_RETURN_STATUSES = [
        'pending',
        'approved',
        'pickup',
        'received',
        'inspecting',
    ];

    public function dashboard(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->buildDashboardPayload(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $periodDays = $this->validatedPeriodDays($request);

        return response()->json([
            'status' => 'success',
            'data' => $this->buildAnalyticsPayload($periodDays),
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        $periodDays = $this->validatedPeriodDays($request);
        $analytics = $this->buildAnalyticsPayload($periodDays);
        $dashboard = $this->buildDashboardPayload();

        $pdf = Pdf::loadView('pdf.analytics', [
            'primaryColor' => '#1a2744',
            'accentColor' => '#ff6b35',
            'secondaryColor' => '#f3f4f6',
            'logoBase64' => $this->getLogoAsBase64(),
            'generatedAt' => now()->format('d/m/Y H:i'),
            'periodLabel' => $this->periodLabel($periodDays),
            'analytics' => $analytics,
            'dashboard' => $dashboard,
        ])
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
            ]);

        return $pdf->download('analytics-' . now()->format('Y-m-d') . '-' . $periodDays . 'j.pdf');
    }

    private function buildDashboardPayload(): array
    {
        [$start, $end, $previousStart, $previousEnd] = $this->buildComparisonPeriods(30);

        $currentOrders = $this->fetchOrdersBetween($start, $end);
        $previousOrders = $this->fetchOrdersBetween($previousStart, $previousEnd);

        return [
            'kpis' => [
                'revenue' => $this->metricPayload(
                    $this->revenueFromOrders($currentOrders),
                    $this->revenueFromOrders($previousOrders)
                ),
                'orders' => $this->metricPayload(
                    $currentOrders->count(),
                    $previousOrders->count()
                ),
                'activeCustomers' => $this->metricPayload(
                    $this->activeCustomersFromOrders($currentOrders),
                    $this->activeCustomersFromOrders($previousOrders)
                ),
                'openReturns' => $this->metricPayload(
                    $this->openReturnsCountBetween($start, $end),
                    $this->openReturnsCountBetween($previousStart, $previousEnd)
                ),
            ],
            'revenueTrend' => $this->buildMonthlyRevenueTrend(7),
            'categoryShare' => $this->buildCategoryShare($start, $end, 6),
            'topProducts' => $this->buildTopProducts($start, $end, $previousStart, $previousEnd, 5),
            'recentOrders' => $this->buildRecentOrders(6),
            'weeklyOrders' => $this->buildRecentOrderCounts(7),
            'highlights' => $this->buildHighlights(),
        ];
    }

    private function buildAnalyticsPayload(int $periodDays): array
    {
        [$start, $end, $previousStart, $previousEnd] = $this->buildComparisonPeriods($periodDays);

        $currentOrders = $this->fetchOrdersBetween($start, $end);
        $previousOrders = $this->fetchOrdersBetween($previousStart, $previousEnd);

        return [
            'periodDays' => $periodDays,
            'kpis' => [
                'revenue' => $this->metricPayload(
                    $this->revenueFromOrders($currentOrders),
                    $this->revenueFromOrders($previousOrders)
                ),
                'orders' => $this->metricPayload(
                    $currentOrders->count(),
                    $previousOrders->count()
                ),
                'itemsSold' => $this->metricPayload(
                    $this->itemsSoldBetween($start, $end),
                    $this->itemsSoldBetween($previousStart, $previousEnd)
                ),
                'activeCustomers' => $this->metricPayload(
                    $this->activeCustomersFromOrders($currentOrders),
                    $this->activeCustomersFromOrders($previousOrders)
                ),
                'averageOrderValue' => $this->metricPayload(
                    $this->averageOrderValue($currentOrders),
                    $this->averageOrderValue($previousOrders)
                ),
                'newClients' => $this->metricPayload(
                    $this->newClientsCountBetween($start, $end),
                    $this->newClientsCountBetween($previousStart, $previousEnd)
                ),
            ],
            'monthlyTrend' => $this->buildMonthlyRevenueTrend(12),
            'funnel' => $this->buildOrderFunnel($currentOrders),
            'periodRevenueTrend' => $this->buildPeriodRevenueTrend($currentOrders, $start, $end),
            'categoryRevenue' => $this->buildCategoryRevenue($start, $end, 6),
            'paymentMethods' => $this->buildPaymentMethodBreakdown($currentOrders),
            'newCustomersTrend' => $this->buildNewCustomersTrend($start, $end),
            'topProducts' => $this->buildTopProducts($start, $end, $previousStart, $previousEnd, 5),
            'topCities' => $this->buildTopCities($currentOrders),
        ];
    }

    private function validatedPeriodDays(Request $request): int
    {
        $validated = $request->validate([
            'period' => 'nullable|integer|in:7,30,90,180,365',
        ]);

        return (int) ($validated['period'] ?? 30);
    }

    private function fetchOrdersBetween(Carbon $start, Carbon $end): Collection
    {
        return Order::query()
            ->with([
                'shippingAddress:id,city',
                'user:id,first_name,last_name',
            ])
            ->whereBetween('created_at', [$start, $end])
            ->get([
                'id',
                'order_number',
                'user_id',
                'shipping_address_id',
                'status',
                'payment_method',
                'total_ttc',
                'created_at',
            ]);
    }

    private function buildComparisonPeriods(int $days): array
    {
        $end = now()->endOfDay();
        $start = now()->startOfDay()->subDays($days - 1);
        $previousEnd = $start->copy()->subSecond();
        $previousStart = $previousEnd->copy()->startOfDay()->subDays($days - 1);

        return [$start, $end, $previousStart, $previousEnd];
    }

    private function metricPayload(float|int $current, float|int $previous): array
    {
        return [
            'value' => is_float($current) ? round($current, 2) : $current,
            'change' => $this->calculateChange($current, $previous),
        ];
    }

    private function calculateChange(float|int $current, float|int $previous): float
    {
        if ((float) $previous === 0.0) {
            return (float) $current === 0.0 ? 0.0 : 100.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function revenueFromOrders(Collection $orders): float
    {
        return round((float) $orders
            ->filter(fn (Order $order) => $order->status === 'delivered')
            ->sum(fn (Order $order) => (float) $order->total_ttc), 2);
    }

    private function averageOrderValue(Collection $orders): float
    {
        $deliveredOrders = $orders->filter(fn (Order $order) => $order->status === 'delivered');
        $count = $deliveredOrders->count();

        if ($count === 0) {
            return 0.0;
        }

        return round($this->revenueFromOrders($orders) / $count, 2);
    }

    private function activeCustomersFromOrders(Collection $orders): int
    {
        return $orders
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->count();
    }

    private function openReturnsCountBetween(Carbon $start, Carbon $end): int
    {
        return ProductReturn::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('status', self::OPEN_RETURN_STATUSES)
            ->count();
    }

    private function newClientsCountBetween(Carbon $start, Carbon $end): int
    {
        return User::query()
            ->where('role_id', '!=', 1)
            ->whereBetween('created_at', [$start, $end])
            ->count();
    }

    private function itemsSoldBetween(Carbon $start, Carbon $end): int
    {
        return (int) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', 'delivered')
            ->whereBetween('orders.created_at', [$start, $end])
            ->sum('order_items.quantity');
    }

    private function buildMonthlyRevenueTrend(int $months): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);

        $orders = Order::query()
            ->where('created_at', '>=', $start)
            ->get(['status', 'total_ttc', 'created_at']);

        $grouped = $orders->groupBy(fn (Order $order) => $order->created_at?->format('Y-m'));

        return collect(range(0, $months - 1))
            ->map(function (int $offset) use ($grouped, $start) {
                $month = $start->copy()->addMonths($offset);
                $key = $month->format('Y-m');
                /** @var Collection<int, Order> $rows */
                $rows = $grouped->get($key, collect());

                return [
                    'label' => $month->format('m/Y'),
                    'revenue' => round((float) $rows
                        ->filter(fn (Order $order) => $order->status === 'delivered')
                        ->sum(fn (Order $order) => (float) $order->total_ttc), 2),
                    'orders' => $rows->count(),
                ];
            })
            ->all();
    }

    private function buildCategoryShare(Carbon $start, Carbon $end, int $limit): array
    {
        $rows = $this->buildCategoryRevenueRows($start, $end, $limit);
        $totalRevenue = collect($rows)->sum('revenue');

        return array_map(function (array $row) use ($totalRevenue) {
            return [
                'name' => $row['name'],
                'revenue' => $row['revenue'],
                'share' => $totalRevenue > 0 ? round(($row['revenue'] / $totalRevenue) * 100, 1) : 0,
            ];
        }, $rows);
    }

    private function buildCategoryRevenue(Carbon $start, Carbon $end, int $limit): array
    {
        return $this->buildCategoryRevenueRows($start, $end, $limit);
    }

    private function buildCategoryRevenueRows(Carbon $start, Carbon $end, int $limit): array
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('orders.status', 'delivered')
            ->whereBetween('orders.created_at', [$start, $end])
            ->selectRaw("COALESCE(categories.name, 'Non classe') as category_name")
            ->selectRaw('SUM(order_items.subtotal) as revenue')
            ->groupBy('category_name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->category_name,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->values();

        if ($rows->count() <= $limit) {
            return $rows->all();
        }

        $topRows = $rows->take($limit - 1)->values();
        $otherRevenue = $rows->slice($limit - 1)->sum('revenue');

        return $topRows
            ->push([
                'name' => 'Autres',
                'revenue' => round((float) $otherRevenue, 2),
            ])
            ->values()
            ->all();
    }

    private function buildTopProducts(
        Carbon $start,
        Carbon $end,
        Carbon $previousStart,
        Carbon $previousEnd,
        int $limit
    ): array {
        $currentRows = $this->productSalesRows($start, $end)
            ->sortByDesc('sold')
            ->take($limit)
            ->values();

        $previousRows = $this->productSalesRows($previousStart, $previousEnd)
            ->keyBy(fn (array $row) => $this->productSalesKey($row['productId'], $row['name']));

        return $currentRows
            ->map(function (array $row) use ($previousRows) {
                $key = $this->productSalesKey($row['productId'], $row['name']);
                $previousSold = (int) ($previousRows->get($key)['sold'] ?? 0);

                return [
                    'productId' => $row['productId'],
                    'name' => $row['name'],
                    'sold' => $row['sold'],
                    'revenue' => $row['revenue'],
                    'trend' => $this->calculateChange($row['sold'], $previousSold),
                ];
            })
            ->all();
    }

    private function productSalesRows(Carbon $start, Carbon $end): Collection
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', 'delivered')
            ->whereBetween('orders.created_at', [$start, $end])
            ->select('order_items.product_id', 'order_items.product_name')
            ->selectRaw('SUM(order_items.quantity) as sold')
            ->selectRaw('SUM(order_items.subtotal) as revenue')
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->orderByDesc('sold')
            ->get()
            ->map(fn ($row) => [
                'productId' => $row->product_id ? (int) $row->product_id : null,
                'name' => $row->product_name ?: 'Produit',
                'sold' => (int) $row->sold,
                'revenue' => round((float) $row->revenue, 2),
            ]);
    }

    private function productSalesKey(?int $productId, string $name): string
    {
        return $productId !== null ? 'id:' . $productId : 'name:' . $name;
    }

    private function buildRecentOrders(int $limit): array
    {
        return Order::query()
            ->with(['user:id,first_name,last_name'])
            ->latest('created_at')
            ->limit($limit)
            ->get(['id', 'order_number', 'user_id', 'total_ttc', 'status', 'created_at'])
            ->map(fn (Order $order) => [
                'id' => (int) $order->id,
                'orderNumber' => $order->order_number,
                'client' => trim((string) ($order->user?->full_name ?? 'Client')),
                'total' => round((float) $order->total_ttc, 2),
                'status' => $order->status,
                'date' => $order->created_at?->toIso8601String(),
            ])
            ->all();
    }

    private function buildRecentOrderCounts(int $days): array
    {
        $start = now()->startOfDay()->subDays($days - 1);

        $orders = Order::query()
            ->whereBetween('created_at', [$start, now()->endOfDay()])
            ->get(['created_at']);

        $grouped = $orders->groupBy(fn (Order $order) => $order->created_at?->format('Y-m-d'));

        return collect(range(0, $days - 1))
            ->map(function (int $offset) use ($grouped, $start) {
                $day = $start->copy()->addDays($offset);
                $key = $day->format('Y-m-d');

                return [
                    'label' => $day->format('d/m'),
                    'orders' => $grouped->get($key, collect())->count(),
                ];
            })
            ->all();
    }

    private function buildHighlights(): array
    {
        return [
            'pendingReviews' => Review::query()->where('status', 'pending')->count(),
            'lowStockProducts' => Product::query()->where('stock', '<=', 5)->count(),
            'publishedPosts' => BlogPost::query()->published()->count(),
            'activePromotions' => Product::query()
                ->where('status', 'active')
                ->where('stock', '>', 0)
                ->whereNotNull('old_price')
                ->whereColumn('old_price', '>', 'price')
                ->count(),
        ];
    }

    private function buildOrderFunnel(Collection $orders): array
    {
        $total = $orders->count();
        $validated = $orders->filter(fn (Order $order) => ! in_array($order->status, ['pending', 'cancelled'], true))->count();
        $shipped = $orders->filter(fn (Order $order) => in_array($order->status, ['shipped', 'delivered', 'returned'], true))->count();
        $delivered = $orders->filter(fn (Order $order) => in_array($order->status, ['delivered', 'returned'], true))->count();

        return [
            ['stage' => 'Commandes', 'value' => $total],
            ['stage' => 'Validees', 'value' => $validated],
            ['stage' => 'Expediees', 'value' => $shipped],
            ['stage' => 'Livrees', 'value' => $delivered],
        ];
    }

    private function buildPeriodRevenueTrend(Collection $orders, Carbon $start, Carbon $end): array
    {
        return collect($this->buildTimeBuckets($start, $end, 7))
            ->map(function (array $bucket) use ($orders) {
                $bucketOrders = $orders->filter(function (Order $order) use ($bucket) {
                    if (! $order->created_at) {
                        return false;
                    }

                    return $order->created_at->greaterThanOrEqualTo($bucket['start'])
                        && $order->created_at->lessThanOrEqualTo($bucket['end']);
                });

                return [
                    'label' => $bucket['label'],
                    'revenue' => round((float) $bucketOrders
                        ->filter(fn (Order $order) => $order->status === 'delivered')
                        ->sum(fn (Order $order) => (float) $order->total_ttc), 2),
                    'orders' => $bucketOrders->count(),
                ];
            })
            ->all();
    }

    private function buildPaymentMethodBreakdown(Collection $orders): array
    {
        return $orders
            ->groupBy(function (Order $order) {
                $method = trim((string) $order->payment_method);
                return $method !== '' ? $method : 'non_renseigne';
            })
            ->map(fn (Collection $group, string $method) => [
                'name' => $method,
                'value' => $group->count(),
            ])
            ->sortByDesc('value')
            ->values()
            ->all();
    }

    private function buildNewCustomersTrend(Carbon $start, Carbon $end): array
    {
        $customers = User::query()
            ->where('role_id', '!=', 1)
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at']);

        return collect($this->buildTimeBuckets($start, $end, 7))
            ->map(function (array $bucket) use ($customers) {
                $count = $customers->filter(function (User $customer) use ($bucket) {
                    if (! $customer->created_at) {
                        return false;
                    }

                    return $customer->created_at->greaterThanOrEqualTo($bucket['start'])
                        && $customer->created_at->lessThanOrEqualTo($bucket['end']);
                })->count();

                return [
                    'label' => $bucket['label'],
                    'customers' => $count,
                ];
            })
            ->all();
    }

    private function buildTopCities(Collection $orders): array
    {
        $grouped = $orders
            ->groupBy(function (Order $order) {
                $city = trim((string) ($order->shippingAddress?->city ?? ''));
                return $city !== '' ? $city : 'Inconnue';
            })
            ->map(fn (Collection $group, string $city) => [
                'city' => $city,
                'orders' => $group->count(),
            ])
            ->sortByDesc('orders')
            ->values();

        $totalOrders = max(1, $orders->count());

        return $grouped
            ->take(7)
            ->map(fn (array $row) => [
                'city' => $row['city'],
                'orders' => $row['orders'],
                'pct' => round(($row['orders'] / $totalOrders) * 100, 1),
            ])
            ->values()
            ->all();
    }

    private function buildTimeBuckets(Carbon $start, Carbon $end, int $segments): array
    {
        $buckets = [];
        $cursor = $start->copy()->startOfDay();
        $totalDays = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $bucketSize = max(1, (int) ceil($totalDays / $segments));

        while ($cursor->lessThanOrEqualTo($end)) {
            $bucketStart = $cursor->copy()->startOfDay();
            $bucketEnd = $bucketStart->copy()->addDays($bucketSize - 1)->endOfDay();

            if ($bucketEnd->greaterThan($end)) {
                $bucketEnd = $end->copy()->endOfDay();
            }

            $label = $bucketStart->format('d/m');
            if (! $bucketStart->isSameDay($bucketEnd)) {
                $label .= ' - ' . $bucketEnd->format('d/m');
            }

            $buckets[] = [
                'start' => $bucketStart,
                'end' => $bucketEnd,
                'label' => $label,
            ];

            $cursor = $bucketEnd->copy()->addDay()->startOfDay();
        }

        return $buckets;
    }

    private function periodLabel(int $periodDays): string
    {
        return match ($periodDays) {
            7 => '7 jours',
            30 => '30 jours',
            90 => '90 jours',
            180 => '6 mois',
            365 => '1 an',
            default => $periodDays . ' jours',
        };
    }

    private function getLogoAsBase64(): ?string
    {
        $logoPath = storage_path('app/public/logo.png');

        if (! is_file($logoPath) || ! is_readable($logoPath)) {
            return null;
        }

        $logoBinary = file_get_contents($logoPath);

        if ($logoBinary === false) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($logoBinary);
    }
}
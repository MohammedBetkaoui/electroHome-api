<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ProductReturn;
use App\Models\ReturnItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:active,inactive,blocked,all',
            'sort_by' => 'nullable|string|in:createdAt,name,totalOrders,totalSpent,lastOrderAt',
            'sort_dir' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = $this->baseClientsQuery();

        if (! empty($validated['search'])) {
            $this->applySearch($query, $validated['search']);
        }

        if (! empty($validated['status']) && $validated['status'] !== 'all') {
            $this->applyStatusFilter($query, $validated['status']);
        }

        $this->applySort(
            $query,
            $validated['sort_by'] ?? 'totalSpent',
            $validated['sort_dir'] ?? 'desc'
        );

        $perPage = (int) ($validated['per_page'] ?? 10);
        $clients = $query->paginate($perPage);
        $clientCollection = $clients->getCollection();
        $returnedProductsByClient = $this->returnedProductsByClientIds(
            $clientCollection->pluck('id')->map(fn ($id) => (int) $id)->all()
        );

        return response()->json([
            'status' => 'success',
            'data' => $clientCollection
                ->map(fn (User $client) => $this->formatClient(
                    $client,
                    $returnedProductsByClient[(int) $client->id] ?? []
                ))
                ->values(),
            'meta' => [
                'total' => $clients->total(),
                'per_page' => $clients->perPage(),
                'current_page' => $clients->currentPage(),
                'last_page' => $clients->lastPage(),
            ],
        ]);
    }

    public function show(User $client): JsonResponse
    {
        $clientModel = $this->baseClientsQuery()
            ->whereKey($client->id)
            ->first();

        if (! $clientModel) {
            abort(404);
        }

        $orders = $this->clientOrders($clientModel->id);
        $returns = $this->clientReturns($clientModel->id);
        $favoriteCategory = $this->favoriteCategory($clientModel->id);
        $returnedProducts = $this->returnedProductsByClientIds([(int) $clientModel->id]);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatClientDetail(
                $clientModel,
                $orders,
                $favoriteCategory,
                $returns,
                $returnedProducts[(int) $clientModel->id] ?? []
            ),
        ]);
    }

    public function stats(): JsonResponse
    {
        $stats = User::query()
            ->where('role_id', '!=', 1)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN client_status = 'active' OR client_status IS NULL THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN client_status = 'inactive' THEN 1 ELSE 0 END) as inactive,
                SUM(CASE WHEN client_status = 'blocked' THEN 1 ELSE 0 END) as blocked
            ")
            ->first();

        $totalRevenue = (float) Order::query()
            ->whereHas('user', fn (Builder $query) => $query->where('role_id', '!=', 1))
            ->sum('total_ttc');

        return response()->json([
            'status' => 'success',
            'data' => [
                'total' => (int) ($stats->total ?? 0),
                'active' => (int) ($stats->active ?? 0),
                'inactive' => (int) ($stats->inactive ?? 0),
                'blocked' => (int) ($stats->blocked ?? 0),
                'totalRevenue' => $totalRevenue,
            ],
        ]);
    }

    public function updateStatus(Request $request, User $client): JsonResponse
    {
        if ($client->isAdmin()) {
            abort(404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'inactive', 'blocked'])],
            'note' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($client, $validated): void {
            $update = ['client_status' => $validated['status']];

            if (array_key_exists('note', $validated)) {
                $update['admin_notes'] = $validated['note'];
            }

            $client->update($update);

            if ($validated['status'] === 'blocked') {
                $client->tokens()->delete();
            }
        });

        $clientModel = $this->baseClientsQuery()
            ->whereKey($client->id)
            ->firstOrFail();

        $orders = $this->clientOrders($clientModel->id);
        $returns = $this->clientReturns($clientModel->id);
        $favoriteCategory = $this->favoriteCategory($clientModel->id);
        $returnedProducts = $this->returnedProductsByClientIds([(int) $clientModel->id]);

        return response()->json([
            'status' => 'success',
            'message' => 'Statut client mis a jour.',
            'data' => $this->formatClientDetail(
                $clientModel,
                $orders,
                $favoriteCategory,
                $returns,
                $returnedProducts[(int) $clientModel->id] ?? []
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:active,inactive,blocked,all',
            'sort_by' => 'nullable|string|in:createdAt,name,totalOrders,totalSpent,lastOrderAt',
            'sort_dir' => 'nullable|string|in:asc,desc',
        ]);

        $query = $this->baseClientsQuery();

        if (! empty($validated['search'])) {
            $this->applySearch($query, $validated['search']);
        }

        if (! empty($validated['status']) && $validated['status'] !== 'all') {
            $this->applyStatusFilter($query, $validated['status']);
        }

        $this->applySort(
            $query,
            $validated['sort_by'] ?? 'totalSpent',
            $validated['sort_dir'] ?? 'desc'
        );

        $clients = $query->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="clients_' . now()->format('Y-m-d') . '.csv"',
        ];

        return response()->streamDownload(function () use ($clients): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Code client',
                'Nom complet',
                'Email',
                'Telephone',
                'Ville',
                'Statut',
                'Commandes',
                'Total depense (DA)',
                'Panier moyen (DA)',
                'Derniere commande',
                'Inscription',
            ], ';');

            foreach ($clients as $client) {
                $formatted = $this->formatClient($client);

                fputcsv($out, [
                    $formatted['id'],
                    $formatted['firstName'] . ' ' . $formatted['lastName'],
                    $formatted['email'],
                    $formatted['phone'],
                    $formatted['wilaya'],
                    $formatted['status'],
                    $formatted['totalOrders'],
                    number_format((float) $formatted['totalSpent'], 2, '.', ''),
                    number_format((float) $formatted['averageOrder'], 2, '.', ''),
                    $formatted['lastOrderAt'] ? date('d/m/Y H:i', strtotime($formatted['lastOrderAt'])) : '',
                    $formatted['createdAt'] ? date('d/m/Y H:i', strtotime($formatted['createdAt'])) : '',
                ], ';');
            }

            fclose($out);
        }, 'clients_' . now()->format('Y-m-d') . '.csv', $headers);
    }

    private function baseClientsQuery(): Builder
    {
        return User::query()
            ->where('role_id', '!=', 1)
            ->with([
                'latestShippingAddress' => function ($query): void {
                    $query->select([
                        'shipping_addresses.id',
                        'shipping_addresses.user_id',
                        'shipping_addresses.address',
                        'shipping_addresses.city',
                        'shipping_addresses.phone',
                    ]);
                },
            ])
            ->withCount('orders as total_orders')
                ->withCount('returns as total_returns')
            ->withSum('orders as total_spent', 'total_ttc')
            ->withAvg('orders as average_order', 'total_ttc')
            ->withMax('orders as last_order_at', 'created_at');
    }

    private function clientOrders(int $userId): Collection
    {
        return Order::query()
            ->where('user_id', $userId)
            ->with('items:id,order_id,quantity')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();
    }

    private function clientReturns(int $userId): Collection
    {
        return ProductReturn::query()
            ->where('user_id', $userId)
            ->with('items:id,return_id,product_name,quantity')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();
    }

    private function returnedProductsByClientIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = DB::table('returns')
            ->join('return_items', 'return_items.return_id', '=', 'returns.id')
            ->whereIn('returns.user_id', $userIds)
            ->orderByDesc('returns.created_at')
            ->get(['returns.user_id', 'return_items.product_name']);

        $map = [];

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $productName = trim((string) ($row->product_name ?? ''));

            if ($productName === '') {
                continue;
            }

            if (! array_key_exists($userId, $map)) {
                $map[$userId] = [];
            }

            if (count($map[$userId]) >= 3) {
                continue;
            }

            if (! in_array($productName, $map[$userId], true)) {
                $map[$userId][] = $productName;
            }
        }

        return $map;
    }

    private function favoriteCategory(int $userId): ?string
    {
        return DB::table('orders')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('orders.user_id', $userId)
            ->select('categories.name', DB::raw('SUM(order_items.quantity) as qty'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('qty')
            ->value('categories.name');
    }

    private function applySearch(Builder $query, string $search): void
    {
        $clientId = $this->extractClientId($search);

        $query->where(function (Builder $subQuery) use ($search, $clientId): void {
            $like = '%' . trim($search) . '%';

            $subQuery
                ->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])
                ->orWhere('email', 'like', $like)
                ->orWhereHas('latestShippingAddress', function (Builder $addressQuery) use ($like): void {
                    $addressQuery
                        ->where('phone', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('city', 'like', $like);
                });

            if ($clientId !== null) {
                $subQuery->orWhere('id', $clientId);
            }
        });
    }

    private function applyStatusFilter(Builder $query, string $status): void
    {
        if ($status === 'active') {
            $query->where(function (Builder $subQuery): void {
                $subQuery
                    ->where('client_status', 'active')
                    ->orWhereNull('client_status');
            });

            return;
        }

        $query->where('client_status', $status);
    }

    private function applySort(Builder $query, string $sortBy, string $sortDir): void
    {
        switch ($sortBy) {
            case 'name':
                $query
                    ->orderBy('last_name', $sortDir)
                    ->orderBy('first_name', $sortDir);
                break;

            case 'totalOrders':
                $query->orderByRaw("COALESCE(total_orders, 0) {$sortDir}");
                break;

            case 'totalSpent':
                $query->orderByRaw("COALESCE(total_spent, 0) {$sortDir}");
                break;

            case 'lastOrderAt':
                $query
                    ->orderByRaw('CASE WHEN last_order_at IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('last_order_at', $sortDir);
                break;

            case 'createdAt':
            default:
                $query->orderBy('created_at', $sortDir);
                break;
        }
    }

    private function extractClientId(string $search): ?int
    {
        if (preg_match('/^clt-?(\d+)$/i', trim($search), $matches)) {
            return (int) $matches[1];
        }

        if (ctype_digit(trim($search))) {
            return (int) $search;
        }

        return null;
    }

    private function formatClient(User $client, array $returnedProducts = []): array
    {
        $status = $client->client_status ?: 'active';
        $address = $client->latestShippingAddress;

        return [
            'userId' => (int) $client->id,
            'id' => $this->clientCode((int) $client->id),
            'firstName' => $client->first_name,
            'lastName' => $client->last_name,
            'email' => $client->email,
            'phone' => $address?->phone,
            'address' => $address?->address,
            'wilaya' => $address?->city,
            'status' => $status,
            'createdAt' => $client->created_at?->toIso8601String(),
            'lastOrderAt' => $client->last_order_at ? date(DATE_ATOM, strtotime((string) $client->last_order_at)) : null,
            'totalOrders' => (int) ($client->total_orders ?? 0),
            'totalReturns' => (int) ($client->total_returns ?? 0),
            'returnedProducts' => array_values($returnedProducts),
            'totalSpent' => (float) ($client->total_spent ?? 0),
            'averageOrder' => (float) ($client->average_order ?? 0),
        ];
    }

    private function formatClientDetail(
        User $client,
        Collection $orders,
        ?string $favoriteCategory,
        Collection $returns,
        array $returnedProducts = []
    ): array
    {
        $base = $this->formatClient($client, $returnedProducts);

        $base['favoriteCategory'] = $favoriteCategory ?? 'Aucune';
        $base['notes'] = $client->admin_notes;
        $base['orders'] = $orders
            ->map(fn (Order $order) => [
                'id' => $order->order_number,
                'date' => $order->created_at?->toIso8601String(),
                'total' => (float) $order->total_ttc,
                'status' => $this->orderStatusLabel($order->status),
                'statusColor' => $this->orderStatusColor($order->status),
                'items' => (int) $order->items->sum('quantity'),
            ])
            ->values();
        $base['returns'] = $returns
            ->map(fn (ProductReturn $return) => [
                'id' => $return->return_number,
                'date' => $return->created_at?->toIso8601String(),
                'status' => $this->returnStatusLabel($return->status),
                'statusColor' => $this->returnStatusColor($return->status),
                'items' => (int) $return->items->sum('quantity'),
                'products' => $return->items
                    ->map(fn (ReturnItem $item) => $item->product_name)
                    ->filter(fn (?string $name) => ! empty($name))
                    ->unique()
                    ->values(),
            ])
            ->values();

        return $base;
    }

    private function clientCode(int $id): string
    {
        return 'CLT-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    private function orderStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'En attente',
            'confirmed' => 'Confirmee',
            'processing' => 'En preparation',
            'shipped' => 'Expediee',
            'delivered' => 'Livree',
            'cancelled' => 'Annulee',
            'returned' => 'Retournee',
            default => ucfirst($status),
        };
    }

    private function orderStatusColor(string $status): string
    {
        return match ($status) {
            'pending' => '#F59E0B',
            'confirmed' => '#3B82F6',
            'processing' => '#8B5CF6',
            'shipped' => '#06B6D4',
            'delivered' => '#10B981',
            'cancelled' => '#EF4444',
            'returned' => '#6B7280',
            default => '#9CA3AF',
        };
    }

    private function returnStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'En attente',
            'approved' => 'Approuve',
            'pickup' => 'En collecte',
            'received' => 'Recu',
            'inspecting' => 'En inspection',
            'refunded' => 'Rembourse',
            'rejected' => 'Rejete',
            default => ucfirst($status),
        };
    }

    private function returnStatusColor(string $status): string
    {
        return match ($status) {
            'pending' => '#F59E0B',
            'approved' => '#3B82F6',
            'pickup' => '#8B5CF6',
            'received' => '#06B6D4',
            'inspecting' => '#F97316',
            'refunded' => '#10B981',
            'rejected' => '#EF4444',
            default => '#9CA3AF',
        };
    }
}

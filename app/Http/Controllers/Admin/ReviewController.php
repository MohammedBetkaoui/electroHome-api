<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:120',
            'status' => 'nullable|string|in:all,approved,pending,rejected,flagged',
            'rating' => 'nullable|integer|min:1|max:5',
            'sort_by' => 'nullable|string|in:created_at,rating,helpful_count,reported_count',
            'sort_dir' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = Review::query()->with([
            'user:id,first_name,last_name,email',
            'product:id,name,slug',
        ]);

        if (! empty($validated['search'])) {
            $searchLike = '%' . trim($validated['search']) . '%';

            $query->where(function ($subQuery) use ($searchLike): void {
                $subQuery
                    ->where('title', 'like', $searchLike)
                    ->orWhere('comment', 'like', $searchLike)
                    ->orWhereHas('product', function ($productQuery) use ($searchLike): void {
                        $productQuery->where('name', 'like', $searchLike);
                    })
                    ->orWhereHas('user', function ($userQuery) use ($searchLike): void {
                        $userQuery
                            ->whereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$searchLike])
                            ->orWhere('email', 'like', $searchLike);
                    });
            });
        }

        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['rating'])) {
            $query->where('rating', (int) $validated['rating']);
        }

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortDir = $validated['sort_dir'] ?? 'desc';
        $query->orderBy($sortBy, $sortDir);

        $perPage = (int) ($validated['per_page'] ?? 20);
        $reviews = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $reviews->getCollection()
                ->map(fn (Review $review) => $this->formatReview($review))
                ->values(),
            'meta' => [
                'total' => $reviews->total(),
                'per_page' => $reviews->perPage(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
            ],
        ]);
    }

    public function stats(): JsonResponse
    {
        $total = (int) Review::query()->count();
        $averageRating = $total > 0
            ? round((float) Review::query()->avg('rating'), 1)
            : 0.0;

        return response()->json([
            'status' => 'success',
            'data' => [
                'total' => $total,
                'averageRating' => $averageRating,
                'pendingCount' => (int) Review::query()->where('status', 'pending')->count(),
                'flaggedCount' => (int) Review::query()->where('status', 'flagged')->count(),
            ],
        ]);
    }

    public function show(Review $review): JsonResponse
    {
        $review->load([
            'user:id,first_name,last_name,email',
            'product:id,name,slug',
            'moderatedBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatReviewDetail($review),
        ]);
    }

    public function updateStatus(Request $request, Review $review): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:approved,pending,rejected,flagged',
            'note' => 'nullable|string|max:1000',
        ]);

        $review->update([
            'status' => $validated['status'],
            'moderated_by' => (int) $request->user()->id,
            'moderated_at' => now(),
            'admin_notes' => array_key_exists('note', $validated)
                ? $validated['note']
                : $review->admin_notes,
        ]);

        $review->load([
            'user:id,first_name,last_name,email',
            'product:id,name,slug',
            'moderatedBy:id,first_name,last_name',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Statut de l\'avis mis a jour.',
            'data' => $this->formatReviewDetail($review),
        ]);
    }

    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'review_ids' => 'required|array|min:1|max:100',
            'review_ids.*' => 'integer|exists:reviews,id',
            'status' => 'required|string|in:approved,pending,rejected,flagged',
            'note' => 'nullable|string|max:1000',
        ]);

        $reviewIds = collect($validated['review_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $status = $validated['status'];
        $adminId = (int) $request->user()->id;
        $noteProvided = array_key_exists('note', $validated);

        $updatedCount = 0;

        Review::query()
            ->whereIn('id', $reviewIds)
            ->get()
            ->each(function (Review $review) use ($status, $adminId, $noteProvided, $validated, &$updatedCount): void {
                $payload = [
                    'status' => $status,
                    'moderated_by' => $adminId,
                    'moderated_at' => now(),
                ];

                if ($noteProvided) {
                    $payload['admin_notes'] = $validated['note'];
                }

                $review->update($payload);
                $updatedCount += 1;
            });

        return response()->json([
            'status' => 'success',
            'message' => 'Moderation en lot effectuee.',
            'data' => [
                'updatedCount' => $updatedCount,
                'status' => $status,
            ],
        ]);
    }

    public function updateNotes(Request $request, Review $review): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => 'nullable|string|max:2000',
        ]);

        $review->update([
            'admin_notes' => $validated['admin_notes'] ?? null,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Notes admin mises a jour.',
            'data' => [
                'adminNotes' => $review->admin_notes,
            ],
        ]);
    }

    private function formatReview(Review $review): array
    {
        return [
            'id' => (int) $review->id,
            'client' => $review->user?->full_name ?? 'Client',
            'clientId' => (int) $review->user_id,
            'product' => $review->product?->name ?? 'Produit',
            'productId' => (int) $review->product_id,
            'rating' => (int) $review->rating,
            'title' => $review->title,
            'comment' => $review->comment,
            'date' => $review->created_at?->toIso8601String(),
            'status' => $review->status,
            'helpful' => (int) $review->helpful_count,
            'reported' => (int) $review->reported_count,
            'isVerified' => (bool) $review->is_verified,
            'adminNotes' => $review->admin_notes,
        ];
    }

    private function formatReviewDetail(Review $review): array
    {
        return array_merge($this->formatReview($review), [
            'moderatedAt' => $review->moderated_at?->toIso8601String(),
            'moderatedBy' => $review->moderatedBy ? [
                'id' => (int) $review->moderatedBy->id,
                'name' => $review->moderatedBy->full_name,
            ] : null,
            'clientEmail' => $review->user?->email,
            'productSlug' => $review->product?->slug,
            'updatedAt' => $review->updated_at?->toIso8601String(),
        ]);
    }
}

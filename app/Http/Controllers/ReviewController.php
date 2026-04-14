<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewInteraction;
use App\Services\AdminNotificationService;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(
        private readonly ReviewService $reviewService,
        private readonly AdminNotificationService $adminNotificationService
    ) {
    }

    public function productReviews(Request $request, string $product): JsonResponse
    {
        $validated = $request->validate([
            'rating' => 'nullable|integer|min:1|max:5',
            'sort' => 'nullable|string|in:newest,oldest,rating_desc,rating_asc,helpful',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $catalogProduct = Product::query()
            ->select('id')
            ->where(function ($query) use ($product): void {
                $query->where('slug', $product);

                if (ctype_digit($product)) {
                    $query->orWhere('id', (int) $product);
                }
            })
            ->firstOrFail();

        $productId = (int) $catalogProduct->id;

        $query = Review::query()
            ->with(['user:id,first_name,last_name'])
            ->where('product_id', $productId)
            ->where('status', 'approved');

        if (! empty($validated['rating'])) {
            $query->where('rating', (int) $validated['rating']);
        }

        $sort = $validated['sort'] ?? 'newest';
        switch ($sort) {
            case 'oldest':
                $query->orderBy('created_at', 'asc');
                break;

            case 'rating_desc':
                $query->orderByDesc('rating')->orderByDesc('created_at');
                break;

            case 'rating_asc':
                $query->orderBy('rating', 'asc')->orderByDesc('created_at');
                break;

            case 'helpful':
                $query->orderByDesc('helpful_count')->orderByDesc('created_at');
                break;

            case 'newest':
            default:
                $query->orderByDesc('created_at');
                break;
        }

        $perPage = (int) ($validated['per_page'] ?? 10);
        $reviews = $query->paginate($perPage);
        $summary = $this->reviewService->summaryForProduct($productId);

        return response()->json([
            'status' => 'success',
            'data' => $reviews->getCollection()
                ->map(fn (Review $review) => $this->formatPublicReview($review))
                ->values(),
            'meta' => [
                'total' => $reviews->total(),
                'per_page' => $reviews->perPage(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'average_rating' => $summary['average_rating'],
                'review_count' => $summary['review_count'],
                'rating_distribution' => $summary['rating_distribution'],
            ],
        ]);
    }

    public function myReviews(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'nullable|string|in:all,approved,pending,rejected,flagged',
            'product_id' => 'nullable|integer|exists:products,id',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        $query = Review::query()
            ->with(['product:id,name,slug'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at');

        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['product_id'])) {
            $query->where('product_id', (int) $validated['product_id']);
        }

        $perPage = (int) ($validated['per_page'] ?? 10);
        $reviews = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'data' => $reviews->getCollection()
                ->map(fn (Review $review) => $this->formatMyReview($review))
                ->values(),
            'meta' => [
                'total' => $reviews->total(),
                'per_page' => $reviews->perPage(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:120',
            'comment' => 'required|string|min:5|max:2000',
        ]);

        $userId = (int) $request->user()->id;
        $productId = (int) $validated['product_id'];

        if (! $this->reviewService->userHasDeliveredOrderWithProduct($userId, $productId)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Vous devez avoir recu ce produit pour laisser un avis.',
            ], 422);
        }

        $existing = Review::withTrashed()
            ->where('product_id', $productId)
            ->where('user_id', $userId)
            ->first();

        if ($existing && ! $existing->trashed()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Un avis existe deja pour ce produit.',
            ], 422);
        }

        $payload = [
            'product_id' => $productId,
            'user_id' => $userId,
            'rating' => (int) $validated['rating'],
            'title' => $this->reviewService->sanitizeReviewText($validated['title'] ?? null),
            'comment' => $this->reviewService->sanitizeReviewText($validated['comment']),
            'is_verified' => true,
            'status' => 'pending',
            'helpful_count' => 0,
            'reported_count' => 0,
            'moderated_by' => null,
            'moderated_at' => null,
        ];

        if ($existing && $existing->trashed()) {
            $existing->restore();
            $existing->update($payload);
            $review = $existing->fresh();
        } else {
            $review = Review::create($payload);
        }

        $review->load('product:id,name,slug');
        $this->adminNotificationService->notifyReviewPending($review->fresh(['user:id,first_name,last_name,email', 'product:id,name,slug']));

        return response()->json([
            'status' => 'success',
            'message' => 'Votre avis a ete enregistre et sera verifie par un administrateur.',
            'data' => $this->formatMyReview($review),
        ], 201);
    }

    public function update(Request $request, Review $review): JsonResponse
    {
        if ((int) $review->user_id !== (int) $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Avis introuvable.',
            ], 404);
        }

        $validated = $request->validate([
            'rating' => 'sometimes|integer|min:1|max:5',
            'title' => 'sometimes|nullable|string|max:120',
            'comment' => 'sometimes|string|min:5|max:2000',
        ]);

        if ($validated === []) {
            return response()->json([
                'status' => 'error',
                'message' => 'Aucune donnee a mettre a jour.',
            ], 422);
        }

        $updates = [];

        if (array_key_exists('rating', $validated)) {
            $updates['rating'] = (int) $validated['rating'];
        }

        if (array_key_exists('title', $validated)) {
            $updates['title'] = $this->reviewService->sanitizeReviewText($validated['title']);
        }

        if (array_key_exists('comment', $validated)) {
            $updates['comment'] = $this->reviewService->sanitizeReviewText($validated['comment']);
        }

        if ($review->status !== 'approved') {
            $updates['status'] = 'pending';
        }

        $review->update($updates);
        $review->load('product:id,name,slug');

        return response()->json([
            'status' => 'success',
            'message' => 'Avis mis a jour.',
            'data' => $this->formatMyReview($review),
        ]);
    }

    public function destroy(Request $request, Review $review): JsonResponse
    {
        if ((int) $review->user_id !== (int) $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Avis introuvable.',
            ], 404);
        }

        $review->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Avis supprime.',
        ]);
    }

    public function markHelpful(Request $request, Review $review): JsonResponse
    {
        if ((int) $review->user_id === (int) $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Vous ne pouvez pas voter sur votre propre avis.',
            ], 422);
        }

        if ($review->status !== 'approved') {
            return response()->json([
                'status' => 'error',
                'message' => 'Cet avis n\'est pas disponible pour le vote.',
            ], 422);
        }

        $result = $this->reviewService->addInteraction(
            $review,
            (int) $request->user()->id,
            ReviewInteraction::TYPE_HELPFUL
        );

        /** @var Review $updatedReview */
        $updatedReview = $result['review'];

        return response()->json([
            'status' => 'success',
            'message' => $result['created'] ? 'Vote enregistre.' : 'Vote deja enregistre.',
            'data' => [
                'helpful' => (int) $updatedReview->helpful_count,
                'reported' => (int) $updatedReview->reported_count,
                'status' => $updatedReview->status,
            ],
        ]);
    }

    public function report(Request $request, Review $review): JsonResponse
    {
        if ((int) $review->user_id === (int) $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Vous ne pouvez pas signaler votre propre avis.',
            ], 422);
        }

        $result = $this->reviewService->addInteraction(
            $review,
            (int) $request->user()->id,
            ReviewInteraction::TYPE_REPORT
        );

        /** @var Review $updatedReview */
        $updatedReview = $result['review'];

        return response()->json([
            'status' => 'success',
            'message' => $result['created'] ? 'Signalement enregistre.' : 'Signalement deja enregistre.',
            'data' => [
                'helpful' => (int) $updatedReview->helpful_count,
                'reported' => (int) $updatedReview->reported_count,
                'status' => $updatedReview->status,
                'autoFlagged' => $updatedReview->status === 'flagged',
            ],
        ]);
    }

    private function formatPublicReview(Review $review): array
    {
        return [
            'id' => (int) $review->id,
            'rating' => (int) $review->rating,
            'title' => $review->title,
            'comment' => $review->comment,
            'isVerified' => (bool) $review->is_verified,
            'helpful' => (int) $review->helpful_count,
            'reported' => (int) $review->reported_count,
            'createdAt' => $review->created_at?->toIso8601String(),
            'client' => [
                'id' => (int) $review->user_id,
                'name' => $review->user?->full_name ?? 'Client',
            ],
        ];
    }

    private function formatMyReview(Review $review): array
    {
        return [
            'id' => (int) $review->id,
            'productId' => (int) $review->product_id,
            'product' => [
                'name' => $review->product?->name,
                'slug' => $review->product?->slug,
            ],
            'rating' => (int) $review->rating,
            'title' => $review->title,
            'comment' => $review->comment,
            'status' => $review->status,
            'isVerified' => (bool) $review->is_verified,
            'helpful' => (int) $review->helpful_count,
            'reported' => (int) $review->reported_count,
            'createdAt' => $review->created_at?->toIso8601String(),
            'updatedAt' => $review->updated_at?->toIso8601String(),
        ];
    }
}

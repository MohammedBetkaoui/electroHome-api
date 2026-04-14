<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Review;
use App\Models\ReviewInteraction;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    public const AUTO_FLAG_THRESHOLD = 3;

    public function __construct(
        private readonly AdminNotificationService $adminNotificationService
    ) {
    }

    public function userHasDeliveredOrderWithProduct(int $userId, int $productId): bool
    {
        return Order::query()
            ->where('user_id', $userId)
            ->where('status', 'delivered')
            ->whereHas('items', function ($query) use ($productId): void {
                $query->where('product_id', $productId);
            })
            ->exists();
    }

    public function sanitizeReviewText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = trim(strip_tags($value));

        return $clean === '' ? null : $clean;
    }

    public function summaryForProduct(int $productId): array
    {
        $approvedQuery = Review::query()
            ->where('product_id', $productId)
            ->where('status', 'approved');

        $reviewCount = (int) $approvedQuery->count();
        $averageRating = $reviewCount > 0
            ? round((float) $approvedQuery->avg('rating'), 1)
            : 0.0;

        $distribution = [
            '5' => 0,
            '4' => 0,
            '3' => 0,
            '2' => 0,
            '1' => 0,
        ];

        $rows = Review::query()
            ->selectRaw('rating, COUNT(*) as total')
            ->where('product_id', $productId)
            ->where('status', 'approved')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        foreach ($rows as $rating => $total) {
            $key = (string) ((int) $rating);
            if (array_key_exists($key, $distribution)) {
                $distribution[$key] = (int) $total;
            }
        }

        return [
            'average_rating' => $averageRating,
            'review_count' => $reviewCount,
            'rating_distribution' => $distribution,
        ];
    }

    public function addInteraction(Review $review, int $userId, string $type): array
    {
        return DB::transaction(function () use ($review, $userId, $type): array {
            $interaction = ReviewInteraction::query()->firstOrCreate([
                'review_id' => $review->id,
                'user_id' => $userId,
                'type' => $type,
            ]);

            $updatedReview = $this->syncInteractionCounters($review->fresh());

            return [
                'created' => $interaction->wasRecentlyCreated,
                'review' => $updatedReview,
            ];
        });
    }

    public function syncInteractionCounters(Review $review): Review
    {
        $helpfulCount = (int) $review->interactions()
            ->where('type', ReviewInteraction::TYPE_HELPFUL)
            ->count();

        $reportedCount = (int) $review->interactions()
            ->where('type', ReviewInteraction::TYPE_REPORT)
            ->count();

        $updates = [
            'helpful_count' => $helpfulCount,
            'reported_count' => $reportedCount,
        ];

        $didAutoFlag = false;

        if ($reportedCount >= self::AUTO_FLAG_THRESHOLD && $review->status !== 'flagged') {
            $updates['status'] = 'flagged';
            $updates['moderated_at'] = now();
            $didAutoFlag = true;
        }

        $review->update($updates);

        if ($didAutoFlag) {
            $this->adminNotificationService->notifyReviewAutoFlagged(
                $review->fresh(['user:id,first_name,last_name,email', 'product:id,name,slug'])
            );
        }

        return $review->fresh();
    }
}

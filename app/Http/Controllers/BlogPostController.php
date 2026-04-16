<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlogPostController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = max(0, min((int) $request->query('limit', 0), 50));
        $category = trim((string) $request->query('category', ''));
        $queryText = trim((string) $request->query('q', ''));
        $featuredOnly = filter_var($request->query('featured', null), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        $query = BlogPost::query()
            ->published()
            ->orderByDesc('featured')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($featuredOnly === true) {
            $query->where('featured', true);
        }

        if ($queryText !== '') {
            $queryTextLike = '%' . $this->escapeLike($queryText) . '%';

            $query->where(function (Builder $query) use ($queryTextLike) {
                $query->where('title', 'like', $queryTextLike)
                    ->orWhere('excerpt', 'like', $queryTextLike)
                    ->orWhere('content', 'like', $queryTextLike)
                    ->orWhere('author', 'like', $queryTextLike)
                    ->orWhere('category', 'like', $queryTextLike);
            });
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $posts = $query->get()
            ->map(fn (BlogPost $post) => $this->transformPost($post, false))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $posts,
        ]);
    }

    public function show(string $post): JsonResponse
    {
        $blogPost = BlogPost::query()
            ->published()
            ->where(function ($query) use ($post) {
                $query->where('slug', $post);

                if (ctype_digit($post)) {
                    $query->orWhere('id', (int) $post);
                }
            })
            ->firstOrFail();

        $blogPost->increment('views');
        $blogPost->refresh();

        return response()->json([
            'status' => 'success',
            'data' => $this->transformPost($blogPost, true),
        ]);
    }

    private function transformPost(BlogPost $post, bool $includeContent): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt ?: $this->makeExcerpt($post->content),
            'content' => $includeContent ? $post->content : null,
            'category' => $post->category,
            'tags' => array_values(array_filter((array) $post->tags)),
            'author' => $post->author,
            'status' => $post->status,
            'image' => $this->resolveImageUrl($post->image),
            'views' => (int) $post->views,
            'comments' => (int) $post->comments_count,
            'readTime' => (int) $post->read_time,
            'featured' => (bool) $post->featured,
            'createdAt' => $post->created_at?->toIso8601String(),
            'updatedAt' => $post->updated_at?->toIso8601String(),
            'publishedAt' => $post->published_at?->toIso8601String(),
        ];
    }

    private function makeExcerpt(string $content): string
    {
        $normalized = trim(preg_replace('/\s+/', ' ', strip_tags($content)) ?? '');

        if ($normalized === '') {
            return '';
        }

        return mb_strimwidth($normalized, 0, 220, '...');
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function resolveImageUrl(?string $image): ?string
    {
        if ($image === null || $image === '') {
            return null;
        }

        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
            return $image;
        }

        return asset('storage/' . ltrim($image, '/'));
    }
}

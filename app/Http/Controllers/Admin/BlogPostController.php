<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogPostController extends Controller
{
    public function index(): JsonResponse
    {
        $posts = BlogPost::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (BlogPost $post) => $this->transformPost($post))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $posts,
        ]);
    }

    public function show(BlogPost $blogPost): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->transformPost($blogPost),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $post = BlogPost::create($this->resolvePayload($validated, null, $request));

        return response()->json([
            'status' => 'success',
            'message' => 'Article cree avec succes.',
            'data' => $this->transformPost($post),
        ], 201);
    }

    public function update(Request $request, BlogPost $blogPost): JsonResponse
    {
        $validated = $this->validatePayload($request, $blogPost);

        $blogPost->update($this->resolvePayload($validated, $blogPost, $request));

        return response()->json([
            'status' => 'success',
            'message' => 'Article mis a jour avec succes.',
            'data' => $this->transformPost($blogPost->fresh()),
        ]);
    }

    public function destroy(BlogPost $blogPost): JsonResponse
    {
        $blogPost->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Article supprime avec succes.',
        ]);
    }

    private function validatePayload(Request $request, ?BlogPost $post = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('blog_posts', 'slug')->ignore($post?->id),
            ],
            'excerpt' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'category' => ['required', 'string', 'max:120'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'author' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['published', 'draft', 'scheduled', 'archived'])],
            'image' => ['nullable', 'string', 'max:2048'],
            'image_file' => ['nullable', 'image', 'max:2048'],
            'readTime' => ['nullable', 'integer', 'min:1', 'max:120'],
            'featured' => ['nullable', 'boolean'],
            'publishedAt' => ['nullable', 'date'],
            'views' => ['nullable', 'integer', 'min:0'],
            'comments' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    private function resolvePayload(array $validated, ?BlogPost $post = null, ?Request $request = null): array
    {
        $title = trim($validated['title']);
        $slug = trim((string) ($validated['slug'] ?? ''));
        $resolvedSlug = $slug !== ''
            ? Str::slug($slug)
            : ($post ? $post->slug : $this->generateUniqueSlug($title));

        if ($resolvedSlug === '') {
            $resolvedSlug = $post?->slug ?: $this->generateUniqueSlug($title);
        }

        if (! $post || $post->slug !== $resolvedSlug) {
            $resolvedSlug = $this->generateUniqueSlug($resolvedSlug, $post?->id);
        }

        $publishedAt = $validated['publishedAt'] ?? null;
        if (($validated['status'] ?? 'draft') === 'published' && empty($publishedAt)) {
            $publishedAt = now();
        }

        $resolvedImage = $post?->image;

        if (array_key_exists('image', $validated)) {
            $resolvedImage = $this->normalizeNullableString($validated['image']);
        }

        if ($request?->hasFile('image_file')) {
            $uploadedPath = $request->file('image_file')->store('blog', 'public');

            if ($post) {
                $this->deleteStoredImageIfLocal($post->image);
            }

            $resolvedImage = $uploadedPath;
        } elseif ($post && array_key_exists('image', $validated) && $resolvedImage !== $post->image) {
            $this->deleteStoredImageIfLocal($post->image);
        }

        return [
            'title' => $title,
            'slug' => $resolvedSlug,
            'excerpt' => $this->normalizeNullableString($validated['excerpt'] ?? null),
            'content' => trim($validated['content']),
            'category' => trim($validated['category']),
            'tags' => array_values(array_filter(array_map(
                fn (string $tag) => trim($tag),
                (array) ($validated['tags'] ?? [])
            ))),
            'author' => trim($validated['author']),
            'status' => $validated['status'],
            'image' => $resolvedImage,
            'read_time' => (int) ($validated['readTime'] ?? $this->estimateReadTime($validated['content'])),
            'featured' => (bool) ($validated['featured'] ?? false),
            'published_at' => $publishedAt ?: null,
            'views' => (int) ($validated['views'] ?? $post?->views ?? 0),
            'comments_count' => (int) ($validated['comments'] ?? $post?->comments_count ?? 0),
        ];
    }

    private function transformPost(BlogPost $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt ?: $this->makeExcerpt($post->content),
            'content' => $post->content,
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

    private function generateUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($source) ?: 'article';
        $slug = $baseSlug;
        $suffix = 2;

        while (
            BlogPost::query()
                ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $baseSlug . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }

    private function makeExcerpt(string $content): string
    {
        $normalized = trim(preg_replace('/\s+/', ' ', strip_tags($content)) ?? '');

        if ($normalized === '') {
            return '';
        }

        return mb_strimwidth($normalized, 0, 220, '...');
    }

    private function estimateReadTime(string $content): int
    {
        $wordCount = str_word_count(strip_tags($content));

        return max(1, (int) ceil($wordCount / 180));
    }

    private function normalizeNullableString(?string $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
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

    private function deleteStoredImageIfLocal(?string $image): void
    {
        $relativePath = $this->extractPublicStoragePath($image);

        if ($relativePath === null || $relativePath === '') {
            return;
        }

        if (Storage::disk('public')->exists($relativePath)) {
            Storage::disk('public')->delete($relativePath);
        }
    }

    private function extractPublicStoragePath(?string $image): ?string
    {
        if ($image === null || $image === '') {
            return null;
        }

        $normalized = ltrim($image, '/');

        if (str_starts_with($normalized, 'storage/')) {
            return ltrim(substr($normalized, strlen('storage/')), '/');
        }

        if (str_contains($image, '/storage/')) {
            return ltrim((string) Str::after($image, '/storage/'), '/');
        }

        return null;
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Faq;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Services\MediaService;
use App\Http\Controllers\Controller;
use App\Support\Html\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /blog and GET /blog/{slug} (docs/API_CONTRACT.md §2): published blog
 * posts, newest first. Drafts and scheduled posts are 404 until their time.
 */
class BlogController extends Controller
{
    public const PER_PAGE = 12;

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']]);

        $page = BlogPost::query()->visible()
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['id', 'title', 'slug', 'excerpt', 'image_path', 'image_alt', 'author_name', 'published_at', 'updated_at']);
        $media = $this->mediaFor(collect($page->items()));

        return response()->json([
            'data' => collect($page->items())->map(fn (BlogPost $post) => $this->card($post, $media))->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $post = BlogPost::query()->visible()->where('slug', mb_strtolower($slug))->with(['seo', 'faqs'])->first()
            ?? throw new NotFoundHttpException;
        $seo = $post->seo;
        $media = $this->mediaFor(collect([$post]));
        $plain = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $post->body_html))) ?? '');

        return response()->json(['data' => [
            ...$this->card($post, $media),
            'body_html' => RichText::clean($post->body_html) ?? '',
            'reading_minutes' => max(1, (int) ceil(str_word_count($plain) / 200)),
            'seo' => [
                'title' => $seo?->meta_title ?: $post->title,
                'description' => $seo?->meta_description ?: ($post->excerpt ?: null),
                'canonical' => config('store.storefront_url').$post->url(),
                'robots' => $seo?->robots ?: 'index,follow',
                'og_title' => $seo?->og_title ?: null,
                'og_description' => $seo?->og_description ?: null,
            ],
            'faqs' => $post->faqs->where('is_active', true)
                ->map(fn (Faq $faq) => ['question' => $faq->question, 'answer_html' => RichText::clean($faq->answer_html) ?? ''])
                ->values()->all(),
        ]]);
    }

    /**
     * @param  Collection<string, Media>  $media
     * @return array<string, mixed>
     */
    private function card(BlogPost $post, Collection $media): array
    {
        $file = $post->image_path !== null ? $media->get($post->image_path) : null;

        return [
            'id' => $post->id,
            'title' => $post->title,
            'slug' => $post->slug,
            'url' => $post->url(),
            'excerpt' => $post->excerpt,
            'author_name' => $post->author_name,
            'image' => $post->image_path === null ? null : [
                'url' => Storage::disk(MediaService::DISK)->url($post->image_path),
                'alt' => $post->image_alt ?? '',
                'width' => $file?->width,
                'height' => $file?->height,
            ],
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Library entries (for image width/height) keyed by path, in one query.
     *
     * @param  Collection<int, BlogPost>  $posts
     * @return Collection<string, Media>
     */
    private function mediaFor(Collection $posts): Collection
    {
        $paths = $posts->pluck('image_path')->filter()->unique()->values();

        return $paths->isEmpty() ? collect() : Media::query()->where('disk', MediaService::DISK)
            ->whereIn('path', $paths)->get(['id', 'path', 'width', 'height'])->keyBy('path');
    }
}

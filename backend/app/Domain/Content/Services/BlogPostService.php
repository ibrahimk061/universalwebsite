<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Routing\Exceptions\SlugUnavailable;
use App\Domain\Routing\Services\RedirectManager;
use App\Domain\Routing\Services\SlugRegistry;
use App\Support\Storefront\StorefrontRevalidator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Creates, renames and deletes blog posts. Post slugs live under /blog/,
 * so they don't compete with products and pages; a slug change leaves a
 * 301 from the old /blog/ URL.
 */
final class BlogPostService
{
    /** /blog/page/2/ is the list's second page. */
    private const RESERVED = ['page'];

    public function __construct(
        private readonly RedirectManager $redirects,
        private readonly StorefrontRevalidator $revalidator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws PageRuleViolation
     */
    public function create(array $data): BlogPost
    {
        $post = DB::transaction(function () use ($data) {
            $post = new BlogPost;
            $this->fill($post, $data);
            $post->slug = $this->resolveSlug($data, null, null);
            $post->save();
            $this->redirects->pathIsLive($post->path());

            return $post;
        });
        $this->revalidator->revalidate(['pages'], 'blog post saved');

        return $post;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws PageRuleViolation
     */
    public function update(BlogPost $post, array $data): BlogPost
    {
        $post = DB::transaction(function () use ($post, $data) {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->getKey());
            $oldPath = $post->path();

            $this->fill($post, $data);
            if (array_key_exists('slug', $data)) {
                $post->slug = $this->resolveSlug($data, $post->slug, $post->id);
            }
            $post->save();

            if ($post->path() !== $oldPath) {
                $this->redirects->moved($oldPath, $post->path());
            }

            return $post;
        });
        $this->revalidator->revalidate(['pages'], 'blog post saved');

        return $post;
    }

    public function delete(BlogPost $post): void
    {
        DB::transaction(function () use ($post) {
            $this->redirects->targetRemoved($post->path());
            $post->faqs()->delete();
            $post->seo()->delete();
            $post->delete();
        });
        $this->revalidator->revalidate(['pages'], 'blog post deleted');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(BlogPost $post, array $data): void
    {
        if (array_key_exists('title', $data)) {
            $title = trim(strip_tags((string) $data['title']));
            if ($title === '' || mb_strlen($title) > 191) {
                throw new PageRuleViolation('Enter a title of up to 191 characters.', 'title');
            }
            $post->title = $title;
        } elseif (! $post->exists) {
            throw new PageRuleViolation('Enter a title.', 'title');
        }

        foreach (['excerpt' => 500, 'image_alt' => 191, 'author_name' => 120] as $field => $max) {
            if (array_key_exists($field, $data)) {
                $value = trim(strip_tags((string) ($data[$field] ?? '')));
                if (mb_strlen($value) > $max) {
                    throw new PageRuleViolation("Keep this to {$max} characters.", $field);
                }
                $post->{$field} = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('body_html', $data)) {
            $post->body_html = is_string($data['body_html']) ? $data['body_html'] : null;
        }
        if (array_key_exists('image_path', $data)) {
            $post->image_path = is_string($data['image_path']) && $data['image_path'] !== '' ? $data['image_path'] : null;
        }

        if (array_key_exists('status', $data)) {
            $status = $data['status'] instanceof PageStatus ? $data['status'] : PageStatus::tryFrom((string) $data['status']);
            if ($status === null) {
                throw new PageRuleViolation('Choose Draft or Published.', 'status');
            }
            $post->status = $status;
        }

        if (array_key_exists('published_at', $data)) {
            $value = $data['published_at'];
            $post->published_at = $value === null || $value === '' ? null : Carbon::parse($value);
        }
        // Publishing without a date means "now"; a set date (even a future one) is kept.
        if ($post->status === PageStatus::Published && $post->published_at === null) {
            $post->published_at = now();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveSlug(array $data, ?string $current, ?int $ignoreId): string
    {
        $slug = isset($data['slug']) && is_string($data['slug']) && trim($data['slug']) !== ''
            ? mb_strtolower(trim($data['slug']))
            : ($current ?? SlugRegistry::suggest((string) ($data['title'] ?? '')));

        if ($slug === '') {
            throw new PageRuleViolation('Enter a URL slug: the title has no letters or numbers to build one from.', 'slug');
        }
        if (! SlugRegistry::isValidFormat($slug)) {
            throw new PageRuleViolation(SlugUnavailable::invalid($slug)->getMessage(), 'slug');
        }
        if (in_array($slug, self::RESERVED, true)) {
            throw new PageRuleViolation("/blog/{$slug}/ is used by the store. Choose a different slug.", 'slug');
        }
        $taken = BlogPost::query()->where('slug', $slug)->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
        if ($taken) {
            throw new PageRuleViolation("Another post already uses /blog/{$slug}/. Choose a different slug.", 'slug');
        }

        return $slug;
    }
}

<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Models\Page;
use App\Domain\Routing\Exceptions\SlugUnavailable;
use App\Domain\Routing\Services\RedirectManager;
use App\Domain\Routing\Services\SlugRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Creates, renames and deletes content pages. Pages share the root URL
 * namespace with products and top-level categories (D-3); a slug change
 * leaves a 301 from the old URL.
 */
final class PageService
{
    public function __construct(
        private readonly SlugRegistry $slugs,
        private readonly RedirectManager $redirects,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws PageRuleViolation
     */
    public function create(array $data): Page
    {
        return DB::transaction(function () use ($data) {
            $page = new Page;
            $this->fill($page, $data);
            $page->slug = $this->resolveSlug($data, null);
            $page->save();

            $this->claim($page);
            $this->redirects->pathIsLive($page->slug);

            return $page;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws PageRuleViolation
     */
    public function update(Page $page, array $data): Page
    {
        return DB::transaction(function () use ($page, $data) {
            $page = Page::query()->lockForUpdate()->findOrFail($page->getKey());
            $oldSlug = $page->slug;

            $this->fill($page, $data);
            if (array_key_exists('slug', $data)) {
                $page->slug = $this->resolveSlug($data, $oldSlug);
            }
            $page->save();

            if ($page->slug !== $oldSlug) {
                $this->claim($page);
                $this->redirects->moved($oldSlug, $page->slug);
            }

            return $page;
        });
    }

    public function delete(Page $page): void
    {
        DB::transaction(function () use ($page) {
            $this->slugs->release($page);
            $this->redirects->targetRemoved($page->slug);
            $page->faqs()->delete();
            $page->seo()->delete();
            $page->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(Page $page, array $data): void
    {
        if (array_key_exists('title', $data)) {
            $title = trim(strip_tags((string) $data['title']));
            if ($title === '' || mb_strlen($title) > 191) {
                throw new PageRuleViolation('Enter a title of up to 191 characters.', 'title');
            }
            $page->title = $title;
        } elseif (! $page->exists) {
            throw new PageRuleViolation('Enter a title.', 'title');
        }

        if (array_key_exists('body_html', $data)) {
            $page->body_html = is_string($data['body_html']) ? $data['body_html'] : null;
        }

        if (array_key_exists('status', $data)) {
            $status = $data['status'] instanceof PageStatus ? $data['status'] : PageStatus::tryFrom((string) $data['status']);
            if ($status === null) {
                throw new PageRuleViolation('Choose Draft or Published.', 'status');
            }
            $page->status = $status;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveSlug(array $data, ?string $current): string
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

        return $slug;
    }

    private function claim(Page $page): void
    {
        try {
            $this->slugs->claim($page->slug, $page);
        } catch (SlugUnavailable $e) {
            throw new PageRuleViolation($e->getMessage(), 'slug');
        }
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Domain\Content\Models\Faq;
use App\Domain\Content\Models\Page;
use App\Http\Controllers\Controller;
use App\Support\Html\RichText;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** GET /pages/{slug} (docs/API_CONTRACT.md §2): a published content page. Drafts are 404. */
class PageController extends Controller
{
    public function show(string $slug): JsonResponse
    {
        $page = Page::query()->published()->where('slug', mb_strtolower($slug))->with(['seo', 'faqs'])->first()
            ?? throw new NotFoundHttpException;
        $seo = $page->seo;

        return response()->json(['data' => [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'url' => $page->url(),
            'body_html' => RichText::clean($page->body_html) ?? '',
            'updated_at' => $page->updated_at?->toIso8601String(),
            'seo' => [
                'title' => $seo?->meta_title ?: $page->title,
                'description' => $seo?->meta_description ?: null,
                'canonical' => config('store.storefront_url').$page->url(),
                'robots' => $seo?->robots ?: 'index,follow',
                'og_title' => $seo?->og_title ?: null,
                'og_description' => $seo?->og_description ?: null,
            ],
            'faqs' => $page->faqs->where('is_active', true)
                ->map(fn (Faq $faq) => ['question' => $faq->question, 'answer_html' => RichText::clean($faq->answer_html) ?? ''])
                ->values()->all(),
        ]]);
    }
}

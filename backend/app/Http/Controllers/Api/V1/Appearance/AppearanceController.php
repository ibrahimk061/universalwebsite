<?php

namespace App\Http\Controllers\Api\V1\Appearance;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Appearance\Services\SectionResolver;
use App\Domain\Appearance\Support\Menus;
use App\Domain\Integrations\Services\PublicTracking;
use App\Domain\Media\Models\Media;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /appearance (docs/API_CONTRACT.md §8): the published look of the
 * store. With ?preview=<signed token>, or from the storefront server in
 * draft mode (X-Storefront-Preview + X-Storefront-Secret), it returns the
 * unpublished draft instead, never cached.
 */
class AppearanceController extends Controller
{
    public function __construct(
        private readonly AppearanceService $appearance,
        private readonly SectionResolver $resolver,
    ) {}

    public function show(Request $request): JsonResponse
    {
        [$data, $preview] = $this->document($request);
        $published = $preview ? null : $this->appearance->latestPublished();
        $design = $data['design'];
        $media = Media::query()->whereIn('id', array_filter([
            $design['logo_media_id'], $design['mobile_logo_media_id'], $design['dark_logo_media_id'], $design['favicon_media_id'],
        ]))->get()->keyBy('id');
        $image = function (?int $id) use ($media): ?array {
            $m = $id !== null ? $media->get($id) : null;

            return $m === null ? null : ['url' => $m->url(), 'alt' => $m->alt_text ?: (string) config('store.name'), 'width' => $m->width, 'height' => $m->height];
        };

        return response()->json(['data' => [
            'preview' => $preview,
            'version' => $published === null ? null : ['id' => $published->id, 'published_at' => $published->published_at?->toIso8601String()],
            'store' => ['name' => (string) config('store.name'), 'currency' => (string) config('store.currency'), 'currency_symbol' => (string) config('store.currency_symbol')],
            'theme' => $data['theme'],
            'design' => [
                'colors' => $design['colors'],
                'fonts' => $design['fonts'],
                'radius' => $design['radius'],
                'button_style' => $design['button_style'],
                'header_style' => $design['header_style'],
                'header_color' => $design['header_color'],
                'header_sticky' => (bool) $design['header_sticky'],
                'menu_style' => $design['menu_style'],
                'footer_style' => $design['footer_style'],
                'footer_color' => $design['footer_color'],
                'dark_mode' => $design['dark_mode'],
                'home_seo' => ['title' => $design['home_seo_title'] ?? null, 'description' => $design['home_seo_description'] ?? null],
                'product_card_style' => $design['product_card_style'],
                'logo' => $image($design['logo_media_id']),
                'mobile_logo' => $image($design['mobile_logo_media_id']),
                'logo_dark' => $image($design['dark_logo_media_id']),
                'favicon' => $image($design['favicon_media_id']),
            ],
            'custom_css' => $data['customise']['custom_css'],
            'verification' => (object) $data['customise']['verification'],
            'tracking' => PublicTracking::config(),
            // Online payment options for checkout (cash on delivery is always offered).
            'payment_methods' => array_map(fn (string $key) => ['key' => $key, 'label' => Payment::GATEWAY_LABELS[$key]], PaymentService::activeGateways()),
            'menus' => (object) Menus::resolve($data['menus']),
            'widgets' => (object) array_filter($data['widgets'], fn ($widgets) => $widgets !== []),
            'sections' => $data['sections'],
            'banners' => $this->resolver->banners($data['banners']),
        ]])->header('Cache-Control', $preview ? 'no-store, private' : 'public, max-age=60');
    }

    /** GET /sections?page=home: live homepage sections with resolved products, categories and images. */
    public function sections(Request $request): JsonResponse
    {
        $page = $request->query('page', 'home');
        if ($page !== 'home') {
            abort(404, 'Only the home page has sections for now.');
        }
        [$data, $preview] = $this->document($request);

        return response()->json(['data' => $this->resolver->sections($data['sections'])])
            ->header('Cache-Control', $preview ? 'no-store, private' : 'public, max-age=60');
    }

    /**
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function document(Request $request): array
    {
        $token = $request->query('preview');
        $preview = $token !== null;
        if ($preview && ! $this->appearance->verifyPreviewToken(is_string($token) ? $token : null)) {
            abort(403, 'This preview link has expired. Open a new preview from the admin.');
        }
        // The storefront server reads the draft while an editor previews (draft mode).
        $preview = $preview || AppearanceService::isStorefrontDraftRequest(
            $request->header('X-Storefront-Preview'), $request->header('X-Storefront-Secret'),
        );

        return [$preview ? $this->appearance->draftData() : $this->appearance->live(), $preview];
    }
}

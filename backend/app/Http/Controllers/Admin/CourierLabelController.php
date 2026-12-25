<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Printable courier labels (FlowTech model): one label per page, 100×150 mm
 * thermal (default) or A5. ?orders=REF1,REF2 keeps the given order.
 * Inside the admin panel's auth and two-factor middleware.
 */
class CourierLabelController extends Controller
{
    public const MAX = 100;

    public function __invoke(Request $request, AppearanceService $appearance): Response
    {
        $refs = array_values(array_unique(array_filter(
            explode(',', (string) $request->query('orders', '')),
            fn ($r) => preg_match('/^[A-Z0-9\-]{3,20}$/', $r) === 1,
        )));
        abort_if($refs === [] || count($refs) > self::MAX, 404);

        $orders = Order::query()->whereIn('reference', $refs)->with(['address', 'latestShipment'])->withSum('items', 'quantity')->get()
            ->sortBy(fn (Order $o) => array_search($o->reference, $refs, true))->values();
        abort_if($orders->isEmpty(), 404);
        foreach ($orders as $order) {
            Gate::authorize('view', $order);
        }

        return response()
            ->view('admin.courier-labels', [
                'orders' => $orders,
                'size' => $request->query('size') === 'a5' ? 'a5' : 'thermal',
                'hotline' => $this->hotline($appearance),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /** The phone staff entered in a published "contact" widget, if any. */
    private function hotline(AppearanceService $appearance): ?string
    {
        $phone = collect(Arr::dot((array) ($appearance->live()['widgets'] ?? [])))
            ->first(fn ($v, $k) => str_ends_with((string) $k, '.phone') && is_string($v) && $v !== '');

        return is_string($phone) ? $phone : null;
    }
}

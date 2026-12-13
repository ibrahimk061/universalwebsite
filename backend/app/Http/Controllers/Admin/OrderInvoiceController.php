<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Printable invoice / packing slip for staff (inside the admin panel's
 * auth and two-factor middleware). ?type=slip hides prices.
 */
class OrderInvoiceController extends Controller
{
    public function __invoke(Request $request, string $order): Response
    {
        $record = Order::query()->where('reference', $order)->with(['items', 'address', 'latestShipment'])->firstOrFail();
        Gate::authorize('view', $record);

        return response()
            ->view('admin.order-invoice', ['order' => $record, 'slip' => $request->query('type') === 'slip'])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}

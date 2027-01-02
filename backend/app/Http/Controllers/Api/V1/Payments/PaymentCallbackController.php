<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where bKash/Nagad send the customer back (docs/API_CONTRACT.md §5.3).
 * The query string only identifies the payment: PaymentService asks the
 * gateway's API for the real result before anything is recorded, and a
 * replayed callback changes nothing. The customer is then sent to their
 * order page on the storefront.
 */
class PaymentCallbackController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function __invoke(Request $request, string $gateway): RedirectResponse
    {
        $query = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $request->query());
        $payment = $this->payments->handleCallback($gateway, $query, $request->ip());
        $store = (string) config('store.storefront_url');
        if ($payment === null || $payment->return_url === null) {
            return redirect()->away($store.'/');
        }
        $result = match ($payment->status) {
            'paid' => 'success',
            'cancelled' => 'cancelled',
            'failed' => 'failed',
            default => 'pending',
        };
        $url = $payment->return_url;

        return redirect()->away($url.(str_contains($url, '?') ? '&' : '?').'payment='.$result);
    }
}

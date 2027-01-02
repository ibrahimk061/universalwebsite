<?php

namespace App\Http\Controllers\Api\V1\Orders;

use App\Domain\Cart\Services\CartService;
use App\Domain\Integrations\Services\ServerTracking;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\Services\IdempotencyGuard;
use App\Domain\Orders\Services\OrderPlacementService;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Domain\Payments\Exceptions\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Returns\Enums\ReturnReason;
use App\Domain\Returns\Exceptions\ReturnRuleViolation;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Returns\Services\ReturnService;
use App\Http\Controllers\Api\V1\Cart\CartController;
use App\Http\Controllers\Concerns\ResolvesOptionalCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Orders\PlaceOrderRequest;
use App\Models\User;
use App\Support\Api\ApiProblem;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checkout and guest order lookup (docs/API_CONTRACT.md §5).
 * A guest can only read an order with the access token issued at
 * placement; a signed-in customer can read their own orders. Any other
 * request gets 404, so references cannot be probed.
 */
class OrderController extends Controller
{
    use ResolvesOptionalCustomer;

    public function __construct(
        private readonly CartService $carts,
        private readonly OrderPlacementService $placement,
        private readonly IdempotencyGuard $idempotency,
        private readonly OrderWorkflow $workflow,
        private readonly ReturnService $returns,
        private readonly ServerTracking $tracking,
        private readonly PaymentService $payments,
    ) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $customer = $this->optionalCustomer($request);
        $cartToken = CartController::cartToken($request);
        $data = $request->toData();

        // The same key may only ever mean the same checkout by the same caller.
        $requestHash = hash('sha256', json_encode([
            $request->safe()->all(),
            $customer?->id,
            $cartToken !== null ? CartService::hashToken($cartToken) : null,
        ], JSON_THROW_ON_ERROR));

        [$status, $body] = $this->idempotency->run('orders', (string) $request->header('Idempotency-Key', ''), $requestHash, function () use ($customer, $cartToken, $data, $request) {
            $cart = $this->carts->find($customer, $cartToken)
                ?? throw new ApiProblem(409, 'cart_empty', 'Your cart is empty.');
            $placed = $this->placement->place($cart, $customer, $data);
            $trackingUrl = '/order/'.$placed->order->reference.'?t='.$placed->accessToken;
            $body = ['data' => $this->payload($placed->order, full: true) + [
                'tracking_url' => $trackingUrl,
                'access_token' => $placed->accessToken,
                // Online orders: where to send the customer now. The order exists either way, so a gateway error is reported, not thrown.
                'payment_redirect' => $this->startPayment($placed->order, $trackingUrl, $request->ip()),
            ]];

            return [201, $body, $placed->order->id];
        });

        return response()->json($body, $status);
    }

    /** Starts (or retries) the online payment for an order; returns the gateway page to open. */
    public function pay(Request $request, string $reference): JsonResponse
    {
        $order = $this->authorisedOrder($request, $reference);
        $token = $request->query('t');
        $returnPath = '/order/'.$order->reference.(is_string($token) && $token !== '' ? '?t='.rawurlencode($token) : '');
        try {
            $url = $this->payments->start($order, (string) config('store.storefront_url').$returnPath, $request->ip());
        } catch (PaymentException $e) {
            throw new ApiProblem(409, 'payment_unavailable', $e->getMessage());
        }

        return response()->json(['data' => ['redirect_url' => $url]], 201);
    }

    /** @return array{url: string|null, error: string|null}|null */
    private function startPayment(Order $order, string $trackingUrl, ?string $ip): ?array
    {
        if ($order->payment_method === 'cod') {
            return null;
        }
        try {
            return ['url' => $this->payments->start($order, (string) config('store.storefront_url').$trackingUrl, $ip), 'error' => null];
        } catch (PaymentException $e) {
            return ['url' => null, 'error' => $e->getMessage()];
        }
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->authorisedOrder($request, $reference), full: false)]);
    }

    /** Marks the browser purchase event as sent, so it is never fired twice (docs/TRACKING.md §3). */
    public function purchaseSent(Request $request, string $reference): JsonResponse
    {
        $order = $this->authorisedOrder($request, $reference);
        $ids = $request->validate([
            'ga_client_id' => ['nullable', 'string', 'max:50'],
            'fbp' => ['nullable', 'string', 'max:100'],
            'fbc' => ['nullable', 'string', 'max:600'],
            'user_agent' => ['nullable', 'string', 'max:500'],
        ]);
        // The storefront calls this only after the shopper accepted cookies (D-18); it also starts the server-side Purchase.
        // The IP is the shopper's (TrustStorefrontClientIp); the storefront forwards the browser's user agent.
        $this->tracking->purchaseReported($order, $ids, $request->ip(), $ids['user_agent'] ?? null);

        return response()->json(['data' => ['purchase_sent' => true]]);
    }

    /**
     * Customer return request (D-9), multipart: items[n][order_item_id], items[n][quantity],
     * reason, details, photos[] (1–3 JPEG/PNG/WebP up to 5 MB). Throttled: "returns".
     */
    public function requestReturn(Request $request, string $reference): JsonResponse
    {
        $order = $this->authorisedOrder($request, $reference);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:999'],
            'reason' => ['required', 'string', Rule::in(array_keys(ReturnReason::options()))],
            'details' => ['nullable', 'string', 'max:1000'],
            'photos' => ['required', 'array', 'min:1', 'max:'.ReturnService::MAX_PHOTOS],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'],
        ], ['photos.required' => 'Add at least one photo of the item.', 'photos.*.max' => 'Each photo can be up to 5 MB.']);
        $customer = $this->optionalCustomer($request);
        try {
            $this->returns->request($order, $customer instanceof User ? $customer : null, $data['items'], $data['reason'], $data['details'] ?? null, $request->file('photos', []));
        } catch (ReturnRuleViolation $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return response()->json(['data' => $this->payload($order->fresh() ?? $order, full: false)], 201);
    }

    /** Customer cancel (D-8): only while the order is pending. */
    public function cancel(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $order = $this->authorisedOrder($request, $reference);
        try {
            $this->workflow->cancelByCustomer($order, $data['reason'] ?? null);
        } catch (OrderRuleViolation $e) {
            throw new ApiProblem(409, 'cannot_cancel', $e->getMessage());
        }

        return response()->json(['data' => $this->payload($order->fresh() ?? $order, full: false)]);
    }

    private function authorisedOrder(Request $request, string $reference): Order
    {
        $order = Order::query()->where('reference', strtoupper($reference))->first();
        $customer = $this->optionalCustomer($request);
        $token = $request->query('t');

        $allowed = $order !== null && (
            ($customer instanceof User && $order->user_id === $customer->id)
            || $order->tokenMatches(is_string($token) ? $token : null)
        );
        if (! $allowed) {
            abort(404, 'Order not found.');
        }

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Order $order, bool $full): array
    {
        $order->loadMissing(['items', 'address', 'statusHistory', 'payments']);
        $address = $order->address;

        return [
            'reference' => $order->reference,
            'status' => $order->status->value,
            'payment_status' => $order->payment_status->value,
            'fulfilment_status' => $order->fulfilment_status->value,
            'payment_method' => $order->payment_method,
            'payment' => $this->paymentPayload($order),
            'placed_at' => $order->placed_at->toIso8601String(),
            'can_cancel' => $order->status->value === 'pending',
            'returns' => $this->returnsPayload($order),
            'tracking' => ['purchase_sent' => $order->purchase_tracked_at !== null, 'event_id' => $order->reference],
            'customer' => [
                'name' => $order->customer_name,
                'phone' => $full ? $order->customer_phone : self::maskPhone($order->customer_phone),
            ],
            'address' => $address === null ? null : [
                'district' => $address->district,
                'police_station' => $address->police_station,
                // Guest lookup links can be forwarded, so the street address is only returned at placement.
                'address_line' => $full ? $address->address_line : null,
                'landmark' => $full ? $address->landmark : null,
            ],
            'shipping' => ['title' => $order->shipping_method_title, 'cost' => Money::toArray($order->shipping_amount)],
            'items' => $order->items->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'product_name' => $item->product_name,
                'variant_label' => $item->variant_label,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'unit_price' => Money::toArray($item->unit_price_amount),
                'line_total' => Money::toArray($item->line_total_amount),
                'discount' => Money::toArray($item->discount_amount),
                'vat_rate' => rtrim(rtrim(number_format($item->vat_rate_bp / 100, 2, '.', ''), '0'), '.'),
                'vat' => Money::toArray($item->vat_amount),
                'bundle_components' => $item->bundle_components,
            ])->all(),
            'coupon' => $order->coupon_code,
            'totals' => [
                'subtotal' => Money::toArray($order->subtotal_amount),
                'vat' => Money::toArray($order->vat_amount),
                'discount' => Money::toArray($order->discount_amount),
                'shipping' => Money::toArray($order->shipping_amount),
                'total' => Money::toArray($order->grand_total_amount),
            ],
            'timeline' => $order->statusHistory->where('field', 'status')->map(fn (OrderStatusHistory $h) => [
                'status' => $h->to, 'at' => $h->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function paymentPayload(Order $order): array
    {
        $toPay = $this->payments->amountToPay($order);

        return [
            'plan' => $order->payment_plan,
            'paid' => Money::toArray($order->paid_amount),
            'due' => Money::toArray($order->amountDue()),
            // Online orders not yet paid: the customer can (re)try from the order page.
            'can_pay' => $toPay > 0 && in_array($order->payment_method, PaymentService::activeGateways(), true),
            'pay_amount' => Money::toArray($toPay),
            'payments' => $order->payments->where('gateway', '!=', 'cash')->map(fn (Payment $p) => [
                'gateway' => $p->gateway,
                'amount' => Money::toArray($p->amount),
                'status' => $p->status,
                'trx_id' => $p->status === 'paid' ? $p->gateway_trx_id : null,
                'at' => ($p->paid_at ?? $p->created_at)->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Return window, what can still be returned, and the order's requests.
     *
     * @return array<string, mixed>
     */
    private function returnsPayload(Order $order): array
    {
        $ends = $this->returns->windowEndsAt($order);
        $requests = ReturnRequest::query()->where('order_id', $order->id)->with('items.orderItem')->orderBy('id')->get();

        return [
            'window_ends_at' => $ends?->toIso8601String(),
            'can_request' => $this->returns->canRequest($order),
            'returnable' => $order->status === OrderStatus::Delivered ? (object) $this->returns->returnableQuantities($order) : (object) [],
            'reasons' => collect(ReturnReason::cases())->map(fn (ReturnReason $r) => ['value' => $r->value, 'label' => $r->label()])->all(),
            'requests' => $requests->map(fn (ReturnRequest $r) => [
                'reference' => $r->reference,
                'status' => $r->status->value,
                'status_label' => $r->status->label(),
                'reason' => $r->reason->label(),
                'items' => $r->items->map(fn ($i) => ['product_name' => $i->orderItem->product_name, 'variant_label' => $i->orderItem->variant_label, 'quantity' => $i->quantity])->all(),
                'rejection_reason' => $r->rejection_reason,
                'refund' => $r->refund_amount === null ? null : ['amount' => Money::toArray($r->refund_amount), 'method' => ReturnRequest::REFUND_METHODS[$r->refund_method] ?? $r->refund_method, 'at' => $r->refunded_at?->toIso8601String()],
                'created_at' => $r->created_at->toIso8601String(),
            ])->all(),
        ];
    }

    private static function maskPhone(string $e164): string
    {
        $local = str_starts_with($e164, '+88') ? substr($e164, 3) : $e164;

        return substr($local, 0, 3).str_repeat('*', max(0, strlen($local) - 5)).substr($local, -2);
    }
}

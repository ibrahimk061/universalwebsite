<?php

namespace Tests\Feature\Payments;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Domain\Payments\Gateways\BkashGateway;
use App\Domain\Payments\Gateways\NagadGateway;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Services\ShippingService;
use App\Domain\Tax\Services\VatService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Online payments (owner, 2027-01-02): bKash/Nagad, delivery charge in
 * advance or the full amount; marked paid only from the gateway's API.
 * Order total in these tests: 2 × ৳500 + 5% VAT + ৳60 delivery = ৳1,110.
 */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = 111000;

    private const DELIVERY = 6000;

    private User $owner;

    private Category $category;

    private ShippingMethod $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['store.storefront_url' => 'https://shop.test']);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
        app(VatService::class)->save(null, ['name' => 'Standard', 'rate' => '5', 'is_default' => true], $this->owner);
        $zone = app(ShippingService::class)->saveZone(null, ['name' => 'Dhaka', 'regions' => [['district' => 'Dhaka']]], $this->owner);
        $this->home = app(ShippingService::class)->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home delivery', 'cost' => self::DELIVERY], $this->owner);
    }

    private function bkashOn(): void
    {
        app(IntegrationService::class)->save('bkash', ['is_active' => true, 'values' => [
            'environment' => 'sandbox', 'app_key' => 'ak', 'app_secret' => 'as', 'username' => 'u', 'password' => 'p',
        ]], $this->owner);
    }

    private function variant(): ProductVariant
    {
        return app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'Towel '.($code = Str::lower(Str::random(5))), 'product_code' => 'T-'.$code,
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => 50000],
        ], $this->owner)->variants()->firstOrFail();
    }

    private function placeOrder(string $method, ?string $plan): TestResponse
    {
        $this->flushHeaders();
        $cart = $this->json('POST', '/api/v1/cart/items', ['variant_id' => $this->variant()->id, 'quantity' => 2])->assertCreated()->json('data.token');

        return $this->json('POST', '/api/v1/orders', [
            'customer' => ['name' => 'Rahima Akter', 'phone' => '01712 345678'],
            'address' => ['district' => 'Dhaka', 'police_station' => 'Gulshan', 'address_line' => 'House 1, Road 2'],
            'shipping_method_id' => $this->home->id,
            'payment_method' => $method,
            'payment_plan' => $plan,
            'expected_total' => self::TOTAL,
        ], ['X-Cart-Token' => $cart, 'Idempotency-Key' => (string) Str::uuid()]);
    }

    /** @var array<string, mixed> bKash answer for execute and payment/status */
    private array $bkashStatus = [];

    private bool $bkashFaked = false;

    private int $bkashCreated = 0;

    /** @param  array<string, mixed>  $status  answer for execute and payment/status (later calls change it) */
    private function fakeBkash(array $status): void
    {
        $this->bkashStatus = $status;
        if ($this->bkashFaked) {
            return;
        }
        $this->bkashFaked = true;
        Http::fake([
            '*/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok', 'expires_in' => 3600, 'statusCode' => '0000']),
            '*/tokenized/checkout/create' => fn (Request $r) => Http::response([
                'statusCode' => '0000', 'paymentID' => 'TR00'.(++$this->bkashCreated), 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=TR00'.$this->bkashCreated,
                'amount' => $r['amount'], 'merchantInvoiceNumber' => $r['merchantInvoiceNumber'],
            ]),
            '*/tokenized/checkout/execute' => fn () => Http::response($this->bkashStatus),
            '*/tokenized/checkout/payment/status' => fn () => Http::response($this->bkashStatus),
        ]);
    }

    private function completed(string $amount, string $invoice): array
    {
        return ['statusCode' => '0000', 'paymentID' => 'TR001', 'transactionStatus' => 'Completed', 'trxID' => 'BK7XYZ',
            'amount' => $amount, 'merchantInvoiceNumber' => $invoice, 'customerMsisdn' => '01770618575'];
    }

    public function test_bkash_advance_pays_the_delivery_charge_once_and_the_courier_collects_the_rest(): void
    {
        $this->bkashOn();
        $this->fakeBkash($this->completed('60.00', 'PLACEHOLDER'));
        $placed = $this->placeOrder('bkash', 'advance')->assertCreated();
        $this->assertSame('https://sandbox.payment.bkash.com/?paymentId=TR001', $placed->json('data.payment_redirect.url'));

        /** @var Order $order */
        $order = Order::query()->firstOrFail();
        $payment = $order->payments()->firstOrFail();
        $this->assertSame(['advance', 'pending', self::DELIVERY], [$payment->purpose, $payment->status, $payment->amount]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create') && $r['amount'] === '60.00'
            && $r['callbackURL'] === route('api.v1.payments.callback', ['gateway' => 'bkash']) && $r->header('Authorization')[0] === 'tok');

        $this->fakeBkash($this->completed('60.00', BkashGateway::invoice($payment)));
        $this->get('/api/v1/payments/bkash/callback?paymentID=TR001&status=success')
            ->assertRedirect('https://shop.test'.$placed->json('data.tracking_url').'&payment=success');

        $order->refresh();
        $this->assertSame([PaymentStatus::PartiallyPaid, self::DELIVERY, self::TOTAL - self::DELIVERY], [$order->payment_status, $order->paid_amount, $order->amountDue()]);
        $this->assertSame(['paid', 'BK7XYZ', '017*****575'], [$payment->fresh()->status, $payment->fresh()->gateway_trx_id, $payment->fresh()->payer_account]);

        // A replayed callback records nothing twice.
        $this->get('/api/v1/payments/bkash/callback?paymentID=TR001&status=success')->assertRedirect();
        $this->assertSame(self::DELIVERY, $order->fresh()->paid_amount);

        // The order page offers nothing more to pay online; the rest is cash on delivery.
        $this->getJson('/api/v1/orders/'.$order->reference.'?t='.$placed->json('data.access_token'))->assertOk()
            ->assertJsonPath('data.payment.plan', 'advance')
            ->assertJsonPath('data.payment.can_pay', false)
            ->assertJsonPath('data.payment.due.amount', self::TOTAL - self::DELIVERY)
            ->assertJsonPath('data.payment.payments.0.trx_id', 'BK7XYZ');

        // Cash collected records only the remainder.
        $workflow = app(OrderWorkflow::class);
        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Packed] as $to) {
            $workflow->transition($order, $to, $this->owner);
        }
        $workflow->ship($order, $this->owner, 'steadfast', 'SF1');
        $workflow->markCodCollected($order, $this->owner);
        $order->refresh();
        $this->assertSame([PaymentStatus::Paid, self::TOTAL, 0], [$order->payment_status, $order->paid_amount, $order->amountDue()]);
        $this->assertSame(self::TOTAL - self::DELIVERY, $order->latestShipment->cod_collected_amount);
        $this->assertSame(self::TOTAL - self::DELIVERY, (int) Payment::query()->where('gateway', 'cash')->value('amount'));

        // Staff see the payments on the order and the gateway settings under Integrations.
        $this->owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($this->owner);
        $this->get('/admin/orders/'.$order->reference)->assertOk()->assertSee('Payments')->assertSee('BK7XYZ')->assertSee('bKash, delivery charge in advance');
        $this->get('/admin/integrations/payments')->assertOk()->assertSee('bKash');
    }

    public function test_a_browser_redirect_alone_never_marks_a_payment_paid(): void
    {
        $this->bkashOn();
        $this->fakeBkash(['statusCode' => '0000', 'paymentID' => 'TR001', 'transactionStatus' => 'Initiated']);
        $placed = $this->placeOrder('bkash', 'full')->assertCreated();

        // "status=success" in the URL, but bKash says the payment is not completed.
        $this->get('/api/v1/payments/bkash/callback?paymentID=TR001&status=success')
            ->assertRedirect('https://shop.test'.$placed->json('data.tracking_url').'&payment=pending');
        $this->assertSame(PaymentStatus::Unpaid, Order::query()->firstOrFail()->payment_status);

        // Unknown payment IDs go to the home page and change nothing.
        $this->get('/api/v1/payments/bkash/callback?paymentID=NOPE&status=success')->assertRedirect('https://shop.test/');

        // A different amount from the gateway is never recorded as paid.
        $payment = Payment::query()->firstOrFail();
        $this->fakeBkash($this->completed('1.00', BkashGateway::invoice($payment)));
        $this->get('/api/v1/payments/bkash/callback?paymentID=TR001&status=success')->assertRedirect();
        $this->assertSame(['failed', 0], [$payment->fresh()->status, Order::query()->firstOrFail()->paid_amount]);

        // The customer can try again from the order page.
        $this->fakeBkash(['statusCode' => '0000', 'transactionStatus' => 'Initiated']);
        $this->postJson('/api/v1/orders/'.$placed->json('data.reference').'/payments?t='.$placed->json('data.access_token'))
            ->assertCreated()->assertJsonPath('data.redirect_url', 'https://sandbox.payment.bkash.com/?paymentId=TR002');
    }

    public function test_reconcile_settles_payments_whose_customer_never_came_back(): void
    {
        $this->bkashOn();
        $this->fakeBkash(['statusCode' => '0000', 'transactionStatus' => 'Initiated']);
        $this->placeOrder('bkash', 'full')->assertCreated();
        $payment = Payment::query()->firstOrFail();
        $payment->forceFill(['created_at' => now()->subMinutes(10)])->save();

        $this->fakeBkash($this->completed('1110.00', BkashGateway::invoice($payment)));
        $this->assertSame(1, app(PaymentService::class)->reconcile());
        $order = Order::query()->firstOrFail();
        $this->assertSame([PaymentStatus::Paid, self::TOTAL], [$order->payment_status, $order->paid_amount]);
        $this->assertSame(0, app(PaymentService::class)->reconcile());
    }

    public function test_checkout_rules_for_online_payment(): void
    {
        // Not switched on: refused, and checkout does not offer it.
        $this->placeOrder('bkash', 'advance')->assertUnprocessable()->assertJsonValidationErrors(['payment_method'], 'error.fields');
        $this->getJson('/api/v1/appearance')->assertOk()->assertJsonPath('data.payment_methods', []);

        $this->bkashOn();
        $this->getJson('/api/v1/appearance')->assertOk()->assertJsonPath('data.payment_methods', [['key' => 'bkash', 'label' => 'bKash']]);
        $this->placeOrder('bkash', null)->assertUnprocessable()->assertJsonValidationErrors(['payment_plan'], 'error.fields');

        // Free delivery: there is no delivery charge to pay in advance.
        $this->home->forceFill(['cost' => 0])->save();
        $this->placeOrder('bkash', 'advance')->assertStatus(409)->assertJsonPath('error.code', 'advance_unavailable');

        // A gateway error still leaves a placed order the customer can pay later.
        $this->home->forceFill(['cost' => self::DELIVERY])->save();
        Http::fake(['*/token/grant' => Http::response(['statusCode' => '2001', 'statusMessage' => 'Invalid App Key'])]); // no bKash fake yet in this test
        $placed = $this->placeOrder('bkash', 'full')->assertCreated();
        $this->assertNull($placed->json('data.payment_redirect.url'));
        $this->assertStringContainsString('bKash refused', (string) $placed->json('data.payment_redirect.error'));
        $this->assertSame('failed', Payment::query()->firstOrFail()->status);
    }

    public function test_nagad_payment_is_encrypted_signed_and_verified(): void
    {
        $merchant = openssl_pkey_new(['private_key_bits' => 2048]);
        $nagad = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($merchant, $merchantPrivate);
        openssl_pkey_export($nagad, $nagadPrivate);
        $merchantPublic = openssl_pkey_get_details($merchant)['key'];
        $nagadPublic = openssl_pkey_get_details($nagad)['key'];
        app(IntegrationService::class)->save('nagad', ['is_active' => true, 'values' => [
            'environment' => 'sandbox', 'merchant_id' => '683002007104225',
            // Keys pasted without PEM lines, as the Nagad panel shows them.
            'merchant_private_key' => preg_replace('/-----[^-]+-----|\s/', '', $merchantPrivate), 'pg_public_key' => $nagadPublic,
        ]], $this->owner);

        $seen = [];
        Http::fake([
            '*/check-out/initialize/*' => function (Request $r) use ($nagadPrivate, $merchantPublic, &$seen) {
                openssl_private_decrypt(base64_decode($r['sensitiveData']), $json, $nagadPrivate);
                $seen['init'] = json_decode($json, true);
                $answer = json_encode(['paymentReferenceId' => 'NGREF1', 'challenge' => 'c-from-nagad', 'acceptDateTime' => '20270102120000']);
                openssl_public_encrypt($answer, $enc, $merchantPublic);
                openssl_sign($answer, $sig, $nagadPrivate, OPENSSL_ALGO_SHA256);

                return Http::response(['sensitiveData' => base64_encode($enc), 'signature' => base64_encode($sig)]);
            },
            '*/check-out/complete/NGREF1' => function (Request $r) use ($nagadPrivate, &$seen) {
                openssl_private_decrypt(base64_decode($r['sensitiveData']), $json, $nagadPrivate);
                $seen['complete'] = json_decode($json, true);

                return Http::response(['status' => 'Success', 'callBackUrl' => 'https://sandbox.mynagad.com/pay/NGREF1']);
            },
            '*/verify/payment/NGREF1' => function () use (&$seen) {
                return Http::response([
                    'merchantId' => '683002007104225', 'orderId' => $seen['init']['orderId'], 'paymentRefId' => 'NGREF1',
                    'amount' => '60', 'status' => 'Success', 'statusCode' => '000', 'issuerPaymentRefNo' => 'NG55',
                ]);
            },
        ]);

        $placed = $this->placeOrder('nagad', 'advance')->assertCreated();
        $this->assertSame('https://sandbox.mynagad.com/pay/NGREF1', $placed->json('data.payment_redirect.url'));
        $payment = Payment::query()->firstOrFail();
        $this->assertSame(NagadGateway::orderId($payment), $seen['init']['orderId']);
        $this->assertSame(['050', '60.00', 'c-from-nagad'], [$seen['complete']['currencyCode'], $seen['complete']['amount'], $seen['complete']['challenge']]);

        $this->get('/api/v1/payments/nagad/callback?payment_ref_id=NGREF1&status=Success&order_id=x')
            ->assertRedirect('https://shop.test'.$placed->json('data.tracking_url').'&payment=success');
        $this->assertSame(['paid', 'NG55'], [$payment->fresh()->status, $payment->fresh()->gateway_trx_id]);
        $this->assertSame(PaymentStatus::PartiallyPaid, Order::query()->firstOrFail()->payment_status);
    }
}

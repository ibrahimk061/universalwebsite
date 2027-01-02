<?php

namespace App\Domain\Payments\Services;

use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Exceptions\PaymentException;
use App\Domain\Payments\Gateways\BkashGateway;
use App\Domain\Payments\Gateways\GatewayResult;
use App\Domain\Payments\Gateways\NagadGateway;
use App\Domain\Payments\Gateways\PaymentGateway;
use App\Domain\Payments\Models\Payment;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Online payments (owner, 2027-01-02): bKash and Nagad. The customer picks
 * a plan at checkout: "advance" pays only the delivery charge now and the
 * courier collects the rest; "full" pays everything now. An order is
 * marked paid only from the gateway's own API answer (complete/check),
 * and settling is idempotent: a payment is recorded at most once however
 * often the callback or the reconcile job sees it.
 */
final class PaymentService
{
    public const GATEWAYS = ['bkash' => BkashGateway::class, 'nagad' => NagadGateway::class];

    public const PLANS = ['advance', 'full'];

    /** Order statuses in which the customer may still pay online. */
    private const PAYABLE_STATUSES = ['pending', 'confirmed', 'on_hold', 'processing', 'packed'];

    /** @return list<string> gateways staff have switched on */
    public static function activeGateways(): array
    {
        return Integration::query()->whereIn('provider', array_keys(self::GATEWAYS))->where('is_active', true)
            ->orderBy('provider')->pluck('provider')->all();
    }

    public function gateway(string $key, ?string $clientIp = null): PaymentGateway
    {
        $class = self::GATEWAYS[$key] ?? throw new PaymentException('This payment method is not available.');
        $integration = Integration::query()->where('provider', $key)->where('is_active', true)->first()
            ?? throw new PaymentException('This payment method is not available right now.');

        return $class === NagadGateway::class ? new NagadGateway($integration, $clientIp) : new $class($integration);
    }

    /** Amount the customer would pay online now for the order's plan (0 = nothing to pay). */
    public function amountToPay(Order $order): int
    {
        if (! array_key_exists($order->payment_method, self::GATEWAYS) || ! in_array($order->status->value, self::PAYABLE_STATUSES, true)) {
            return 0;
        }
        if ($order->payment_plan === 'advance') {
            return $order->paid_amount > 0 ? 0 : min($order->shipping_amount, $order->grand_total_amount);
        }

        return $order->amountDue();
    }

    /**
     * Starts a new payment attempt and returns the gateway page to send the customer to.
     *
     * @param  string  $returnUrl  storefront page to show afterwards (kept encrypted)
     */
    public function start(Order $order, string $returnUrl, ?string $clientIp = null): string
    {
        $amount = $this->amountToPay($order);
        if ($amount <= 0) {
            throw new PaymentException('There is nothing to pay online for this order.');
        }
        $gateway = $this->gateway($order->payment_method, $clientIp);

        $payment = $order->payments()->create([
            'gateway' => $order->payment_method,
            'purpose' => $order->payment_plan === 'advance' ? 'advance' : 'full',
            'amount' => $amount,
            'currency' => $order->currency,
            'status' => 'initiated',
            'return_url' => $returnUrl,
        ]);
        $payment->setRelation('order', $order);

        try {
            $checkout = $gateway->start($payment, route('api.v1.payments.callback', ['gateway' => $payment->gateway]));
        } catch (PaymentException $e) {
            $payment->forceFill(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 255)])->save();
            IntegrationService::log($payment->gateway, 'payment_start', false, $e->getMessage(), ['order' => $order->reference, 'payment_id' => $payment->id]);
            throw $e;
        }
        $payment->forceFill(['status' => 'pending', 'gateway_payment_id' => $checkout->gatewayPaymentId])->save();
        IntegrationService::log($payment->gateway, 'payment_start', true, null, ['order' => $order->reference, 'payment_id' => $payment->id]);

        return $checkout->redirectUrl;
    }

    /**
     * The customer came back from the gateway. Returns the payment (for the
     * storefront redirect) or null when the callback names no payment of ours.
     *
     * @param  array<string, mixed>  $query
     */
    public function handleCallback(string $gatewayKey, array $query, ?string $clientIp = null): ?Payment
    {
        $id = match ($gatewayKey) {
            'bkash' => $query['paymentID'] ?? null,
            'nagad' => $query['payment_ref_id'] ?? null,
            default => null,
        };
        if (! is_string($id) || $id === '' || strlen($id) > 100) {
            return null;
        }
        $payment = Payment::query()->where('gateway', $gatewayKey)->where('gateway_payment_id', $id)->with('order')->first();
        if ($payment === null) {
            return null;
        }
        if ($payment->isOpen()) {
            try {
                $result = $this->gateway($gatewayKey, $clientIp)->complete($payment, $query);
                $this->settle($payment, $result);
            } catch (PaymentException $e) {
                // Left open: the reconcile job asks the gateway again.
                IntegrationService::log($gatewayKey, 'payment_callback', false, $e->getMessage(), ['payment_id' => $payment->id]);
            }
        }

        return $payment->fresh(['order']) ?? $payment;
    }

    /** Asks the gateway again about payments whose customer never came back (scheduler, every 5 minutes). */
    public function reconcile(): int
    {
        $settled = 0;
        Payment::query()->whereIn('status', Payment::OPEN)->whereIn('gateway', array_keys(self::GATEWAYS))
            ->where('created_at', '<=', now()->subMinutes(3))->with('order')->orderBy('id')->limit(100)
            ->get()->each(function (Payment $payment) use (&$settled) {
                if ($payment->gateway_payment_id === null) {
                    $payment->forceFill(['status' => 'failed', 'failure_reason' => 'The gateway never started this payment.'])->save();

                    return;
                }
                try {
                    $result = $this->gateway($payment->gateway)->check($payment);
                } catch (PaymentException $e) {
                    IntegrationService::log($payment->gateway, 'payment_check', false, $e->getMessage(), ['payment_id' => $payment->id]);

                    return;
                }
                if ($result->status === GatewayResult::PENDING && $payment->created_at->lt(now()->subDay())) {
                    $result = new GatewayResult(GatewayResult::CANCELLED, message: 'Not completed within a day.', raw: $result->raw);
                }
                $this->settle($payment, $result);
                $settled++;
            });

        return $settled;
    }

    /** Records the gateway's verified answer once, in one transaction with the order. */
    public function settle(Payment $payment, GatewayResult $result): Payment
    {
        return DB::transaction(function () use ($payment, $result) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                return $locked; // Already recorded (callback and reconcile raced, or a replayed callback).
            }
            $locked->gateway_response = $result->raw;

            if ($result->status === GatewayResult::PAID) {
                if ($result->amount !== $locked->amount) {
                    // Never record a different amount as paid: staff check it with the gateway.
                    $locked->forceFill(['status' => 'failed', 'failure_reason' => 'Amount from the gateway did not match. Check this payment in the merchant panel.'])->save();
                    Log::warning('Payment amount mismatch', ['payment_id' => $locked->id, 'expected' => $locked->amount, 'reported' => $result->amount]);
                    IntegrationService::log($locked->gateway, 'payment_amount_mismatch', false, 'Amount did not match', ['payment_id' => $locked->id]);

                    return $locked;
                }
                $locked->forceFill(['status' => 'paid', 'gateway_trx_id' => $result->trxId, 'payer_account' => $result->payerAccount, 'paid_at' => now()])->save();
                $this->addToOrder($locked, null, $locked->gatewayLabel().' payment '.Money::format($locked->amount).($result->trxId ? ' (TrxID '.$result->trxId.')' : ''));
                IntegrationService::log($locked->gateway, 'payment_paid', true, null, ['payment_id' => $locked->id]);

                return $locked;
            }
            if ($result->status === GatewayResult::PENDING) {
                $locked->save();

                return $locked;
            }
            $locked->forceFill(['status' => $result->status === GatewayResult::CANCELLED ? 'cancelled' : 'failed', 'failure_reason' => $result->message !== null ? mb_substr($result->message, 0, 255) : null])->save();

            return $locked;
        });
    }

    /**
     * Cash the courier or staff collected: the rest of the order total.
     * Called by OrderWorkflow::markCodCollected inside its order lock.
     */
    public function recordCashCollection(Order $order, User $actor): Payment
    {
        $due = $order->amountDue();
        if ($due <= 0) {
            throw new PaymentException('Nothing is left to collect for this order.');
        }
        $payment = $order->payments()->create([
            'gateway' => 'cash', 'purpose' => 'collection', 'amount' => $due, 'currency' => $order->currency,
            'status' => 'paid', 'recorded_by' => $actor->id, 'paid_at' => now(),
        ]);
        $this->addToOrder($payment, $actor, 'Cash collected '.Money::format($due));

        return $payment;
    }

    private function addToOrder(Payment $payment, ?User $actor, string $note): void
    {
        $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        $from = $order->payment_status;
        $order->paid_amount += $payment->amount;
        $to = $order->paid_amount >= $order->grand_total_amount ? PaymentStatus::Paid : PaymentStatus::PartiallyPaid;
        if ($order->paid_amount > $order->grand_total_amount) {
            $note .= '. Overpaid by '.Money::format($order->paid_amount - $order->grand_total_amount).': refund the difference.';
        }
        $order->payment_status = $to;
        $order->save();
        $order->statusHistory()->create([
            'field' => 'payment_status', 'from' => $from->value, 'to' => $to->value,
            'actor_id' => $actor?->id, 'note' => mb_substr($note, 0, 500),
        ]);
    }
}

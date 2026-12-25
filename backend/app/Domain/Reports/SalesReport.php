<?php

namespace App\Domain\Reports;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Returns\Models\ReturnRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sales figures for a date range in Bangladesh time. "Orders" are orders
 * placed in the range, minus cancelled and failed ones. Amounts are order
 * totals (items after discount, VAT and delivery), not profit: the website
 * has no cost prices.
 */
final class SalesReport
{
    public const MAX_DAYS = 366;

    public const EXCLUDED = [OrderStatus::Cancelled, OrderStatus::Failed];

    public readonly Carbon $fromUtc;

    public readonly Carbon $toUtc;

    public function __construct(public readonly Carbon $from, public readonly Carbon $to)
    {
        if ($to->lt($from)) {
            throw new InvalidArgumentException('The end date is before the start date.');
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw new InvalidArgumentException('Choose a range of up to '.self::MAX_DAYS.' days.');
        }
        $this->fromUtc = $from->copy()->startOfDay()->utc();
        $this->toUtc = $to->copy()->endOfDay()->utc();
    }

    /** Dates as Y-m-d in the store's display time zone. */
    public static function forDates(string $from, string $to): self
    {
        $tz = (string) config('store.display_timezone');

        return new self(Carbon::parse($from, $tz)->startOfDay(), Carbon::parse($to, $tz)->startOfDay());
    }

    /** @return Builder<Order> */
    public function placed(): Builder
    {
        return Order::query()->whereBetween('placed_at', [$this->fromUtc, $this->toUtc]);
    }

    /** @return Builder<Order> */
    public function counted(): Builder
    {
        return $this->placed()->whereNotIn('status', self::EXCLUDED);
    }

    /** @return array<string, int> amounts in paisa */
    public function summary(): array
    {
        $row = $this->counted()->toBase()->selectRaw(
            'COUNT(*) AS orders, COALESCE(SUM(grand_total_amount), 0) AS value, COALESCE(SUM(discount_amount), 0) AS discount,'
            .' COALESCE(SUM(vat_amount), 0) AS vat, COALESCE(SUM(shipping_amount), 0) AS delivery'
        )->first();
        $orders = (int) ($row->orders ?? 0);
        $value = (int) ($row->value ?? 0);

        $delivered = $this->counted()->where('status', OrderStatus::Delivered);
        $cancelled = $this->placed()->whereIn('status', self::EXCLUDED);

        return [
            'orders' => $orders,
            'value' => $value,
            'average' => $orders > 0 ? intdiv($value, $orders) : 0,
            'discount' => (int) ($row->discount ?? 0),
            'vat' => (int) ($row->vat ?? 0),
            'delivery' => (int) ($row->delivery ?? 0),
            'delivered_orders' => (clone $delivered)->count(),
            'delivered_value' => (int) (clone $delivered)->sum('grand_total_amount'),
            'collected' => (int) $this->counted()->where('payment_status', PaymentStatus::Paid)->sum('grand_total_amount'),
            'cod_to_collect' => (int) $this->counted()->where('payment_status', PaymentStatus::Unpaid)
                ->whereIn('status', [OrderStatus::Shipped, OrderStatus::Delivered])->sum('grand_total_amount'),
            'cancelled_orders' => (clone $cancelled)->count(),
            'cancelled_value' => (int) (clone $cancelled)->sum('grand_total_amount'),
            'refunded' => (int) ReturnRequest::query()->whereBetween('refunded_at', [$this->fromUtc, $this->toUtc])->sum('refund_amount'),
        ];
    }

    /** @return list<array{date: string, orders: int, value: int}> every day in the range, oldest first */
    public function daily(): array
    {
        $tz = (string) config('store.display_timezone');
        $days = [];
        for ($d = $this->from->copy(); $d->lte($this->to); $d->addDay()) {
            $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'orders' => 0, 'value' => 0];
        }
        // Grouped in PHP so day boundaries follow Bangladesh time on any database.
        $this->counted()->select(['id', 'placed_at', 'grand_total_amount'])->orderBy('id')
            ->chunk(1000, function ($orders) use (&$days, $tz) {
                foreach ($orders as $order) {
                    $key = $order->placed_at->copy()->setTimezone($tz)->format('Y-m-d');
                    if (isset($days[$key])) {
                        $days[$key]['orders']++;
                        $days[$key]['value'] += (int) $order->grand_total_amount;
                    }
                }
            });

        return array_values($days);
    }

    /** @return list<array{name: string, sku: string, quantity: int, value: int, orders: int}> */
    public function topProducts(int $limit = 10): array
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.placed_at', [$this->fromUtc, $this->toUtc])
            ->whereNotIn('orders.status', array_map(fn (OrderStatus $s) => $s->value, self::EXCLUDED))
            ->groupBy('order_items.sku')
            ->selectRaw('order_items.sku AS sku, MAX(order_items.product_name) AS name, SUM(order_items.quantity) AS quantity,'
                .' SUM(order_items.line_total_amount) AS value, COUNT(DISTINCT order_items.order_id) AS orders')
            ->orderByDesc('quantity')->orderByDesc('value')
            ->limit($limit)->get()
            ->map(fn ($r) => ['name' => (string) $r->name, 'sku' => (string) $r->sku, 'quantity' => (int) $r->quantity, 'value' => (int) $r->value, 'orders' => (int) $r->orders])
            ->all();
    }

    /** @return list<array{status: string, label: string, orders: int, value: int}> every placed order, cancelled included */
    public function byStatus(): array
    {
        $rows = $this->placed()->toBase()->groupBy('status')
            ->selectRaw('status, COUNT(*) AS orders, COALESCE(SUM(grand_total_amount), 0) AS value')->get()->keyBy('status');
        $out = [];
        foreach (OrderStatus::cases() as $status) {
            if (isset($rows[$status->value])) {
                $out[] = ['status' => $status->value, 'label' => $status->label(), 'orders' => (int) $rows[$status->value]->orders, 'value' => (int) $rows[$status->value]->value];
            }
        }

        return $out;
    }

    /** @return list<array{district: string, orders: int, value: int}> */
    public function byDistrict(int $limit = 10): array
    {
        return DB::table('orders')
            ->join('order_addresses', 'order_addresses.order_id', '=', 'orders.id')
            ->whereBetween('orders.placed_at', [$this->fromUtc, $this->toUtc])
            ->whereNotIn('orders.status', array_map(fn (OrderStatus $s) => $s->value, self::EXCLUDED))
            ->groupBy('order_addresses.district')
            ->selectRaw('order_addresses.district AS district, COUNT(*) AS orders, SUM(orders.grand_total_amount) AS value')
            ->orderByDesc('orders')->limit($limit)->get()
            ->map(fn ($r) => ['district' => (string) $r->district, 'orders' => (int) $r->orders, 'value' => (int) $r->value])
            ->all();
    }

    /** @return list<array{code: string, orders: int, discount: int, value: int}> */
    public function coupons(int $limit = 10): array
    {
        return $this->counted()->toBase()->whereNotNull('coupon_code')->groupBy('coupon_code')
            ->selectRaw('coupon_code AS code, COUNT(*) AS orders, SUM(discount_amount) AS discount, SUM(grand_total_amount) AS value')
            ->orderByDesc('orders')->limit($limit)->get()
            ->map(fn ($r) => ['code' => (string) $r->code, 'orders' => (int) $r->orders, 'discount' => (int) $r->discount, 'value' => (int) $r->value])
            ->all();
    }
}

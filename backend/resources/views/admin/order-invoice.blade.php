@php
    use App\Support\Money\Money;
    $tz = config('store.display_timezone');
    $title = $slip ? 'Packing slip' : 'Invoice';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} {{ $order->reference }} · {{ config('store.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif; color: #111; margin: 0; padding: 24px; font-size: 14px; }
        .page { max-width: 780px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 12px; margin-bottom: 16px; }
        h1 { font-size: 22px; margin: 0; }
        h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; margin: 0 0 6px; color: #444; }
        .meta { text-align: right; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 6px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
        th { background: #f4f4f4; font-size: 12px; text-transform: uppercase; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        .totals { margin-left: auto; width: 320px; margin-top: 12px; }
        .totals td { border: none; padding: 4px 6px; }
        .totals tr.grand td { border-top: 2px solid #111; font-weight: 700; font-size: 16px; }
        .muted { color: #555; font-size: 12px; }
        .actions { margin-bottom: 16px; }
        button { font: inherit; padding: 8px 14px; cursor: pointer; }
        @media print { .actions { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
<div class="page">
    <div class="actions"><button type="button" onclick="window.print()">Print</button></div>
    <header>
        <div>
            <h1>{{ config('store.name') }}</h1>
            <div class="muted">{{ $title }}</div>
        </div>
        <div class="meta">
            <div><strong>{{ $order->reference }}</strong></div>
            <div>{{ $order->placed_at->setTimezone($tz)->format('d M Y, h:i A') }}</div>
            <div>Payment: {{ strtoupper($order->payment_method) }} · {{ $order->payment_status->label() }}</div>
        </div>
    </header>

    <div class="cols">
        <section>
            <h2>Deliver to</h2>
            <div><strong>{{ $order->address?->recipient_name ?? $order->customer_name }}</strong></div>
            <div>{{ $order->address?->phone ?? $order->customer_phone }}</div>
            <div>{{ $order->address?->address_line }}</div>
            @if ($order->address?->landmark)<div>Landmark: {{ $order->address->landmark }}</div>@endif
            <div>{{ $order->address?->police_station }}, {{ $order->address?->district }}</div>
        </section>
        <section>
            <h2>Delivery</h2>
            <div>{{ $order->shipping_method_title }}</div>
            @if ($order->latestShipment)
                <div>{{ $order->latestShipment->courierLabel() }} · {{ $order->latestShipment->tracking_number }}</div>
            @endif
            @if ($order->customer_note)<div class="muted">Note: {{ $order->customer_note }}</div>@endif
        </section>
    </div>

    <table>
        <thead>
        <tr>
            <th>Item</th>
            <th>SKU</th>
            <th class="num">Qty</th>
            @unless ($slip)
                <th class="num">Unit price</th>
                <th class="num">VAT</th>
                <th class="num">Amount</th>
            @endunless
        </tr>
        </thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>
                    {{ $item->product_name }}
                    @if ($item->variant_label)<div class="muted">{{ $item->variant_label }}</div>@endif
                    @if ($item->bundle_components)
                        <div class="muted">Contains: {{ collect($item->bundle_components)->map(fn ($c) => $c['quantity'].' × '.$c['name'])->implode(', ') }}</div>
                    @endif
                </td>
                <td>{{ $item->sku }}</td>
                <td class="num">{{ $item->quantity }}</td>
                @unless ($slip)
                    <td class="num">{{ Money::format($item->unit_price_amount) }}</td>
                    <td class="num">{{ Money::format($item->vat_amount) }} <span class="muted">({{ rtrim(rtrim(number_format($item->vat_rate_bp / 100, 2), '0'), '.') }}%)</span></td>
                    <td class="num">{{ Money::format($item->line_total_amount) }}</td>
                @endunless
            </tr>
        @endforeach
        </tbody>
    </table>

    @if ($slip)
        <table class="totals"><tr class="grand"><td>Cash to collect</td><td class="num">{{ Money::format($order->payment_status->value === 'paid' ? 0 : $order->amountDue()) }}</td></tr></table>
    @else
        <table class="totals">
            <tr><td>Subtotal (excl. VAT)</td><td class="num">{{ Money::format($order->subtotal_amount) }}</td></tr>
            @if ($order->discount_amount > 0)<tr><td>Discount{{ $order->coupon_code ? " (".$order->coupon_code.")" : "" }}</td><td class="num">−{{ Money::format($order->discount_amount) }}</td></tr>@endif
            <tr><td>VAT</td><td class="num">{{ Money::format($order->vat_amount) }}</td></tr>
            <tr><td>Delivery</td><td class="num">{{ Money::format($order->shipping_amount) }}</td></tr>
            <tr class="grand"><td>Total</td><td class="num">{{ Money::format($order->grand_total_amount) }}</td></tr>
            @if ($order->paid_amount > 0)
            <tr><td>Paid</td><td class="num">−{{ Money::format($order->paid_amount) }}</td></tr>
            <tr class="grand"><td>To pay on delivery</td><td class="num">{{ Money::format($order->amountDue()) }}</td></tr>
            @endif
        </table>
    @endif
</div>
</body>
</html>

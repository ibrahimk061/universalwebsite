@php
    use App\Support\Barcode\Code128;
    use App\Support\Money\Money;
    use App\Domain\Orders\Enums\PaymentStatus;
    $tz = config('store.display_timezone');
    $a5 = $size === 'a5';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Courier labels ({{ $orders->count() }}) · {{ config('store.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif; color: #000; margin: 0; padding: 16px; background: #f3f3f3; }
        .bar { display: flex; gap: 8px; align-items: center; margin-bottom: 16px; font-size: 14px; }
        .bar a, .bar button { font: inherit; padding: 6px 12px; border: 1px solid #999; background: #fff; color: #000; text-decoration: none; cursor: pointer; border-radius: 4px; }
        .bar .on { background: #000; color: #fff; border-color: #000; }
        .labels { display: flex; flex-wrap: wrap; gap: 16px; }
        .label { background: #fff; border: 1px solid #000; width: {{ $a5 ? '148mm' : '100mm' }}; min-height: {{ $a5 ? '210mm' : '150mm' }}; padding: {{ $a5 ? '6mm' : '3mm' }}; display: flex; flex-direction: column; font-size: {{ $a5 ? '14px' : '11px' }}; }
        .row { display: flex; justify-content: space-between; gap: 8px; align-items: flex-start; }
        .head { border-bottom: 1px solid #000; padding-bottom: 2mm; }
        .store { font-weight: 800; font-size: {{ $a5 ? '20px' : '15px' }}; }
        .muted { color: #333; font-size: .9em; }
        .code { padding: 3mm 0 2mm; border-bottom: 1px solid #000; text-align: center; }
        .code .id { font-family: ui-monospace, Menlo, Consolas, monospace; font-weight: 900; font-size: {{ $a5 ? '24px' : '17px' }}; margin-top: 1.5mm; word-break: break-all; }
        .meta { display: grid; grid-template-columns: auto 1fr; gap: .5mm 3mm; padding: 2mm 0; border-bottom: 1px solid #000; }
        .meta dt { color: #333; } .meta dd { margin: 0; font-weight: 700; }
        .to { border: 1px solid #000; border-radius: 2mm; padding: 2mm 3mm; margin: 3mm 0; flex: 1; }
        .to .k { font-size: .75em; text-transform: uppercase; letter-spacing: .05em; color: #333; }
        .to .name { font-weight: 800; font-size: 1.3em; }
        .to .phone { font-weight: 700; font-size: 1.15em; margin: 1mm 0; }
        .cod { display: flex; justify-content: space-between; align-items: center; }
        .cod .tag { background: #000; color: #fff; font-weight: 800; padding: 1.5mm 4mm; border-radius: 1.5mm; }
        .cod .amt { font-size: {{ $a5 ? '30px' : '22px' }}; font-weight: 900; }
        .foot { border-top: 1px solid #000; margin-top: 2mm; padding-top: 1.5mm; font-size: .8em; display: flex; justify-content: space-between; }
        .warn { font-weight: 700; color: #b00; }
        @page { size: {{ $a5 ? 'A5 portrait' : '100mm 150mm' }}; margin: 0; }
        @media print {
            body { background: #fff; padding: 0; }
            .bar { display: none; }
            .labels { display: block; }
            .label { border: none; width: auto; height: {{ $a5 ? '210mm' : '150mm' }}; min-height: 0; break-after: page; page-break-after: always; overflow: hidden; }
            .label:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Print {{ $orders->count() }} {{ \Illuminate\Support\Str::plural('label', $orders->count()) }}</button>
    <span>Size:</span>
    <a href="{{ request()->fullUrlWithQuery(['size' => null]) }}" class="{{ $a5 ? '' : 'on' }}">100 × 150 mm</a>
    <a href="{{ request()->fullUrlWithQuery(['size' => 'a5']) }}" class="{{ $a5 ? 'on' : '' }}">A5</a>
</div>
<div class="labels">
@foreach ($orders as $order)
    @php
        $shipment = $order->latestShipment;
        $code = $shipment?->consignment_id ?: $shipment?->tracking_number ?: $order->reference;
        $cod = $order->payment_status === PaymentStatus::Paid ? 0 : $order->amountDue(); // the rest after any online payment
        $addr = $order->address;
    @endphp
    <section class="label" aria-label="Label for {{ $order->reference }}">
        <div class="row head">
            <div>
                <div class="store">{{ config('store.name') }}</div>
                @if ($hotline)<div class="muted">Hotline: {{ $hotline }}</div>@endif
            </div>
            <div style="text-align:right">
                <div><strong>{{ $shipment?->courierLabel() ?? 'Not booked' }}</strong></div>
                <div class="muted">{{ $order->placed_at->setTimezone($tz)->format('d M Y') }}</div>
            </div>
        </div>
        <div class="code">
            {!! Code128::svg($code, $a5 ? 80 : 56) !!}
            <div class="id">{{ $code }}</div>
            @if (! $shipment)<div class="warn">Not booked with a courier yet</div>@endif
        </div>
        <dl class="meta">
            <dt>Order</dt><dd>{{ $order->reference }}</dd>
            @if ($shipment?->tracking_number && $shipment->tracking_number !== $code)<dt>Tracking</dt><dd>{{ $shipment->tracking_number }}</dd>@endif
            <dt>Items</dt><dd>{{ (int) $order->items_sum_quantity }}</dd>
            <dt>Delivery</dt><dd>{{ $order->shipping_method_title }}</dd>
        </dl>
        <div class="to">
            <div class="k">Deliver to</div>
            <div class="name">{{ $addr?->recipient_name ?? $order->customer_name }}</div>
            @php $phone = $addr?->phone ?: $order->customer_phone; @endphp
            <div class="phone">{{ \App\Domain\Shipping\Couriers\CourierBookingService::localPhone($phone) ?? $phone }}</div>
            <div>{{ $addr?->address_line }}</div>
            @if ($addr?->landmark)<div>Landmark: {{ $addr->landmark }}</div>@endif
            <div><strong>{{ $addr?->police_station }}, {{ $addr?->district }}</strong></div>
            @if ($order->customer_note)<div class="muted" style="margin-top:1.5mm">Note: {{ \Illuminate\Support\Str::limit($order->customer_note, 140) }}</div>@endif
        </div>
        <div class="cod">
            <span class="tag">{{ $cod > 0 ? 'COD' : 'PAID' }}</span>
            <span class="amt">{{ Money::format($cod) }}</span>
        </div>
        <div class="foot">
            <span>Printed {{ now()->setTimezone($tz)->format('d M Y, h:i A') }}</span>
            <span>{{ preg_replace('#^https?://#', '', config('store.storefront_url')) }}</span>
        </div>
    </section>
@endforeach
</div>
</body>
</html>

@foreach ($paragraphs as $p)
{!! $p !!}

@endforeach
Order {!! $order->reference !!}
@foreach ($items as $item)
- {!! $item->product_name !!}{!! $item->variant_label ? ' ('.$item->variant_label.')' : '' !!} x {{ $item->quantity }}: {!! $money((int) $item->line_total_amount) !!}
@endforeach
Delivery: {!! $money((int) $order->shipping_amount) !!}
Total: {!! $money((int) $order->grand_total_amount) !!}
{!! $paymentLine !!}
@if ($staff && $adminUrl)

Open in admin: {!! $adminUrl !!}
@endif

{!! $store !!} · {!! $storeUrl !!}

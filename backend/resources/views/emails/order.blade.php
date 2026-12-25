<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $store }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f5f7;font-family:Arial,Helvetica,sans-serif;color:#222;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f7;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;">
  <tr><td style="padding:24px 24px 8px;font-size:22px;font-weight:bold;">
    <a href="{{ $storeUrl }}" style="color:#222;text-decoration:none;">{{ $store }}</a>
  </td></tr>
  <tr><td style="padding:8px 24px;font-size:15px;line-height:1.55;">
    @foreach ($paragraphs as $p)
      <p style="margin:0 0 14px;">{!! nl2br(e($p)) !!}</p>
    @endforeach
  </td></tr>
  <tr><td style="padding:0 24px;">
    <p style="margin:8px 0;font-size:16px;font-weight:bold;">Order {{ $order->reference }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border-collapse:collapse;">
      @foreach ($items as $item)
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #eee;">
            {{ $item->product_name }}@if ($item->variant_label) <span style="color:#666;">({{ $item->variant_label }})</span>@endif
            <span style="color:#666;">× {{ $item->quantity }}</span>
          </td>
          <td align="right" style="padding:8px 0;border-bottom:1px solid #eee;white-space:nowrap;">{{ $money((int) $item->line_total_amount) }}</td>
        </tr>
      @endforeach
      <tr><td style="padding:6px 0 0;color:#666;">Subtotal</td><td align="right" style="padding:6px 0 0;">{{ $money((int) $order->subtotal_amount) }}</td></tr>
      @if ((int) $order->discount_amount > 0)
        <tr><td style="padding:4px 0 0;color:#666;">Discount{{ $order->coupon_code ? ' ('.$order->coupon_code.')' : '' }}</td><td align="right" style="padding:4px 0 0;">−{{ $money((int) $order->discount_amount) }}</td></tr>
      @endif
      @if ((int) $order->vat_amount > 0)
        <tr><td style="padding:4px 0 0;color:#666;">VAT</td><td align="right" style="padding:4px 0 0;">{{ $money((int) $order->vat_amount) }}</td></tr>
      @endif
      <tr><td style="padding:4px 0 0;color:#666;">Delivery ({{ $order->shipping_method_title }})</td><td align="right" style="padding:4px 0 0;">{{ $money((int) $order->shipping_amount) }}</td></tr>
      <tr><td style="padding:8px 0;font-weight:bold;">Total</td><td align="right" style="padding:8px 0;font-weight:bold;">{{ $money((int) $order->grand_total_amount) }}</td></tr>
    </table>
    <p style="margin:4px 0 0;font-size:14px;">{{ $paymentLine }}</p>
  </td></tr>
  @if ($address)
    <tr><td style="padding:16px 24px 0;font-size:14px;line-height:1.5;">
      <p style="margin:0 0 4px;font-weight:bold;">Delivery address</p>
      <p style="margin:0;">{{ $address->recipient_name }}@if ($staff) · {{ $address->phone }}@endif<br>
        {{ $address->address_line }}@if ($address->landmark), {{ $address->landmark }}@endif<br>
        {{ collect([$address->police_station, $address->district])->filter()->implode(', ') }}</p>
    </td></tr>
  @endif
  @if ($staff && $order->customer_note)
    <tr><td style="padding:12px 24px 0;font-size:14px;"><strong>Customer note:</strong> {{ $order->customer_note }}</td></tr>
  @endif
  @if ($staff && $adminUrl)
    <tr><td style="padding:20px 24px 0;">
      <a href="{{ $adminUrl }}" style="display:inline-block;background:#222;color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px;font-size:14px;">Open order in admin</a>
    </td></tr>
  @endif
  <tr><td style="padding:24px;font-size:12px;color:#888;">{{ $store }} · <a href="{{ $storeUrl }}" style="color:#888;">{{ $storeUrl }}</a></td></tr>
</table>
</td></tr>
</table>
</body>
</html>

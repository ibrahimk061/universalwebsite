@php
    $card = 'padding:1rem;border-radius:.75rem;border:1px solid rgba(127,127,127,.2)';
    $th = 'text-align:left;padding:.5rem .75rem;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;border-bottom:1px solid rgba(127,127,127,.2)';
    $thr = $th.';text-align:right';
    $td = 'padding:.5rem .75rem;border-bottom:1px solid rgba(127,127,127,.12);font-size:.875rem';
    $tdr = $td.';text-align:right;white-space:nowrap';
@endphp
<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;align-items:end;gap:.75rem">
            <label style="display:flex;flex-direction:column;gap:.25rem;font-size:.875rem;font-weight:500">
                From
                <input type="date" wire:model.live="from" max="{{ $to }}" style="{{ $card }};padding:.45rem .6rem;background:transparent">
            </label>
            <label style="display:flex;flex-direction:column;gap:.25rem;font-size:.875rem;font-weight:500">
                To
                <input type="date" wire:model.live="to" min="{{ $from }}" style="{{ $card }};padding:.45rem .6rem;background:transparent">
            </label>
            <div role="group" aria-label="Quick ranges" style="display:flex;flex-wrap:wrap;gap:.4rem">
                @foreach (\App\Filament\Pages\Reports\SalesReportPage::PRESETS as $key => $label)
                    <x-filament::button size="sm" color="gray" wire:click="preset('{{ $key }}')">{{ $label }}</x-filament::button>
                @endforeach
            </div>
        </div>
        @error('range')
            <p role="alert" style="margin-top:.75rem;color:rgb(220 38 38);font-size:.875rem">{{ $message }}</p>
        @enderror
        <p style="margin-top:.75rem;font-size:.8rem;opacity:.7">
            Bangladesh time. Orders = orders placed in the range, without cancelled and failed ones. Amounts are order totals
            (items after discount, plus VAT and delivery), not profit.
        </p>
    </x-filament::section>

    @if ($report)
        <div wire:loading.class="opacity-50" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(12rem,1fr));gap:.75rem">
            @foreach ([
                ['Orders', (string) $summary['orders'], 'Average '.$money($summary['average'])],
                ['Order value', $money($summary['value']), 'Discounts '.$money($summary['discount'])],
                ['Delivered', $money($summary['delivered_value']), $summary['delivered_orders'].' '.str('order')->plural($summary['delivered_orders'])],
                ['Collected', $money($summary['collected']), 'Payment recorded as paid'],
                ['COD to collect', $money($summary['cod_to_collect']), 'Shipped or delivered, not yet paid'],
                ['Cancelled', $money($summary['cancelled_value']), $summary['cancelled_orders'].' '.str('order')->plural($summary['cancelled_orders']).' (incl. failed)'],
                ['Refunded', $money($summary['refunded']), 'Refunds recorded in the range'],
                ['VAT', $money($summary['vat']), 'Delivery charges '.$money($summary['delivery'])],
            ] as [$label, $value, $hint])
                <div style="{{ $card }}">
                    <p style="font-size:.8rem;opacity:.7">{{ $label }}</p>
                    <p style="font-size:1.4rem;font-weight:700;margin-top:.15rem">{{ $value }}</p>
                    <p style="font-size:.75rem;opacity:.65;margin-top:.15rem">{{ $hint }}</p>
                </div>
            @endforeach
        </div>

        <x-filament::section heading="Sales by day">
            @if ($summary['orders'] === 0)
                <p style="opacity:.7">No orders in this range.</p>
            @else
                <div style="max-height:26rem;overflow:auto">
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr><th style="{{ $th }}">Date</th><th style="{{ $thr }}">Orders</th><th style="{{ $thr }}">Value</th><th style="{{ $th }};width:40%" aria-hidden="true"></th></tr></thead>
                        <tbody>
                            @foreach (array_reverse($daily) as $day)
                                <tr>
                                    <td style="{{ $td }};white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('D, j M Y') }}</td>
                                    <td style="{{ $tdr }}">{{ $day['orders'] }}</td>
                                    <td style="{{ $tdr }}">{{ $money($day['value']) }}</td>
                                    <td style="{{ $td }}" aria-hidden="true">
                                        <div style="height:.6rem;border-radius:999px;background:rgb(245 158 11);width:{{ round($day['value'] / $maxDay * 100, 1) }}%"></div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(22rem,1fr));gap:1.5rem">
            <x-filament::section heading="Top products">
                @if ($products === [])
                    <p style="opacity:.7">No products sold in this range.</p>
                @else
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr><th style="{{ $th }}">Product</th><th style="{{ $thr }}">Qty</th><th style="{{ $thr }}">Value</th></tr></thead>
                        <tbody>
                            @foreach ($products as $p)
                                <tr>
                                    <td style="{{ $td }}">{{ $p['name'] }}<br><span style="font-size:.75rem;opacity:.6">{{ $p['sku'] }} · {{ $p['orders'] }} {{ $p['orders'] === 1 ? 'order' : 'orders' }}</span></td>
                                    <td style="{{ $tdr }}">{{ $p['quantity'] }}</td>
                                    <td style="{{ $tdr }}">{{ $money($p['value']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>

            <x-filament::section heading="Orders by status">
                @if ($statuses === [])
                    <p style="opacity:.7">No orders in this range.</p>
                @else
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr><th style="{{ $th }}">Status</th><th style="{{ $thr }}">Orders</th><th style="{{ $thr }}">Value</th></tr></thead>
                        <tbody>
                            @foreach ($statuses as $s)
                                <tr><td style="{{ $td }}">{{ $s['label'] }}</td><td style="{{ $tdr }}">{{ $s['orders'] }}</td><td style="{{ $tdr }}">{{ $money($s['value']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>

            <x-filament::section heading="Top districts">
                @if ($districts === [])
                    <p style="opacity:.7">No orders in this range.</p>
                @else
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr><th style="{{ $th }}">District</th><th style="{{ $thr }}">Orders</th><th style="{{ $thr }}">Value</th></tr></thead>
                        <tbody>
                            @foreach ($districts as $d)
                                <tr><td style="{{ $td }}">{{ $d['district'] }}</td><td style="{{ $tdr }}">{{ $d['orders'] }}</td><td style="{{ $tdr }}">{{ $money($d['value']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>

            <x-filament::section heading="Coupons used">
                @if ($coupons === [])
                    <p style="opacity:.7">No coupons used in this range.</p>
                @else
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr><th style="{{ $th }}">Coupon</th><th style="{{ $thr }}">Orders</th><th style="{{ $thr }}">Discount</th></tr></thead>
                        <tbody>
                            @foreach ($coupons as $c)
                                <tr><td style="{{ $td }}">{{ $c['code'] }}</td><td style="{{ $tdr }}">{{ $c['orders'] }}</td><td style="{{ $tdr }}">{{ $money($c['discount']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>

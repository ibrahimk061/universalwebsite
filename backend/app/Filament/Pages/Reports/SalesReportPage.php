<?php

namespace App\Filament\Pages\Reports;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Models\Order;
use App\Domain\Reports\SalesReport;
use App\Models\User;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Reports → Sales report (FlowTech "Sale Report"): totals, sales by day, top
 * products, statuses, districts and coupons for a date range, plus a CSV of
 * the orders. Staff with reports.view.
 */
class SalesReportPage extends Page
{
    protected static ?string $slug = 'reports/sales';

    protected static ?string $title = 'Sales report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected string $view = 'filament.reports.sales';

    public const PRESETS = [
        'today' => 'Today', 'yesterday' => 'Yesterday', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days',
        'this_month' => 'This month', 'last_month' => 'Last month', 'this_year' => 'This year',
    ];

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_staff && $user->is_active && $user->can(Permission::ReportsView->value);
    }

    public function mount(): void
    {
        $this->preset('this_month');
    }

    public function preset(string $key): void
    {
        $now = Carbon::now((string) config('store.display_timezone'));
        [$from, $to] = match ($key) {
            'today' => [$now, $now],
            'yesterday' => [$now->copy()->subDay(), $now->copy()->subDay()],
            'last_7' => [$now->copy()->subDays(6), $now],
            'last_30' => [$now->copy()->subDays(29), $now],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now],
            default => [$now->copy()->startOfMonth(), $now],
        };
        $this->from = $from->format('Y-m-d');
        $this->to = $to->format('Y-m-d');
    }

    public function report(): ?SalesReport
    {
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->from) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->to) !== 1) {
                throw new InvalidArgumentException('Choose a start and end date.');
            }

            return SalesReport::forDates($this->from, $this->to);
        } catch (InvalidArgumentException $e) {
            $this->addError('range', $e->getMessage());

            return null;
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = $this->report();
        if ($report === null) {
            return ['report' => null];
        }
        $daily = $report->daily();

        return [
            'report' => $report,
            'summary' => $report->summary(),
            'daily' => $daily,
            'maxDay' => max(1, ...array_column($daily, 'value')),
            'products' => $report->topProducts(),
            'statuses' => $report->byStatus(),
            'districts' => $report->byDistrict(),
            'coupons' => $report->coupons(),
            'money' => fn (int $paisa) => Money::format($paisa),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Export orders (CSV)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    public function exportCsv(): ?StreamedResponse
    {
        $report = $this->report();
        if ($report === null) {
            Notification::make()->danger()->title('Choose a valid date range first.')->send();

            return null;
        }
        $user = auth()->user();
        // Phone numbers only for staff who may see customers.
        $withPhone = $user instanceof User && $user->can(Permission::CustomersView->value);
        $tz = (string) config('store.display_timezone');
        $file = 'sales-'.$report->from->format('Y-m-d').'-to-'.$report->to->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($report, $withPhone, $tz) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Bangla and ৳ correctly
            fputcsv($out, array_values(array_filter([
                'Order', 'Placed (Bangladesh time)', 'Customer', $withPhone ? 'Phone' : null, 'District', 'Status', 'Payment',
                'Items', 'Subtotal', 'Discount', 'Coupon', 'VAT', 'Delivery', 'Total',
            ], fn ($v) => $v !== null)));
            $report->placed()->with('address')->withSum('items', 'quantity')->orderBy('placed_at')->orderBy('id')
                ->chunk(500, function ($orders) use ($out, $withPhone, $tz) {
                    /** @var Order $o */
                    foreach ($orders as $o) {
                        $row = [
                            $o->reference,
                            $o->placed_at->copy()->setTimezone($tz)->format('Y-m-d H:i'),
                            self::safeCell($o->customer_name),
                        ];
                        if ($withPhone) {
                            $row[] = self::safeCell($o->customer_phone);
                        }
                        array_push($row,
                            self::safeCell((string) $o->address?->district),
                            $o->status->label(),
                            $o->payment_status->label(),
                            (int) ($o->items_sum_quantity ?? 0),
                            Money::toDecimal((int) $o->subtotal_amount),
                            Money::toDecimal((int) $o->discount_amount),
                            self::safeCell((string) $o->coupon_code),
                            Money::toDecimal((int) $o->vat_amount),
                            Money::toDecimal((int) $o->shipping_amount),
                            Money::toDecimal((int) $o->grand_total_amount),
                        );
                        fputcsv($out, $row);
                    }
                });
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Customer-typed text can't start a spreadsheet formula. */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}

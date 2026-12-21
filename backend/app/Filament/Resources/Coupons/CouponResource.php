<?php

namespace App\Filament\Resources\Coupons;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Promotions\Exceptions\CouponRuleViolation;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Services\CouponCalculator;
use App\Domain\Promotions\Services\CouponService;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Models\User;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Marketing → Coupons (D-7). Rules live in CouponService / CouponCalculator. */
class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        $tz = 'Asia/Dhaka';
        $taka = (string) config('store.currency_symbol');

        return $schema->components([
            Section::make('Coupon')->columns(2)->schema([
                TextInput::make('code')->required()->maxLength(40)
                    ->helperText('Customers type this. Letters, numbers, - or _. Not case-sensitive.'),
                TextInput::make('description')->maxLength(200)->helperText('Shown to the customer, e.g. "Eid offer".'),
                Toggle::make('is_active')->label('On')->default(true),
            ]),
            Section::make('Discount')->columns(2)->schema([
                Select::make('type')->options(Coupon::TYPES)->default('percent')->required()->live()->selectablePlaceholder(false),
                TextInput::make('percent')->label('Percent off')->numeric()->integer()->minValue(0)->maxValue(100)->suffix('%')
                    ->visible(fn (Get $get) => $get('type') === 'percent'),
                TextInput::make('amount')->label('Amount off')->prefix($taka)->placeholder('200')
                    ->visible(fn (Get $get) => $get('type') === 'fixed'),
                TextInput::make('max_discount')->label('Maximum discount')->prefix($taka)->placeholder('No maximum')
                    ->visible(fn (Get $get) => $get('type') === 'percent'),
                TextInput::make('min_order')->label('Minimum order')->prefix($taka)->placeholder('0')
                    ->helperText('Cart subtotal before VAT and delivery.'),
                Toggle::make('free_shipping')->label('Free delivery')->helperText('Delivery charge becomes 0 with this coupon.'),
            ]),
            Section::make('Applies to')->columns(2)->schema([
                Select::make('scope')->options(Coupon::SCOPES)->default('all')->required()->live()->selectablePlaceholder(false),
                Select::make('category_ids')->label('Categories')->multiple()->searchable()->preload()
                    ->options(fn () => Category::query()->orderBy('path')->pluck('path', 'id')->all())
                    ->helperText('Subcategories are included.')
                    ->visible(fn (Get $get) => $get('scope') === 'categories'),
                Select::make('product_ids')->label('Products')->multiple()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Product::query()->where('name', 'like', "%{$search}%")->limit(30)->pluck('name', 'id')->all())
                    ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereKey($values)->pluck('name', 'id')->all())
                    ->visible(fn (Get $get) => $get('scope') === 'products'),
                Toggle::make('applies_to_sale_items')->label('Also on items already on sale')
                    ->helperText('Off: sale items are left out of the discount.'),
            ]),
            Section::make('Limits and dates')->columns(2)->schema([
                TextInput::make('usage_limit')->label('Total uses')->numeric()->integer()->minValue(1)->placeholder('No limit'),
                TextInput::make('per_customer_limit')->label('Uses per customer')->numeric()->integer()->minValue(1)->placeholder('No limit')
                    ->helperText('Counted by phone number. Cancelled orders don’t count.'),
                DateTimePicker::make('starts_at')->label('Starts')->timezone($tz)->seconds(false),
                DateTimePicker::make('ends_at')->label('Ends')->timezone($tz)->seconds(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $dhaka = fn ($state) => $state?->timezone('Asia/Dhaka')->format('d M Y, g:i A');

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->searchable()->weight('bold')->description(fn (Coupon $c) => $c->description),
                TextColumn::make('value')->label('Discount')->state(fn (Coupon $c) => self::summary($c)),
                TextColumn::make('used')->label('Used')->state(fn (Coupon $c) => app(CouponCalculator::class)->uses($c).($c->usage_limit ? ' / '.$c->usage_limit : '')),
                TextColumn::make('starts_at')->label('Starts')->formatStateUsing($dhaka)->placeholder('Now'),
                TextColumn::make('ends_at')->label('Ends')->formatStateUsing($dhaka)->placeholder('No end'),
                IconColumn::make('is_active')->label('On')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('On')])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, Coupon $record) => self::formData($record))
                    ->using(fn (Coupon $record, array $data) => self::save($data, $record)),
                Action::make('delete')->color('danger')->icon(Heroicon::OutlinedTrash)->requiresConfirmation()
                    ->modalDescription('Only coupons that were never used can be deleted. Turn a used coupon off instead.')
                    ->action(function (Coupon $record) {
                        try {
                            app(CouponService::class)->delete($record, self::actor());
                            Notification::make()->success()->title('Coupon deleted')->send();
                        } catch (CouponRuleViolation $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }
                    }),
            ]);
    }

    public static function save(array $data, ?Coupon $record): Coupon
    {
        try {
            return app(CouponService::class)->save($data, $record, self::actor());
        } catch (CouponRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            throw new Halt;
        }
    }

    /** @return array<string, mixed> */
    public static function formData(Coupon $coupon): array
    {
        $targets = $coupon->targets()->pluck('target_id')->map(fn ($id) => (int) $id)->all();

        return [
            'code' => $coupon->code,
            'description' => $coupon->description,
            'is_active' => $coupon->is_active,
            'type' => $coupon->type,
            'percent' => $coupon->type === 'percent' ? $coupon->value : null,
            'amount' => $coupon->type === 'fixed' ? Money::toDecimal($coupon->value) : null,
            'max_discount' => $coupon->max_discount_amount === null ? null : Money::toDecimal($coupon->max_discount_amount),
            'min_order' => $coupon->min_order_amount > 0 ? Money::toDecimal($coupon->min_order_amount) : null,
            'free_shipping' => $coupon->free_shipping,
            'scope' => $coupon->scope,
            'category_ids' => $coupon->scope === 'categories' ? $targets : [],
            'product_ids' => $coupon->scope === 'products' ? $targets : [],
            'applies_to_sale_items' => $coupon->applies_to_sale_items,
            'usage_limit' => $coupon->usage_limit,
            'per_customer_limit' => $coupon->per_customer_limit,
            'starts_at' => $coupon->starts_at,
            'ends_at' => $coupon->ends_at,
        ];
    }

    public static function summary(Coupon $coupon): string
    {
        $parts = [];
        if ($coupon->value > 0) {
            $parts[] = $coupon->type === 'percent' ? $coupon->value.'% off' : Money::format($coupon->value).' off';
        }
        if ($coupon->free_shipping) {
            $parts[] = 'free delivery';
        }

        return implode(' + ', $parts).($coupon->scope !== 'all' ? ' ('.strtolower(Coupon::SCOPES[$coupon->scope]).')' : '');
    }

    private static function actor(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public static function getPages(): array
    {
        return ['index' => ManageCoupons::route('/')];
    }
}

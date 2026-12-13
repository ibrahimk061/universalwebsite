<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\CauserResolver;
use Throwable;

/**
 * Manual stock status (owner decision D-1/D-2): staff mark each variant
 * in stock or out of stock. No quantities are kept. Every change is written
 * to the 'catalog' activity log by ProductVariant with old and new value,
 * and the acting staff member is recorded as the causer.
 */
final class StockStatusService
{
    /** Largest selection one bulk action may change. */
    public const BULK_LIMIT = 500;

    public function __construct(private readonly CauserResolver $causers) {}

    /**
     * @return bool true when the status changed, false when it was already set
     */
    public function set(ProductVariant $variant, StockStatus $status, User $actor): bool
    {
        $this->authorize($actor);

        return $this->apply($variant, $status, $actor);
    }

    /**
     * Applies the status to each variant separately, so one bad record does
     * not block the rest; failures are reported back per variant.
     *
     * @param  list<int|string>  $variantIds
     */
    public function bulkSet(array $variantIds, StockStatus $status, User $actor): StockStatusBulkResult
    {
        $this->authorize($actor);

        $ids = array_values(array_unique(array_map('intval', $variantIds)));
        if ($ids === []) {
            throw new ProductRuleViolation('Select at least one variant.', 'stock_status');
        }
        if (count($ids) > self::BULK_LIMIT) {
            throw new ProductRuleViolation('Select at most '.self::BULK_LIMIT.' variants at a time.', 'stock_status');
        }

        $variants = ProductVariant::query()->whereKey($ids)->get()->keyBy('id');
        $changed = [];
        $unchanged = [];
        $failed = [];

        foreach ($ids as $id) {
            $variant = $variants->get($id);
            if (! $variant instanceof ProductVariant) {
                $failed[$id] = 'Variant not found.';

                continue;
            }

            try {
                if ($this->apply($variant, $status, $actor)) {
                    $changed[] = $variant->sku;
                } else {
                    $unchanged[] = $variant->sku;
                }
            } catch (Throwable $e) {
                report($e);
                $failed[$id] = $variant->sku.': could not be saved.';
            }
        }

        return new StockStatusBulkResult($changed, $unchanged, $failed);
    }

    private function apply(ProductVariant $variant, StockStatus $status, User $actor): bool
    {
        return DB::transaction(function () use ($variant, $status, $actor): bool {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::query()->whereKey($variant->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->stock_status === $status) {
                $variant->setRawAttributes($locked->getAttributes(), true);

                return false;
            }

            $this->causers->setCauser($actor);
            try {
                $locked->stock_status = $status;
                $locked->save();
            } finally {
                $this->causers->setCauser(null);
            }
            $variant->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::StockStatusManage->value)) {
            throw new ProductRuleViolation('You do not have permission to change stock status.', 'stock_status');
        }
    }
}

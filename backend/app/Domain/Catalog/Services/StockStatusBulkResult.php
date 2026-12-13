<?php

namespace App\Domain\Catalog\Services;

final readonly class StockStatusBulkResult
{
    /**
     * @param  list<string>  $changedSkus
     * @param  list<string>  $unchangedSkus  already had the requested status
     * @param  array<int|string, string>  $failed  variant id => reason
     */
    public function __construct(
        public array $changedSkus,
        public array $unchangedSkus,
        public array $failed,
    ) {}

    public function summary(): string
    {
        $parts = [count($this->changedSkus).' changed'];
        if ($this->unchangedSkus !== []) {
            $parts[] = count($this->unchangedSkus).' already set';
        }
        if ($this->failed !== []) {
            $parts[] = count($this->failed).' failed';
        }

        return implode(', ', $parts);
    }
}

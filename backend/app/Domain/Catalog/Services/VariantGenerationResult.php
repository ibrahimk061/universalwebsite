<?php

namespace App\Domain\Catalog\Services;

final readonly class VariantGenerationResult
{
    /**
     * @param  list<string>  $createdSkus
     */
    public function __construct(
        public array $createdSkus,
        public int $skippedExisting,
        public int $totalCombinations,
    ) {}
}

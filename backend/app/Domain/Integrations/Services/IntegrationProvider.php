<?php

namespace App\Domain\Integrations\Services;

use App\Domain\Integrations\Enums\IntegrationCategory;

final readonly class IntegrationProvider
{
    /**
     * @param  list<IntegrationField>  $fields
     * @param  bool  $hasApi  false = manual provider (no API calls, e.g. a courier booked by phone)
     */
    public function __construct(
        public string $key,
        public IntegrationCategory $category,
        public string $label,
        public string $description,
        public array $fields = [],
        public bool $hasApi = true,
    ) {}

    public function field(string $key): ?IntegrationField
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }
}

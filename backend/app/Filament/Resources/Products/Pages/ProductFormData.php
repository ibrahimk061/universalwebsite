<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Filament\Support\MoneyInput;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Maps the product form state to ProductService input, and service rule
 * violations back to form fields.
 */
final class ProductFormData
{
    private const PASS_THROUGH = [
        'type', 'status', 'name', 'slug', 'product_code', 'brand_id', 'category_ids', 'primary_category_id',
        'is_featured', 'short_description', 'description_html', 'key_features', 'care_instructions',
        'age_guidance', 'descriptive_value_ids', 'intro_html', 'bottom_content_html',
        'weight_grams', 'length_mm', 'width_mm', 'height_mm', 'shipping_class_id', 'vat_rate_id',
    ];

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    public static function toService(array $form, bool $creating): array
    {
        $data = array_intersect_key($form, array_flip(self::PASS_THROUGH));
        foreach (['brand_id', 'primary_category_id', 'shipping_class_id', 'vat_rate_id', 'weight_grams', 'length_mm', 'width_mm', 'height_mm'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] === null || $data[$key] === '' ? null : (int) $data[$key];
            }
        }
        $data['category_ids'] = array_map('intval', (array) ($form['category_ids'] ?? []));
        $data['descriptive_value_ids'] = array_map('intval', (array) ($form['descriptive_value_ids'] ?? []));

        if (array_key_exists('bundle_items', $form)) {
            $data['bundle_items'] = array_values(array_map(fn (array $item) => [
                'component_variant_id' => (int) ($item['component_variant_id'] ?? 0),
                'quantity' => (int) ($item['quantity'] ?? 1),
            ], (array) $form['bundle_items']));
        }

        if ($creating) {
            try {
                $variant = [
                    'regular_price' => MoneyInput::toPaisa($form['variant_regular_price'] ?? null),
                    'sale_price' => MoneyInput::toPaisa($form['variant_sale_price'] ?? null),
                    'barcode' => ($form['variant_barcode'] ?? null) ?: null,
                    'sale_starts_at' => ($form['variant_sale_starts_at'] ?? null) ?: null,
                    'sale_ends_at' => ($form['variant_sale_ends_at'] ?? null) ?: null,
                ];
                if (array_key_exists('variant_cost_price', $form)) {
                    $variant['cost_price'] = MoneyInput::toPaisa($form['variant_cost_price']);
                }
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['data.variant_regular_price' => $e->getMessage()]);
            }
            if (filled($form['variant_sku'] ?? null)) {
                $variant['sku'] = $form['variant_sku'];
            }
            $data['variant'] = array_filter($variant, fn ($v) => $v !== null);
        }

        return $data;
    }

    public static function toValidation(ProductRuleViolation $e, bool $creating): ValidationException
    {
        $field = $e->field;
        if ($creating && in_array($field, ['sku', 'regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'cost_price'], true)) {
            $field = 'variant_'.$field;
        }
        if ($field === 'permission') {
            $field = 'name';
        }

        return ValidationException::withMessages(['data.'.$field => $e->getMessage()]);
    }
}

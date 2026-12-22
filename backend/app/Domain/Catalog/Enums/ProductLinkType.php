<?php

namespace App\Domain\Catalog\Enums;

/** Hand-picked product relations, as in the FlowTech product editor. */
enum ProductLinkType: string
{
    case Upsell = 'upsell';
    case CrossSell = 'cross_sell';
    case Related = 'related';
    case FrequentlyBoughtTogether = 'fbt';

    public function label(): string
    {
        return match ($this) {
            self::Upsell => 'Up-sells',
            self::CrossSell => 'Cross-sells',
            self::Related => 'Related products',
            self::FrequentlyBoughtTogether => 'Frequently bought together',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Upsell => 'Better or higher-value alternatives, shown on the product page.',
            self::CrossSell => 'Suggested in the cart when this product is in it.',
            self::Related => 'Shown in "Related products". Empty = products from the same main category.',
            self::FrequentlyBoughtTogether => 'Shown with this product in a "Frequently bought together" box (normal prices, no extra discount).',
        };
    }
}

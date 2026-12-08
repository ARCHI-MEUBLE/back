<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final class Worktop
{
    public const FEATURE = 'worktop';

    public static function chosen(array $features): bool
    {
        return ($features[self::FEATURE] ?? false) === true;
    }

    public static function price(FurniturePricingGrid $grid, FurnitureMaterials $materials, float $width, float $depth): float
    {
        return $width * $depth / 1_000_000 * $materials->part(self::FEATURE) + $grid->get('worktop', 'fixed', 'supplement');
    }

    public static function settings(FurniturePricingGrid $grid): array
    {
        return ['default_color_id' => MaterialPrices::colorId((int) $grid->get('worktop', 'default', 'color_id'))];
    }
}

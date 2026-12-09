<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final class WoodBase
{
    public const HEIGHTS_MM = [80, 100, 120, 150];
    public const DEFAULT_HEIGHT_MM = 100;

    public static function height(mixed $value): int
    {
        $number = is_string($value) && is_numeric($value) ? (float) $value : $value;
        if (!is_int($number) && !is_float($number)) {
            return self::DEFAULT_HEIGHT_MM;
        }
        foreach (self::HEIGHTS_MM as $height) {
            if ((float) $number === (float) $height) {
                return $height;
            }
        }
        return self::DEFAULT_HEIGHT_MM;
    }

    public static function price(FurniturePricingGrid $grid, float $width, int $heightMm): float
    {
        return $width / 1000 * $grid->get('bases', 'wood', 'price_per_linear_meter') * ($heightMm / self::DEFAULT_HEIGHT_MM);
    }
}

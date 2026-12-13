<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final class DrawerModels
{
    public const AVAILABLE_DEPTHS_MM = [
        'N' => [400, 450, 500, 550],
        'M' => [270, 300, 350, 400, 450, 500, 550, 600],
        'K' => [300, 350, 400, 450, 500, 550, 600],
        'E_TUBE' => [270, 300, 350, 400, 450, 500, 550, 600],
        'E_BOXCAP' => [270, 300, 350, 400, 450, 500, 550, 600],
        'E_BOXCOVER' => [450, 500, 550, 600],
    ];

    public const DEFAULT_KEY = 'M';

    private const BOX_SETBACK_FROM_FRONT_MM = 1.0;

    private const BOX_BACK_PANEL_MM = 24.0;

    private const BOX_SLIDE_CLEARANCE_MM = 4.0;

    private const BOX_DEPTH_LOSS_MM = self::BOX_SETBACK_FROM_FRONT_MM + self::BOX_BACK_PANEL_MM + self::BOX_SLIDE_CLEARANCE_MM;

    private const FLUSH_FACADE_RECESS_MM = 27.0;

    public static function normalizeKey(mixed $value): string
    {
        $key = is_string($value) ? strtoupper($value) : '';
        return array_key_exists($key, self::AVAILABLE_DEPTHS_MM) ? $key : self::DEFAULT_KEY;
    }

    public static function resolveDepthMm(string $modelKey, float $usableDepthMm): float
    {
        $depths = self::AVAILABLE_DEPTHS_MM[$modelKey] ?? self::AVAILABLE_DEPTHS_MM[self::DEFAULT_KEY];
        $fitting = array_filter($depths, static fn(int $depth): bool => $depth <= $usableDepthMm + 0.5);
        return $fitting === [] ? max($usableDepthMm, 0.0) : (float) max($fitting);
    }

    public static function usableDepthMm(float $furnitureDepthMm, bool $flushMounting): float
    {
        return $furnitureDepthMm - ($flushMounting ? self::FLUSH_FACADE_RECESS_MM : 0.0) - self::BOX_DEPTH_LOSS_MM;
    }

    public static function priceDepthMm(string $modelKey, float $resolvedDepthMm): int
    {
        $depths = self::AVAILABLE_DEPTHS_MM[$modelKey] ?? self::AVAILABLE_DEPTHS_MM[self::DEFAULT_KEY];
        $rounded = (int) round($resolvedDepthMm);
        return in_array($rounded, $depths, true) ? $rounded : min($depths);
    }

    public static function gridItemType(string $modelKey): string
    {
        return strtolower($modelKey);
    }

    public static function gridParamName(int $depthMm): string
    {
        return 'depth_' . $depthMm;
    }
}

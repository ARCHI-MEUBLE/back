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

    /**
     * Profondeur que le meuble laisse aux parois latérales du caisson : c'est la longueur des glissières du catalogue, pas
     * celle du tiroir entier. Même calcul que drawerBoxUsableDepthMm côté front (lib/configurator/drawerFacade.ts) : à
     * garder égal, sinon le prix ne suit plus ce que montre la vue 3D.
     * Le caisson commence à l'arrière de la façade : en applique, ses parois sont 1 mm derrière le bord avant du meuble
     * (façade de 20 mm centrée 9 mm devant), il reste donc le fond (24 mm) et le jeu (4 mm), soit 29 mm.
     * En encastré, la façade recule en plus de 27 mm dans l'ouverture.
     */
    public static function usableDepthMm(float $furnitureDepthMm, bool $flushMounting): float
    {
        return $furnitureDepthMm + ($flushMounting ? -27.0 : 0.0) - 29.0;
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

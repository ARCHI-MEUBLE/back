<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

// Catalogue des références de caisson de tiroir (gamme Merivox), codé en dur comme son équivalent front
// (src/lib/configurator/drawerModels.ts) : pas encore d'admin pour créer ou modifier des références, seulement
// pour régler leur prix (pricing_config, catégorie "drawers" : un paramètre par référence et par profondeur de
// glissière). Les deux catalogues (ici et côté front) doivent rester synchronisés à la main si une référence
// change.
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

    // Seule M couvre toute la plage de profondeurs (même choix que DEFAULT_DRAWER_MODEL_KEY côté front) : elle
    // ne sera donc jamais grisée par la profondeur du meuble.
    public const DEFAULT_KEY = 'M';

    // Clé envoyée par le configurateur (zone.drawerModelId) -> clé connue, ou la référence par défaut si absente,
    // inconnue ou périmée (référence retirée du catalogue depuis l'enregistrement de la configuration).
    public static function normalizeKey(mixed $value): string
    {
        $key = is_string($value) ? strtoupper($value) : '';
        return array_key_exists($key, self::AVAILABLE_DEPTHS_MM) ? $key : self::DEFAULT_KEY;
    }

    // Profondeur de glissière réellement posée (mm) : la plus grande valeur du modèle qui tient dans la
    // profondeur utile du meuble, ou cette profondeur utile elle-même si aucune ne tient. Même règle que
    // resolveDrawerDepthMm côté front (src/lib/configurator/drawerModels.ts).
    public static function resolveDepthMm(string $modelKey, float $usableDepthMm): float
    {
        $depths = self::AVAILABLE_DEPTHS_MM[$modelKey] ?? self::AVAILABLE_DEPTHS_MM[self::DEFAULT_KEY];
        $fitting = array_filter($depths, static fn(int $depth): bool => $depth <= $usableDepthMm + 0.5);
        return $fitting === [] ? max($usableDepthMm, 0.0) : (float) max($fitting);
    }

    // Profondeur utile du meuble (mm) jusqu'à la vraie plaque du fond : même formule que ThreeCanvas.tsx
    // (usableDepth) -- rainure du fond (20 mm) + épaisseur dessinée du fond (4 mm), et le montage encastré
    // recule la façade de 27 mm de plus.
    public static function usableDepthMm(float $furnitureDepthMm, bool $flushMounting): float
    {
        return $furnitureDepthMm + ($flushMounting ? -27.0 : 0.0) - 19.0;
    }

    // Profondeur (mm) à utiliser pour chercher le prix dans la grille : celle résolue par resolveDepthMm() si
    // elle correspond à une glissière réelle du catalogue, sinon la plus courte du modèle (meuble trop peu
    // profond pour aucune glissière standard -- cas déjà signalé au client par drawerModelDisabledReason côté
    // front, donc normalement déjà évité, mais on facture quand même au prix connu le plus proche plutôt que 0).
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

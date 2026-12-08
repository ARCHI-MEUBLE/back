<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

// Caisson bois (socle « wood » du configurateur) : quatre hauteurs au choix, enregistrée dans config_data.styling.socleHeight
// (en mm). Le prix du socle bois de la grille (bases / wood / price_per_linear_meter) est celui d'un caisson de la hauteur
// standard, 100 mm, et suit la hauteur choisie : un caisson de 150 mm coûte une fois et demie plus que celui de 100 mm.
// Les configurations enregistrées avant le choix n'ont pas de hauteur : 100 mm, leur prix ne change pas.
// Texte de génération : « S2(hauteur) » (voir char=="S" dans procedure_real.py), « S2 » seul valant 100 mm.
final class WoodBase
{
    public const HEIGHTS_MM = [80, 100, 120, 150];
    public const DEFAULT_HEIGHT_MM = 100;

    // Hauteur lue dans une configuration enregistrée : rien d'y est garanti, toute autre valeur donne 100 mm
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

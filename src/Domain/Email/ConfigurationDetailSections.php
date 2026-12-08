<?php

declare(strict_types=1);

namespace App\Domain\Email;

use App\Domain\Pricing\WoodBase;
use App\Domain\Pricing\Worktop;

final class ConfigurationDetailSections
{
    public static function dimensions(array $dim): string
    {
        $w = $dim['width'] ?? 0;
        $h = $dim['height'] ?? 0;
        $d = $dim['depth'] ?? 0;
        return "
                    <div style='background-color: #FAFAF9; padding: 24px; border: 1px solid #E8E6E3; margin-bottom: 24px;'>
                        <h4 style='margin: 0 0 16px 0; color: #1A1917; font-size: 14px; text-transform: uppercase; tracking: 0.1em; font-weight: 700;'>📐 Dimensions de l'ouvrage</h4>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Largeur</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$w} mm</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Hauteur</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$h} mm</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px;'>Profondeur</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$d} mm</td>
                            </tr>
                        </table>
                    </div>
                ";
    }

    public static function materialsAndDoors(array $styling, array $features): string
    {
        $material = $styling['materialLabel'] ?? ($styling['materialKey'] ?? 'Standard');
        $finish = $styling['finish'] ?? 'Non spécifiée';
        $color = $styling['colorLabel'] ?? ($styling['color'] ?? 'Standard');
        $socle = $styling['socle'] ?? 'none';
        $socleLabel = $socle === 'metal' ? 'Socle métal noir' : ($socle === 'wood' ? 'Socle bois, ' . WoodBase::height($styling['socleHeight'] ?? null) . ' mm de haut' : 'Sans socle (pose au sol)');
        $installationLabel = ($features['installation'] ?? false) === true ? 'Comprise' : 'Non comprise (livraison seule)';
        $worktopLabel = Worktop::chosen($features) ? 'Oui, posé sur le dessus' : 'Sans plateau';
        $html = "
                    <div style='background-color: #FAFAF9; padding: 24px; border: 1px solid #E8E6E3; margin-bottom: 24px;'>
                        <h4 style='margin: 0 0 16px 0; color: #1A1917; font-size: 14px; text-transform: uppercase; tracking: 0.1em; font-weight: 700;'>🎨 Finitions & Matériaux</h4>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Matériau principal</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$material}</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Finition</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$finish}</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Couleur dominante</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$color}</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Type de socle</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$socleLabel}</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Plateau de meuble</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$worktopLabel}</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Plateau de meuble</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$worktopLabel}</td>
                            </tr>
                            <tr>
                                <td style='padding: 10px 0; color: #706F6C; font-size: 14px;'>Kit ou pose</td>
                                <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$installationLabel}</td>
                            </tr>
                        </table>
                    </div>
                ";
        $doorType = $features['doorType'] ?? 'none';
        if ($doorType !== 'none') {
            $html .= DoorDetailSection::html($doorType, $features['doorSide'] ?? 'none');
        }
        return $html;
    }

    public static function multiColor(array $componentColors): string
    {
        if ($componentColors === []) {
            return '';
        }
        $labels = ['structure' => 'Structure', 'drawers' => 'Tiroirs', 'doors' => 'Portes', 'shelves' => 'Étagères', 'back' => 'Fond', 'base' => 'Socle', 'worktop' => 'Plateau'];
        $html = "
                        <div style='background-color: #FAFAF9; padding: 24px; border: 1px solid #E8E6E3; margin-bottom: 24px;'>
                            <h4 style='margin: 0 0 16px 0; color: #1A1917; font-size: 14px; text-transform: uppercase; tracking: 0.1em; font-weight: 700;'>🌈 Détails Multi-couleurs</h4>
                            <table style='width: 100%; border-collapse: collapse;'>
                    ";
        foreach ($componentColors as $key => $val) {
            if (!isset($labels[$key])) {
                continue;
            }
            $cLabel = $val['colorLabel'] ?? ($val['hex'] ?? 'Standard');
            $html .= "
                                <tr>
                                    <td style='padding: 8px 0; color: #706F6C; font-size: 13px; border-bottom: 1px solid #F0EFEA;'>{$labels[$key]}</td>
                                    <td style='padding: 8px 0; color: #1A1917; text-align: right; font-weight: 500;'>{$cLabel}</td>
                                </tr>
                            ";
        }
        return $html . '</table></div>';
    }

    public static function accessories(array $accessoriesList): string
    {
        if ($accessoriesList === []) {
            return '';
        }
        $html = "
                            <div style='background-color: #FAFAF9; padding: 24px; border: 1px solid #E8E6E3; margin-bottom: 24px;'>
                                <h4 style='margin: 0 0 16px 0; color: #1A1917; font-size: 14px; text-transform: uppercase; tracking: 0.1em; font-weight: 700;'>📦 Aménagements intérieurs</h4>
                                <table style='width: 100%; border-collapse: collapse;'>
                        ";
        foreach ($accessoriesList as $acc) {
            $html .= "
                                <tr>
                                    <td style='padding: 8px 0; color: #1A1917; font-size: 13px; border-bottom: 1px solid #F0EFEA;'>
                                        <span style='color: #8B7355; margin-right: 8px;'>•</span> {$acc}
                                    </td>
                                </tr>
                            ";
        }
        return $html . '</table></div>';
    }
}

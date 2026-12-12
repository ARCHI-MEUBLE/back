<?php

declare(strict_types=1);

namespace App\Domain\Email;

final class DoorDetailSection
{
    public static function html(string $doorType, string $doorSide): string
    {
        $doorTypeLabel = match ($doorType) {
            'sliding' => 'Coulissante', 'hinged' => 'Battante', 'lift' => 'Relevable',
            'double' => 'Double porte', 'single' => 'Porte simple', default => 'Aucune',
        };
        $doorSideLabel = match ($doorSide) {
            'left' => 'Gauche', 'right' => 'Droite', default => 'N/A',
        };
        return "
                        <div style='background-color: #FAFAF9; padding: 24px; border: 1px solid #E8E6E3; margin-bottom: 24px;'>
                            <h4 style='margin: 0 0 16px 0; color: #1A1917; font-size: 14px; text-transform: uppercase; tracking: 0.1em; font-weight: 700;'>🚪 Système d'ouverture</h4>
                            <table style='width: 100%; border-collapse: collapse;'>
                                <tr>
                                    <td style='padding: 10px 0; color: #706F6C; font-size: 14px; border-bottom: 1px solid #F0EFEA;'>Type de porte</td>
                                    <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$doorTypeLabel}</td>
                                </tr>
                                <tr>
                                    <td style='padding: 10px 0; color: #706F6C; font-size: 14px;'>Sens d'ouverture</td>
                                    <td style='padding: 10px 0; color: #1A1917; text-align: right; font-weight: 600;'>{$doorSideLabel}</td>
                                </tr>
                            </table>
                        </div>
                    ";
    }
}

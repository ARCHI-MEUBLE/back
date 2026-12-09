<?php

declare(strict_types=1);

namespace App\Domain\Email;

final class QuoteRequestAddressSection
{
    private const LABEL_STYLE = 'margin: 0 0 8px 0; color: #A8A7A3; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em;';

    public static function html(array $escaped): string
    {
        $installation = (string) ($escaped['installation_address'] ?? '');
        $customer = (string) ($escaped['customer_address'] ?? '');
        if ($installation === '' && $customer === '') {
            return '';
        }
        $label = self::LABEL_STYLE;
        $place = $installation !== '' ? $installation : 'Non renseigné';
        $home = $customer === '' || $customer === $installation ? 'Identique au lieu de pose' : $customer;
        return "<p style='{$label}'>Lieu de pose du meuble</p><p style='margin: 0 0 24px 0; white-space: pre-wrap;'>{$place}</p>"
            . "<p style='{$label}'>Adresse du client</p><p style='margin: 0 0 24px 0; white-space: pre-wrap;'>{$home}</p>";
    }
}

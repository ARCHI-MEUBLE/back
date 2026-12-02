<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

final class CompanyIds
{
    private const LA_POSTE_SIREN = '356000000';

    public static function digits(string $value): string
    {
        return preg_replace('/\s+/', '', $value) ?? '';
    }

    public static function luhn(string $digits): bool
    {
        $sum = 0;
        $length = strlen($digits);
        for ($i = 0; $i < $length; $i++) {
            $digit = (int) $digits[$length - 1 - $i];
            if ($i % 2 === 1) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }
        return $sum % 10 === 0;
    }

    public static function sirenOf(string $value): ?string
    {
        $digits = self::digits($value);
        if (preg_match('/^\d{9}$/', $digits) === 1) {
            return self::luhn($digits) ? $digits : null;
        }
        if (preg_match('/^\d{14}$/', $digits) !== 1 || !self::luhn(substr($digits, 0, 9))) {
            return null;
        }
        $valid = str_starts_with($digits, self::LA_POSTE_SIREN)
            ? array_sum(array_map('intval', str_split($digits))) % 5 === 0
            : self::luhn($digits);
        return $valid ? substr($digits, 0, 9) : null;
    }

    public static function vatNumber(string $siren): string
    {
        return sprintf('FR%02d%s', (12 + 3 * ((int) $siren % 97)) % 97, $siren);
    }

    public static function errors(array $settings): array
    {
        $errors = [];
        $siren = trim((string) ($settings['siren'] ?? ''));
        $sirenDigits = $siren !== '' ? self::sirenOf($siren) : null;
        if ($siren !== '' && $sirenDigits === null) {
            $errors['siren'] = 'SIREN ou SIRET invalide : 9 ou 14 chiffres, dont le dernier est une clé de contrôle. Vérifiez une faute de frappe.';
        }
        $vat = strtoupper(self::digits((string) ($settings['vat_number'] ?? '')));
        if ($vat === '' || ($settings['vat_regime'] ?? '') !== InvoiceSettings::VAT_STANDARD) {
            return $errors;
        }
        if (preg_match('/^FR\d{11}$/', $vat) !== 1) {
            $errors['vat_number'] = 'N° de TVA invalide : « FR » suivi de 11 chiffres (2 chiffres de clé puis le SIREN).';
        } elseif (self::vatNumber(substr($vat, 4)) !== $vat) {
            $errors['vat_number'] = 'N° de TVA invalide : sa clé ne correspond pas au SIREN qu\'il contient.';
        } elseif ($sirenDigits !== null && substr($vat, 4) !== $sirenDigits) {
            $errors['vat_number'] = 'Le n° de TVA ne correspond pas au SIREN saisi (attendu : ' . self::vatNumber($sirenDigits) . ').';
        }
        return $errors;
    }
}

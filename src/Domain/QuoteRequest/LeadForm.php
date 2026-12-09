<?php

declare(strict_types=1);

namespace App\Domain\QuoteRequest;

use App\Domain\Shared\DomainException;

final class LeadForm
{
    public const ADDRESS_MAX_LENGTH = 300;

    public static function addresses(array $form): array
    {
        $fields = self::fields($form, [], ['installation_address' => self::ADDRESS_MAX_LENGTH, 'customer_address' => self::ADDRESS_MAX_LENGTH]);
        return [
            'installation_address' => $fields['installation_address'],
            'customer_address' => $fields['customer_address'] !== '' ? $fields['customer_address'] : $fields['installation_address'],
        ];
    }

    public static function fields(array $form, array $required, array $optional = []): array
    {
        $fields = [];
        foreach ($required + $optional as $name => $maxLength) {
            $value = $form[$name] ?? '';
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '' && isset($required[$name])) {
                throw new DomainException('Tous les champs obligatoires doivent être remplis');
            }
            if (mb_strlen($value) > $maxLength) {
                throw new DomainException(sprintf('Le champ %s est trop long (%d caractères maximum)', $name, $maxLength));
            }
            $fields[$name] = $value;
        }
        if (isset($fields['email']) && filter_var($fields['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Adresse email invalide');
        }
        return $fields;
    }
}

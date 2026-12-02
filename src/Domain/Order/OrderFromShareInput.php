<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Lib\Validation\Field;
use App\Lib\Validation\Schema;

final class OrderFromShareInput
{
    public static function validate(array $input): array
    {
        $data = Schema::object([
            'share' => Field::string()->required('Collez le lien du meuble reçu dans l\'e-mail de demande')->maxLength(500),
            'first_name' => Field::string()->required('Le prénom du client est obligatoire')->maxLength(100),
            'last_name' => Field::string()->required('Le nom du client est obligatoire')->maxLength(100),
            'email' => Field::string()->required("L'e-mail du client est obligatoire : le lien de paiement et la facture y sont envoyés")
                ->email("L'e-mail du client est invalide")->maxLength(200),
            'phone' => Field::string()->nullable()->maxLength(30),
            'billing_address' => Field::string()->required("L'adresse de facturation est obligatoire : elle figure sur la facture")->minLength(8, 'Adresse de facturation trop courte')->maxLength(300),
            'shipping_address' => Field::string()->nullable()->maxLength(300),
            'furniture_name' => Field::string()->nullable()->maxLength(150),
            'price' => Field::float()->nullable()->min(1, 'Le prix du meuble doit être positif')->max(100000, 'Prix du meuble trop élevé'),
            'price_note' => Field::string()->nullable()->maxLength(300),
            'delivery_included' => Field::bool()->default(false),
            'notes' => Field::string()->nullable()->maxLength(1000),
        ])->validate($input);
        foreach (['first_name', 'last_name', 'email', 'billing_address'] as $key) {
            $data[$key] = trim((string) $data[$key]);
        }
        $data['email'] = strtolower($data['email']);
        foreach (['phone', 'shipping_address', 'furniture_name', 'price_note', 'notes'] as $key) {
            $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
            $data[$key] = $value !== '' ? $value : null;
        }
        $data['delivery_included'] = ($data['delivery_included'] ?? false) === true;
        return $data;
    }
}

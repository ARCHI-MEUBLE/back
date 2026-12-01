<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\Shared\DomainException;
use App\Lib\Validation\Field;
use App\Lib\Validation\Schema;

final class QuoteInput
{
    public const DEFAULT_VALID_DAYS = 30;

    public static function validate(array $input): array
    {
        $data = Schema::object([
            'request_id' => Field::int()->required('Demande introuvable'),
            'furniture_name' => Field::string()->required('Le nom du meuble est obligatoire')->maxLength(150),
            'designation' => Field::string()->nullable()->maxLength(600),
            'share' => Field::string()->nullable()->maxLength(500),
            'price' => Field::float()->required('Le prix du meuble est obligatoire')->min(1, 'Le prix du meuble doit être positif')->max(100000, 'Prix du meuble trop élevé'),
            'shipping_amount' => Field::float()->default(0.0)->min(0, 'La livraison ne peut pas être négative')->max(10000, 'Livraison trop chère'),
            'deposit_percentage' => Field::float()->default(0.0)->min(0, "L'acompte ne peut pas être négatif")->max(90, "L'acompte ne peut pas dépasser 90 %"),
            'lead_time' => Field::string()->required('Le délai de fabrication et de livraison est obligatoire')->maxLength(120),
            'valid_days' => Field::int()->default(self::DEFAULT_VALID_DAYS)->min(7, 'Un devis doit rester valable au moins 7 jours')->max(90, 'Un devis reste valable 90 jours au plus'),
            'message' => Field::string()->nullable()->maxLength(3000),
        ])->validate($input);
        foreach (['furniture_name', 'lead_time'] as $key) {
            $data[$key] = trim((string) $data[$key]);
        }
        foreach (['designation', 'share', 'message'] as $key) {
            $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
            $data[$key] = $value !== '' ? $value : null;
        }
        $data['price'] = round((float) $data['price'], 2);
        $data['shipping_amount'] = round((float) ($data['shipping_amount'] ?? 0), 2);
        $data['deposit_percentage'] = round((float) ($data['deposit_percentage'] ?? 0), 2);
        $data['valid_days'] = (int) ($data['valid_days'] ?? self::DEFAULT_VALID_DAYS);
        return $data;
    }

    public static function acceptance(array $input): array
    {
        $data = Schema::object([
            'first_name' => Field::string()->required('Votre prénom est obligatoire')->maxLength(100),
            'last_name' => Field::string()->required('Votre nom est obligatoire')->maxLength(100),
            'phone' => Field::string()->nullable()->maxLength(30),
            'billing_address' => Field::string()->required("L'adresse de facturation est obligatoire")->minLength(8, 'Adresse de facturation trop courte')->maxLength(300),
            'shipping_address' => Field::string()->nullable()->maxLength(300),
            'signature' => Field::string()->required('Saisissez votre nom pour signer le devis')->minLength(3, 'Saisissez votre nom complet pour signer')->maxLength(150),
            'accept_terms' => Field::bool()->default(false),
        ])->validate($input);
        if (($data['accept_terms'] ?? false) !== true) {
            throw new DomainException('Cochez la case pour accepter le devis et ses conditions');
        }
        foreach (['first_name', 'last_name', 'billing_address', 'signature'] as $key) {
            $data[$key] = trim((string) $data[$key]);
        }
        foreach (['phone', 'shipping_address'] as $key) {
            $value = isset($data[$key]) ? trim((string) $data[$key]) : '';
            $data[$key] = $value !== '' ? $value : null;
        }
        return $data;
    }
}

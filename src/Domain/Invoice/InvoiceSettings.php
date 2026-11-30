<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

final class InvoiceSettings
{
    public const STATUS_COMPANY = 'societe';
    public const STATUS_INDIVIDUAL = 'entrepreneur_individuel';
    public const VAT_STANDARD = 'standard';
    public const VAT_FRANCHISE = 'franchise';

    public const DEFAULTS = [
        'seller_name' => 'ArchiMeuble',
        'legal_status' => '',
        'legal_form' => '',
        'share_capital' => '',
        'address' => '30 Rue Henri Regnault, 59000 Lille, France',
        'siren' => '',
        'registration' => '',
        'vat_number' => '',
        'phone' => '06 01 06 28 67',
        'email' => 'pro.archimeuble@gmail.com',
        'vat_regime' => self::VAT_STANDARD,
        'vat_rate' => 20.0,
        'franchise_mention' => 'TVA non applicable, art. 293 B du CGI',
        'vat_on_debits' => false,
        'payment_terms' => 'Paiement comptant à la commande par carte bancaire (Stripe). Escompte pour paiement anticipé : néant.',
        'late_penalties' => 'En cas de retard de paiement : pénalités au taux directeur de la BCE majoré de 10 points, exigibles sans rappel ; pour les clients professionnels, indemnité forfaitaire pour frais de recouvrement de 40 €.',
        'legal_guarantee' => 'Garantie légale de conformité de 2 ans à compter de la livraison (art. L. 217-3 et suivants du code de la consommation) et garantie des vices cachés (art. 1641 et suivants du code civil).',
        'insurance' => '',
        'other_mentions' => '',
        'invoice_prefix' => 'FAC',
        'credit_note_prefix' => 'AV',
    ];

    private const TEXT_LIMITS = [
        'seller_name' => 120, 'legal_form' => 60, 'share_capital' => 40, 'address' => 200, 'siren' => 20,
        'registration' => 120, 'vat_number' => 30, 'phone' => 30, 'email' => 120, 'franchise_mention' => 200,
        'payment_terms' => 400, 'late_penalties' => 600, 'legal_guarantee' => 600, 'insurance' => 400, 'other_mentions' => 600,
    ];

    public static function normalize(array $input): array
    {
        $settings = self::DEFAULTS;
        foreach (self::TEXT_LIMITS as $key => $limit) {
            if (array_key_exists($key, $input)) {
                $settings[$key] = mb_substr(trim(is_scalar($input[$key]) ? (string) $input[$key] : ''), 0, $limit);
            }
        }
        $status = $input['legal_status'] ?? $settings['legal_status'];
        $settings['legal_status'] = in_array($status, [self::STATUS_COMPANY, self::STATUS_INDIVIDUAL], true) ? $status : '';
        $regime = $input['vat_regime'] ?? $settings['vat_regime'];
        $settings['vat_regime'] = $regime === self::VAT_FRANCHISE ? self::VAT_FRANCHISE : self::VAT_STANDARD;
        $rate = is_numeric($input['vat_rate'] ?? null) ? (float) $input['vat_rate'] : $settings['vat_rate'];
        $settings['vat_rate'] = max(0.0, min(100.0, round($rate, 2)));
        $settings['vat_on_debits'] = ($input['vat_on_debits'] ?? $settings['vat_on_debits']) === true;
        foreach (['invoice_prefix', 'credit_note_prefix'] as $key) {
            $prefix = strtoupper(trim(is_string($input[$key] ?? null) ? $input[$key] : $settings[$key]));
            $settings[$key] = preg_match('/^[A-Z0-9]{1,8}$/', $prefix) === 1 ? $prefix : self::DEFAULTS[$key];
        }
        if ($settings['credit_note_prefix'] === $settings['invoice_prefix']) {
            $settings['credit_note_prefix'] = $settings['invoice_prefix'] === 'AV' ? 'AVO' : 'AV';
        }
        return $settings;
    }

    public static function missing(array $settings): array
    {
        $missing = [];
        $require = static function (string $key, string $label) use ($settings, &$missing): void {
            if (trim((string) ($settings[$key] ?? '')) === '') {
                $missing[] = $label;
            }
        };
        $require('seller_name', 'Dénomination sociale ou nom et prénom');
        if (($settings['legal_status'] ?? '') === '') {
            $missing[] = 'Statut juridique (société ou entrepreneur individuel)';
        }
        $require('address', 'Adresse du siège ou de domiciliation');
        if (!self::isSirenOrSiret((string) ($settings['siren'] ?? ''))) {
            $missing[] = 'Numéro SIREN (9 chiffres) ou SIRET (14 chiffres) valide';
        }
        if (($settings['legal_status'] ?? '') === self::STATUS_COMPANY) {
            $require('legal_form', 'Forme juridique (SAS, SARL…)');
            $require('share_capital', 'Montant du capital social');
        }
        if (($settings['vat_regime'] ?? '') === self::VAT_STANDARD) {
            $require('vat_number', 'Numéro de TVA intracommunautaire');
        } else {
            $require('franchise_mention', 'Mention de franchise en base de TVA');
        }
        $require('insurance', 'Assurance professionnelle (obligatoire pour une activité artisanale : assureur, contrat, couverture)');
        return $missing;
    }

    public static function isSirenOrSiret(string $value): bool
    {
        return CompanyIds::sirenOf($value) !== null;
    }

    public static function vatApplies(array $settings): bool
    {
        return ($settings['vat_regime'] ?? self::VAT_STANDARD) === self::VAT_STANDARD && (float) ($settings['vat_rate'] ?? 0) > 0;
    }
}

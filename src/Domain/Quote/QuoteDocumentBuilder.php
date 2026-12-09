<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\Invoice\InvoiceAmounts;
use App\Domain\Invoice\InvoiceSettings;
use App\Domain\Payment\PaymentStrategyRepository;
use DateTimeImmutable;

final class QuoteDocumentBuilder
{
    public const RETRACTION = 'Meuble fabriqué selon vos spécifications et nettement personnalisé : il ne bénéficie pas du droit de rétractation (article L221-28 3° du code de la consommation).';

    public static function build(array $request, array $draft, array $settings, DateTimeImmutable $now, DateTimeImmutable $validUntil): array
    {
        $rate = InvoiceSettings::vatApplies($settings) ? (float) $settings['vat_rate'] : 0.0;
        $total = round($draft['price'] + $draft['shipping_amount'], 2);
        $lines = [InvoiceAmounts::line($draft['designation'], 1, $draft['price'], $draft['price'], $rate)];
        if ($draft['shipping_amount'] > 0) {
            $lines[] = InvoiceAmounts::line('Livraison', 1, $draft['shipping_amount'], $draft['shipping_amount'], $rate);
        }
        $schedule = self::schedule($total, (float) $draft['deposit_percentage']);
        return [
            'kind' => 'quote',
            'title' => 'DEVIS',
            'number' => '',
            'version' => (int) ($draft['version'] ?? 1),
            'issued_on' => $now->format('d/m/Y'),
            'valid_until' => $validUntil->format('d/m/Y'),
            'seller' => $settings,
            'customer' => [
                'name' => trim($request['first_name'] . ' ' . $request['last_name']),
                'email' => (string) $request['email'],
                'phone' => (string) ($request['phone'] ?? ''),
                'address' => (string) ($request['customer_address'] ?? ''),
                'installation_address' => (string) ($request['installation_address'] ?? ''),
            ],
            'nature' => $draft['installation'] ? 'Fabrication et livraison d\'un meuble sur mesure, pose et montage' : 'Fabrication et livraison d\'un meuble sur mesure',
            'lines' => $lines,
            'vat_rate' => $rate,
            'totals' => InvoiceAmounts::split($total, $rate),
            'summary' => [],
            'schedule' => $schedule,
            'lead_time' => $draft['lead_time'],
            'message' => $draft['message'],
            'conditions' => self::conditions($draft, $validUntil, $schedule),
            'mentions' => self::mentions($settings, $rate),
        ];
    }

    public static function schedule(float $total, float $depositPercentage): array
    {
        if ($depositPercentage <= 0) {
            return [['label' => "Paiement intégral à l'acceptation du devis", 'amount' => round($total, 2), 'type' => 'full']];
        }
        [$deposit, $remaining] = PaymentStrategyRepository::split($total, $depositPercentage);
        return [
            ['label' => 'Acompte de ' . InvoiceAmounts::rate($depositPercentage) . " à l'acceptation du devis", 'amount' => $deposit, 'type' => 'deposit'],
            ['label' => 'Solde avant la livraison', 'amount' => $remaining, 'type' => 'balance'],
        ];
    }

    private static function conditions(array $draft, DateTimeImmutable $validUntil, array $schedule): array
    {
        $deposit = count($schedule) > 1;
        $payment = $deposit
            ? sprintf('Paiement par carte bancaire (Stripe) : acompte de %s à l\'acceptation du devis, puis solde de %s avant la livraison.', InvoiceAmounts::format($schedule[0]['amount']), InvoiceAmounts::format($schedule[1]['amount']))
            : sprintf('Paiement intégral de %s par carte bancaire (Stripe) à l\'acceptation du devis.', InvoiceAmounts::format($schedule[0]['amount']));
        $conditions = [
            'Devis gratuit, valable jusqu\'au ' . $validUntil->format('d/m/Y') . ' inclus.',
            'Délai de fabrication et de livraison : ' . $draft['lead_time'] . ', à compter du paiement ' . ($deposit ? 'de l\'acompte.' : 'de la commande.'),
            $payment,
        ];
        if ($draft['shipping_amount'] <= 0) {
            $conditions[] = 'Livraison comprise dans le prix.';
        }
        $conditions[] = self::RETRACTION;
        $conditions[] = 'Acceptation en ligne depuis le lien reçu par e-mail : vos nom, date et heure d\'accord sont enregistrés et valent signature du devis.';
        return $conditions;
    }

    private static function mentions(array $settings, float $rate): array
    {
        $mentions = [];
        if ($rate <= 0 && ($settings['vat_regime'] ?? '') === InvoiceSettings::VAT_FRANCHISE) {
            $mentions[] = (string) $settings['franchise_mention'];
        }
        foreach (['legal_guarantee', 'insurance', 'other_mentions'] as $key) {
            $text = trim((string) ($settings[$key] ?? ''));
            if ($text !== '') {
                $mentions[] = $key === 'insurance' ? 'Assurance professionnelle : ' . $text : $text;
            }
        }
        return $mentions;
    }
}

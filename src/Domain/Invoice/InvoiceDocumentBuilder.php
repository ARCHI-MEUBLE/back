<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use DateTimeImmutable;

final class InvoiceDocumentBuilder
{
    public const TITLES = [
        'invoice' => 'FACTURE',
        'deposit' => "FACTURE D'ACOMPTE",
        'balance' => 'FACTURE DE SOLDE',
        'credit_note' => 'AVOIR',
    ];

    public static function build(string $kind, array $order, array $customer, array $lines, array $settings, DateTimeImmutable $date, array $context): array
    {
        $rate = InvoiceSettings::vatApplies($settings) ? (float) $settings['vat_rate'] : 0.0;
        $orderTotal = InvoiceAmounts::split(InvoiceAmounts::money($order['total_amount'] ?? 0), $rate);
        $amount = InvoiceAmounts::split((float) $context['amount'], $rate);
        $day = $date->format('d/m/Y');
        return [
            'kind' => $kind,
            'title' => self::TITLES[$kind],
            'issued_on' => $day,
            'sale_date_label' => match ($kind) {
                'deposit' => "Date de versement de l'acompte",
                'credit_note' => 'Date du remboursement',
                default => 'Date de la vente',
            },
            'sale_date' => $day,
            'order' => [
                'number' => (string) ($order['order_number'] ?? $order['id']),
                'date' => self::day($order['created_at'] ?? null),
            ],
            'seller' => $settings,
            'customer' => self::customer($order, $customer),
            'nature' => $lines['installation'] ? 'Livraison de biens et prestation de services (pose et montage)' : 'Livraison de biens',
            'lines' => $lines['lines'],
            'vat_rate' => $rate,
            'order_total' => $orderTotal,
            'summary' => self::summary($kind, $order, $orderTotal, $amount, $context),
            'totals' => $amount,
            'related' => $context['related'] ?? null,
            'payment' => $kind === 'credit_note'
                ? 'Remboursé le ' . $day . ' sur le moyen de paiement d\'origine (carte bancaire, Stripe).'
                : 'Acquittée : payée le ' . $day . ' par carte bancaire (Stripe).',
            'mentions' => self::mentions($settings, $rate),
        ];
    }

    private static function summary(string $kind, array $order, array $orderTotal, array $amount, array $context): array
    {
        $rows = [];
        if ($kind === 'deposit') {
            $percent = is_numeric($order['deposit_percentage'] ?? null) ? (float) $order['deposit_percentage'] : null;
            $rows[] = ['Total de la commande TTC', $orderTotal['ttc']];
            $rows[] = ['Acompte' . ($percent !== null && $percent > 0 ? ' de ' . InvoiceAmounts::rate($percent) : '') . ' sur la commande', $amount['ttc']];
        }
        if ($kind === 'balance') {
            $rows[] = ['Total de la commande TTC', $orderTotal['ttc']];
            foreach ($context['deposits'] ?? [] as $deposit) {
                $paidOn = self::day($deposit['issued_at'] ?? null);
                $label = 'Acompte versé' . ($paidOn !== '' ? ' le ' . $paidOn : '') . (($deposit['number'] ?? null) ? ' (facture n° ' . $deposit['number'] . ')' : '');
                $rows[] = [$label, -InvoiceAmounts::money($deposit['total_ttc'])];
            }
        }
        if ($kind === 'credit_note' && is_array($context['related'] ?? null)) {
            $rows[] = ['Avoir sur la facture n° ' . $context['related']['number'] . ' du ' . self::day($context['related']['issued_at']), $amount['ttc']];
        }
        return $rows;
    }

    private static function mentions(array $settings, float $rate): array
    {
        $mentions = [];
        if ($rate <= 0 && ($settings['vat_regime'] ?? '') === InvoiceSettings::VAT_FRANCHISE) {
            $mentions[] = (string) $settings['franchise_mention'];
        }
        if ($rate > 0 && ($settings['vat_on_debits'] ?? false) === true) {
            $mentions[] = 'Option pour le paiement de la taxe d\'après les débits.';
        }
        foreach (['payment_terms', 'late_penalties', 'legal_guarantee', 'insurance', 'other_mentions'] as $key) {
            $text = trim((string) ($settings[$key] ?? ''));
            if ($text !== '') {
                $mentions[] = $key === 'insurance' ? 'Assurance professionnelle : ' . $text : $text;
            }
        }
        return $mentions;
    }

    private static function customer(array $order, array $customer): array
    {
        $name = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
        $shipping = trim((string) ($order['shipping_address'] ?? ''));
        $billing = trim((string) ($order['billing_address'] ?? ''));
        $billing = $billing !== '' ? $billing : $shipping;
        $parts = array_map('strval', [$customer['address'] ?? '', trim(($customer['postal_code'] ?? '') . ' ' . ($customer['city'] ?? '')), $customer['country'] ?? '']);
        $fallback = implode(', ', array_filter($parts, static fn(string $part): bool => trim($part) !== ''));
        return [
            'name' => $name !== '' ? $name : (string) ($customer['email'] ?? 'Client'),
            'email' => (string) ($customer['email'] ?? ''),
            'phone' => (string) ($customer['phone'] ?? ''),
            'billing_address' => $billing !== '' ? $billing : $fallback,
            'shipping_address' => $shipping !== '' && $shipping !== $billing ? $shipping : null,
        ];
    }

    public static function day(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }
        $time = strtotime($value);
        return $time === false ? '' : date('d/m/Y', $time);
    }
}

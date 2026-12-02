<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use App\Domain\Order\OrderLines;
use App\Domain\Order\OrderRepository;

final class InvoiceLines
{
    private const MATERIALS = [
        'agglomere' => 'Aggloméré',
        'mdf_melamine' => 'MDF + revêtement (mélaminé)',
        'mdf + revetement (melamine)' => 'MDF + revêtement (mélaminé)',
        'plaque_bois' => 'Plaqué bois',
        'plaque bois' => 'Plaqué bois',
    ];

    private const COLORS = [
        'chene naturel' => 'Chêne naturel', 'bleu mineral' => 'Bleu minéral', 'pourpre imperial' => 'Pourpre impérial',
        'blush peche' => 'Blush pêche', 'noisette caramelisee' => 'Noisette caramélisée', 'noyer fume' => 'Noyer fumé',
        'saule poudre' => 'Saule poudré', 'vert foret profonde' => 'Vert forêt profonde',
    ];

    public function __construct(private readonly OrderRepository $orders) {}

    public function forOrder(array $order, float $rate): array
    {
        $orderId = (int) $order['id'];
        $lines = [];
        $installation = false;
        foreach ($this->orders->itemsFor($orderId) as $item) {
            $config = is_string($item['config_data'] ?? null) ? json_decode($item['config_data'], true) : ($item['config_data'] ?? null);
            $config = is_array($config) ? $config : [];
            $installation = $installation || OrderLines::installationSuffix($config) !== '';
            $lines[] = InvoiceAmounts::line(self::furniture($config), (int) ($item['quantity'] ?? 1), (float) ($item['unit_price'] ?? 0), self::total($item), $rate);
        }
        $extra = array_merge(
            OrderLines::facadeRows($this->orders->facadeItemsFor($orderId)),
            OrderLines::catalogueRows($this->orders->catalogueItemsFor($orderId)),
            OrderLines::sampleRows($this->orders->samplesFor($orderId)),
        );
        foreach ($extra as $row) {
            $lines[] = InvoiceAmounts::line($row['display_name'], $row['quantity'], $row['unit_price'], $row['total_price'], $rate);
        }
        $shipping = InvoiceAmounts::money($order['shipping_amount'] ?? 0);
        if ($shipping > 0) {
            $lines[] = InvoiceAmounts::line('Livraison', 1, $shipping, $shipping, $rate);
        }
        return ['lines' => $lines, 'installation' => $installation];
    }

    public static function furniture(array $config): string
    {
        $name = is_string($config['name'] ?? null) && trim($config['name']) !== '' ? trim($config['name']) : 'Meuble';
        $details = [];
        $dimensions = is_array($config['dimensions'] ?? null) ? $config['dimensions'] : [];
        $sizes = array_map(static fn(string $key): mixed => $dimensions[$key] ?? null, ['width', 'depth', 'height']);
        if (count(array_filter($sizes, 'is_numeric')) === 3) {
            $details[] = implode(' × ', array_map(static fn(mixed $v): string => (string) (int) round((float) $v), $sizes)) . ' mm (L × P × H)';
        }
        $styling = is_array($config['styling'] ?? null) ? $config['styling'] : [];
        $material = self::label($styling['materialKey'] ?? $styling['materialLabel'] ?? null, self::MATERIALS);
        if ($material !== null) {
            $details[] = $material;
        }
        $color = self::label($styling['colorLabel'] ?? null, self::COLORS);
        if ($color !== null) {
            $details[] = 'teinte ' . $color;
        }
        if (OrderLines::installationSuffix($config) !== '') {
            $details[] = 'pose et montage compris';
        }
        return $name . ' — meuble sur mesure' . ($details !== [] ? ', ' . implode(', ', $details) : '');
    }

    private static function label(mixed $value, array $known): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $key = strtolower(trim(strtr($value, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'e', 'î' => 'i', 'ï' => 'i'])));
        return $known[$key] ?? trim($value);
    }

    private static function total(array $item): ?float
    {
        return is_numeric($item['total_price'] ?? null) ? (float) $item['total_price'] : null;
    }
}

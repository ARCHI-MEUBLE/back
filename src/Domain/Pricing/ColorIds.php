<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final class ColorIds
{
    private const MAX_IDS = 500;
    private const MAX_DEPTH = 12;

    public static function from(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1) {
            $value = (int) $value;
        }
        return is_int($value) && $value > 0 ? $value : null;
    }

    public static function inConfiguration(array $config): array
    {
        $styling = is_array($config['styling'] ?? null) ? $config['styling'] : [];
        $ids = [$styling['colorId'] ?? null, $styling['selectedColorId'] ?? null];
        foreach (MaterialPrices::PARTS as $part) {
            $ids[] = self::forPart($config, $part);
        }
        $zone = $config['advancedZones'] ?? $config['rootZone'] ?? null;
        if (is_array($zone)) {
            self::inZone($zone, $ids, 0);
        }
        $valid = array_filter(array_map(self::from(...), $ids), static fn(?int $id): bool => $id !== null);
        return array_slice(array_values(array_unique($valid)), 0, self::MAX_IDS);
    }

    public static function forPart(array $config, string $part): mixed
    {
        $colors = is_array($config['componentColors'] ?? null) ? $config['componentColors'] : [];
        return is_array($colors[$part] ?? null) ? ($colors[$part]['colorId'] ?? null) : null;
    }

    private static function inZone(array $zone, array &$ids, int $level): void
    {
        if ($level > self::MAX_DEPTH || count($ids) > self::MAX_IDS) {
            return;
        }
        $ids[] = is_array($zone['zoneColor'] ?? null) ? ($zone['zoneColor']['colorId'] ?? null) : null;
        foreach (is_array($zone['children'] ?? null) ? $zone['children'] : [] as $child) {
            if (is_array($child)) {
                self::inZone($child, $ids, $level + 1);
            }
        }
    }
}

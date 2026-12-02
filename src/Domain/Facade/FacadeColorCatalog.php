<?php

declare(strict_types=1);

namespace App\Domain\Facade;

use App\Db\Connection;
use App\Domain\Pricing\PricingConfigRepository;
use App\Lib\Validation\ValidationException;

final class FacadeColorCatalog
{
    private const SELECT = 'SELECT sc.id, sc.name, sc.hex, sc.image_url, st.material,
            sc.furniture_price_per_m2 AS color_price_per_m2, mp.price_per_m2 AS material_price_per_m2
        FROM sample_colors sc
        JOIN sample_types st ON st.id = sc.type_id
        LEFT JOIN material_prices mp ON LOWER(mp.material) = LOWER(TRIM(st.material))
        WHERE sc.active IS NOT FALSE AND st.active IS NOT FALSE';
    private const DEFAULT_HEX = '#D8C7A1';

    public function __construct(private readonly Connection $db) {}

    public function active(float $defaultPricePerM2): array
    {
        $rows = $this->db->query(self::SELECT . ' ORDER BY st.position, st.id, sc.position, sc.id');
        $factor = $this->facadeFactor();
        return array_map(static fn(array $row): array => self::shape($row, $defaultPricePerM2, $factor), $rows);
    }

    public function get(int $colorId, float $defaultPricePerM2): array
    {
        $row = $this->db->queryOne(self::SELECT . ' AND sc.id = ?', [$colorId]);
        if ($row === null) {
            throw new ValidationException('Couleur de façade invalide');
        }
        return self::shape($row, $defaultPricePerM2, $this->facadeFactor());
    }

    public function facadeFactor(): float
    {
        $factor = (new PricingConfigRepository($this->db))->grid()->get('fronts', 'facade', 'material_factor');
        return $factor > 0 ? $factor : 1.0;
    }

    private static function shape(array $row, float $defaultPricePerM2, float $factor): array
    {
        $source = is_numeric($row['color_price_per_m2'] ?? null) ? 'color' : 'material';
        $base = (float) ($row[$source . '_price_per_m2'] ?? 0);
        $price = round($base * $factor, 2);
        if ($base <= 0) {
            [$source, $base, $price] = ['default', $defaultPricePerM2, $defaultPricePerM2];
        }
        $hex = is_string($row['hex'] ?? null) ? trim($row['hex']) : '';
        $image = is_string($row['image_url'] ?? null) ? trim($row['image_url']) : '';
        return [
            'id' => (int) $row['id'],
            'sample_color_id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'material' => trim((string) $row['material']),
            'color_hex' => $hex !== '' ? $hex : self::DEFAULT_HEX,
            'texture_url' => $image !== '' ? $image : null,
            'price_per_m2' => $price,
            'base_price_per_m2' => $base,
            'price_source' => $source,
        ];
    }
}

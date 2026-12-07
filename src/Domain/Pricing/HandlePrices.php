<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final class HandlePrices
{
    private const ORIENTATIONS = ['horizontal', 'vertical'];
    private const FLUSH_SHAPES = ['cup', 'recessed'];

    public function __construct(
        private readonly array $models = [],
        private readonly ?int $furnitureModel = null,
        private readonly array $flush = [],
        private readonly bool $noHandles = false,
    ) {}

    public static function fromModelRows(array $rows): self
    {
        $prices = [];
        $flush = [];
        foreach ($rows as $row) {
            if (is_array($row) && is_numeric($row['id'] ?? null) && is_numeric($row['price_per_unit'] ?? null)) {
                $prices[(int) $row['id']] = (float) $row['price_per_unit'];
                if (in_array($row['shape'] ?? null, self::FLUSH_SHAPES, true)) {
                    $flush[] = (int) $row['id'];
                }
            }
        }
        return new self($prices, null, $flush);
    }

    public function forFurniture(mixed $handles): self
    {
        $chosen = is_array($handles) ? self::modelId($handles['modelId'] ?? null) : null;
        $model = $chosen !== null && isset($this->models[$chosen]) ? $chosen : array_key_first($this->models);
        $noHandles = is_array($handles) && ($handles['noHandles'] ?? false) === true;
        return new self($this->models, is_int($model) ? $model : null, $this->flush, $noHandles);
    }

    public static function modelId(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }

    public function price(FurniturePricingGrid $grid, array $zone): float
    {
        if (self::isHidden($zone)) {
            return 0.0;
        }
        $customized = self::isCustomized($zone);
        $legacyType = is_string($zone['handleType'] ?? null) ? $zone['handleType'] : null;
        if (!$customized && $legacyType !== null && $grid->has('handles', $legacyType)) {
            return $grid->get('handles', $legacyType, 'price_per_unit');
        }
        if (!$customized && $this->noHandles) {
            return 0.0;
        }
        $own = self::modelId($zone['handleModelId'] ?? null);
        if ($own !== null && isset($this->models[$own])) {
            return (float) $this->models[$own];
        }
        return $this->furnitureModel !== null ? (float) ($this->models[$this->furnitureModel] ?? 0.0) : 0.0;
    }

    public function flushPrice(array $zone): float
    {
        if (self::isHidden($zone) || (!self::isCustomized($zone) && $this->noHandles)) {
            return 0.0;
        }
        foreach ([self::modelId($zone['handleModelId'] ?? null), $this->furnitureModel, $this->flush[0] ?? null] as $id) {
            if ($id !== null && in_array($id, $this->flush, true)) {
                return (float) ($this->models[$id] ?? 0.0);
            }
        }
        return 0.0;
    }

    private static function isHidden(array $zone): bool
    {
        return ($zone['handleHidden'] ?? false) === true;
    }

    private static function isCustomized(array $zone): bool
    {
        return ($zone['handleModelId'] ?? null) !== null || in_array($zone['handleOrientation'] ?? null, self::ORIENTATIONS, true);
    }
}

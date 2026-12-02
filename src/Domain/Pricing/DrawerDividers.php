<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

final class DrawerDividers
{
    private const DRAWERS = ['drawer', 'push_drawer'];

    public static function boards(array $zone, array $children): int
    {
        $limits = max(0, count($children) - 1);
        if (($zone['type'] ?? null) !== 'horizontal' || ($zone['keepDividers'] ?? false) === true) {
            return $limits;
        }
        $boards = 0;
        for ($index = 1; $index <= $limits; $index++) {
            $boards += self::isDrawer($children[$index - 1]) && self::isDrawer($children[$index]) ? 0 : 1;
        }
        return $boards;
    }

    private static function isDrawer(mixed $zone): bool
    {
        return is_array($zone) && in_array($zone['content'] ?? null, self::DRAWERS, true);
    }
}

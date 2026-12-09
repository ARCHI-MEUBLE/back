<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Pricing\ColorIds;
use PHPUnit\Framework\TestCase;

final class ColorIdsTest extends TestCase
{
    use PricingFixtures;

    public function testColourIdsToLoadAreReadFromEveryPartOfTheConfiguration(): void
    {
        $zone = self::split('vertical', [
            self::leaf('door', ['zoneColor' => ['colorId' => 7]]),
            self::leaf('drawer', ['zoneColor' => ['colorId' => 'x']]),
            self::leaf('drawer', ['zoneColor' => ['colorId' => -1]]),
        ]);
        $parts = ['useMultiColor' => true, 'componentColors' => ['doors' => ['colorId' => 5], 'back' => ['colorId' => null]]];
        $config = self::config(1000, 800, 500, $zone, ['colorId' => 3, 'selectedColorId' => '3'], $parts);

        self::assertSame([3, 5, 7], ColorIds::inConfiguration($config));
        self::assertSame([], ColorIds::inConfiguration(['styling' => 'x', 'componentColors' => [1, 2]]));
    }

    public function testOnlyPositiveIntegerIdsAreAccepted(): void
    {
        self::assertSame(12, ColorIds::from('12'));
        self::assertSame(12, ColorIds::from(12));
        self::assertNull(ColorIds::from('x'));
        self::assertNull(ColorIds::from(0));
        self::assertNull(ColorIds::from(-1));
        self::assertNull(ColorIds::from(1.5));
    }
}

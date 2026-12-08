<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Email\ConfigurationDetailSections;
use App\Domain\Pricing\FurniturePricingGrid;
use App\Domain\Pricing\WoodBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WoodBaseTest extends TestCase
{
    use PricingFixtures;

    public static function savedHeights(): array
    {
        return [
            'each height offered' => [80, 80],
            'standard height' => [100, 100],
            'taller' => [120, 120],
            'tallest' => [150, 150],
            'json float' => [120.0, 120],
            'numeric text' => ['150', 150],
            'before the height could be chosen' => [null, 100],
            'not offered' => [95, 100],
            'zero' => [0, 100],
            'negative' => [-80, 100],
            'text' => ['grand', 100],
            'list' => [[120], 100],
            'bool' => [true, 100],
        ];
    }

    #[DataProvider('savedHeights')]
    public function testReadsASavedHeightElseTheStandardOne(mixed $saved, int $expected): void
    {
        self::assertSame($expected, WoodBase::height($saved));
    }

    public function testPriceFollowsTheHeightFromTheStandardOne(): void
    {
        $grid = new FurniturePricingGrid();
        // 110 € le mètre de largeur pour 100 mm de haut
        self::assertEqualsWithDelta(110 * 1.5, WoodBase::price($grid, 1500, 100), 0.001);
        self::assertEqualsWithDelta(110 * 1.5 * 0.8, WoodBase::price($grid, 1500, 80), 0.001);
        self::assertEqualsWithDelta(110 * 1.5 * 1.2, WoodBase::price($grid, 1500, 120), 0.001);
        self::assertEqualsWithDelta(110 * 1.5 * 1.5, WoodBase::price($grid, 1500, 150), 0.001);
    }

    public function testEstimateCountsTheChosenHeightOnTheHardwareLineOnly(): void
    {
        $hardware = static fn(array $styling): int => self::line(self::calculator()->estimate(self::config(1500, 800, 500, self::leaf(), ['socle' => 'wood'] + $styling)), 'hardware');
        $total = static fn(array $styling): int => self::calculator()->estimate(self::config(1500, 800, 500, self::leaf(), ['socle' => 'wood'] + $styling))['price'];

        $standard = $hardware([]);
        self::assertSame(165, $standard);
        self::assertSame($standard, $hardware(['socleHeight' => 100]));
        self::assertSame(132, $hardware(['socleHeight' => 80]));
        self::assertSame(198, $hardware(['socleHeight' => 120]));
        self::assertSame(248, $hardware(['socleHeight' => 150]));
        // Hauteur illisible : celle d'avant le choix
        self::assertSame($standard, $hardware(['socleHeight' => 95]));
        self::assertGreaterThan($total(['socleHeight' => 100]), $total(['socleHeight' => 150]));
        self::assertLessThan($total(['socleHeight' => 100]), $total(['socleHeight' => 80]));
    }

    public function testOtherBasesIgnoreTheWoodHeight(): void
    {
        $price = static fn(string $socle, array $extra = []): int => self::calculator()->estimate(self::config(1500, 800, 500, self::leaf(), ['socle' => $socle] + $extra))['price'];

        self::assertSame($price('metal'), $price('metal', ['socleHeight' => 150]));
        self::assertSame($price('none'), $price('none', ['socleHeight' => 150]));
    }

    public function testDetailsEmailGivesTheHeightOfTheWoodBox(): void
    {
        $html = static fn(array $styling): string => ConfigurationDetailSections::materialsAndDoors($styling, []);

        self::assertStringContainsString('Socle bois, 120 mm de haut', $html(['socle' => 'wood', 'socleHeight' => 120]));
        self::assertStringContainsString('Socle bois, 100 mm de haut', $html(['socle' => 'wood']));
        self::assertStringNotContainsString('mm de haut', $html(['socle' => 'metal', 'socleHeight' => 150]));
        self::assertStringNotContainsString('mm de haut', $html(['socle' => 'none']));
    }
}

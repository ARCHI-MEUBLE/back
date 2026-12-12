<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Pricing\FurniturePriceCalculator;
use App\Domain\Pricing\FurniturePricingGrid;
use App\Domain\Pricing\PricingConfigRules;
use App\Domain\Pricing\Worktop;
use App\Lib\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

final class WorktopPricingTest extends TestCase
{
    use PricingFixtures;

    public function testWorktopIsPricedLikeAPanelOfTheWholeTop(): void
    {
        $calculator = new FurniturePriceCalculator();
        $plain = $calculator->estimate(self::config(1000, 800, 500, self::leaf()));
        $worktop = $calculator->estimate(self::config(1000, 800, 500, self::leaf(), [], ['features' => ['worktop' => true]]));

        self::assertEqualsWithDelta(0.5 * 95, self::line($worktop, 'panels') - self::line($plain, 'panels'), 1);
        self::assertSame(self::line($plain, 'fronts'), self::line($worktop, 'fronts'));
        self::assertSame(self::line($plain, 'hardware'), self::line($worktop, 'hardware'));
        self::assertGreaterThan($plain['price'], $worktop['price']);
    }

    public function testWorktopTakesItsOwnColourMaterialElseTheStructure(): void
    {
        $extra = static fn(array $more): int => self::line(self::calculator()->estimate(self::config(1000, 800, 500, self::leaf(), ['colorId' => 1], ['features' => ['worktop' => true]] + $more)), 'panels')
            - self::line(self::calculator()->estimate(self::config(1000, 800, 500, self::leaf(), ['colorId' => 1], $more)), 'panels');

        self::assertEqualsWithDelta(0.5 * 75, $extra([]), 1);
        self::assertEqualsWithDelta(0.5 * 125, $extra(['componentColors' => ['worktop' => ['colorId' => 3, 'hex' => '#8B5A2B']]]), 1);
        self::assertEqualsWithDelta(0.5 * 125, $extra(['useMultiColor' => true, 'componentColors' => ['worktop' => ['colorId' => 3]]]), 1);
    }

    public function testAdminSupplementIsAddedOnlyWithAWorktop(): void
    {
        $calculator = self::calculator([self::grid('worktop', 'fixed', 'supplement', 80)]);
        $panels = static fn(bool $worktop): int => self::line($calculator->estimate(self::config(1000, 800, 500, self::leaf(), ['colorId' => 1], ['features' => ['worktop' => $worktop]])), 'panels');

        self::assertEqualsWithDelta(0.5 * 75 + 80, $panels(true) - $panels(false), 1);
    }

    public function testDefaultColourIsReadFromTheGrid(): void
    {
        self::assertSame(['default_color_id' => null], Worktop::settings(new FurniturePricingGrid()));
        self::assertSame(['default_color_id' => 12], Worktop::settings(FurniturePricingGrid::fromConfigRows([self::grid('worktop', 'default', 'color_id', 12)])));
    }

    public function testDefaultColourMustBeAColourId(): void
    {
        $row = ['category' => 'worktop', 'item_type' => 'default', 'param_name' => 'color_id', 'unit' => 'color'];
        self::assertSame(12.0, PricingConfigRules::value($row, 12));
        self::assertSame(0.0, PricingConfigRules::value($row, '0'));

        $this->expectException(ValidationException::class);
        PricingConfigRules::value($row, 1.5);
    }

    public function testOnlyAChosenWorktopCounts(): void
    {
        self::assertTrue(Worktop::chosen(['worktop' => true]));
        self::assertFalse(Worktop::chosen(['worktop' => false]));
        self::assertFalse(Worktop::chosen(['worktop' => 'true']));
        self::assertFalse(Worktop::chosen([]));
    }
}

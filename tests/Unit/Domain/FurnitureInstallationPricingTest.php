<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Pricing\FurniturePriceCalculator;
use PHPUnit\Framework\TestCase;

final class FurnitureInstallationPricingTest extends TestCase
{
    use PricingFixtures;

    private const CHOSEN = ['features' => ['installation' => true]];

    public function testInstallationIsQuotedAlwaysButChargedOnlyWhenChosen(): void
    {
        $calculator = new FurniturePriceCalculator();
        $without = $calculator->estimate(self::config(1700, 600, 450, self::leaf('door')));
        $with = $calculator->estimate(self::config(1700, 600, 450, self::leaf('door'), [], self::CHOSEN));

        self::assertSame(100, $without['installation']);
        self::assertSame(100, $with['installation']);
        self::assertSame(['workshop', 'panels', 'fronts', 'hardware'], array_column($without['lines'], 'key'));
        self::assertSame(['workshop', 'panels', 'fronts', 'hardware', 'installation'], array_column($with['lines'], 'key'));
        self::assertSame(100, self::line($with, 'installation'));
        self::assertSame($without['price'] + 100, $with['price']);
        self::assertSame($without['delivery'], $with['delivery']);
        self::assertEqualsWithDelta($with['price'], array_sum(array_column($with['lines'], 'amount')), 10);
    }

    public function testInstallationIsAPercentageOfTheFurniturePriceSetInTheGrid(): void
    {
        $default = (new FurniturePriceCalculator())->estimate(self::config(2600, 2200, 600, self::leaf(), [], self::CHOSEN));
        self::assertSame(140, $default['installation']);
        self::assertSame(1560, $default['price']);

        $quarter = FurniturePriceCalculator::fromConfigRows([self::grid('installation', 'furniture', 'percent', 25)]);
        self::assertSame(210, self::line($quarter->estimate(self::config(1700, 600, 450, self::leaf(), [], self::CHOSEN)), 'installation'));

        $free = FurniturePriceCalculator::fromConfigRows([self::grid('installation', 'furniture', 'percent', 0)]);
        $estimate = $free->estimate(self::config(1700, 600, 450, self::leaf(), [], self::CHOSEN));
        self::assertSame(0, $estimate['installation']);
        self::assertNotContains('installation', array_column($estimate['lines'], 'key'));
    }

    public function testOnlyAnExplicitChoiceAddsTheInstallation(): void
    {
        foreach ([false, 'true', 1, null] as $value) {
            $estimate = (new FurniturePriceCalculator())->estimate(self::config(1000, 800, 400, self::leaf(), [], ['features' => ['installation' => $value]]));
            self::assertNotContains('installation', array_column($estimate['lines'], 'key'));
        }
    }

    public function testTheInstallationWidensTheRangeLikeTheOtherLines(): void
    {
        $calculator = new FurniturePriceCalculator();
        $without = $calculator->estimate(self::config(2600, 2200, 600, self::leaf()));
        $with = $calculator->estimate(self::config(2600, 2200, 600, self::leaf(), [], self::CHOSEN));

        self::assertGreaterThanOrEqual($without['sigma'], $with['sigma']);
        self::assertGreaterThanOrEqual($with['price'], $with['high']);
        self::assertLessThanOrEqual($with['price'], $with['low']);
    }
}

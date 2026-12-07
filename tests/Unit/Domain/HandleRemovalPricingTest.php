<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Pricing\FurniturePricingGrid;
use PHPUnit\Framework\TestCase;

final class HandleRemovalPricingTest extends TestCase
{
    use PricingFixtures;

    private const MODELS = [
        ['id' => 7, 'price_per_unit' => '40.00', 'shape' => 'bar'],
        ['id' => 8, 'price_per_unit' => '12.50', 'shape' => 'cup'],
    ];

    public function testAFrontWhoseHandleWasRemovedPaysNoHandle(): void
    {
        self::assertSame(0, self::hardware(self::leaf('door', ['handleHidden' => true]), ['modelId' => 7]));
        self::assertSame(0, self::hardware(self::leaf('drawer', ['handleHidden' => true, 'handleModelId' => 8]), ['modelId' => 7]));
        self::assertSame(40, self::hardware(self::leaf('door', ['handleHidden' => false]), ['modelId' => 7]));
    }

    public function testFurnitureWithoutHandlesOnlyPaysForFrontsWithTheirOwnChoice(): void
    {
        $zone = self::split('vertical', [self::leaf('door'), self::leaf('drawer'), self::leaf('drawer', ['handleModelId' => 8])]);

        self::assertSame(13, self::hardware($zone, ['modelId' => 7, 'noHandles' => true]));
        self::assertSame(93, self::hardware($zone, ['modelId' => 7, 'noHandles' => false]));
        self::assertSame(93, self::hardware($zone, ['modelId' => 7, 'noHandles' => 'true']));
    }

    public function testALegacyHandleKeepsItsPriceInFurnitureWithoutHandles(): void
    {
        $knob = (int) (new FurniturePricingGrid())->get('handles', 'knob', 'price_per_unit');

        self::assertSame($knob, self::hardware(self::leaf('door', ['handleType' => 'knob']), ['modelId' => 7, 'noHandles' => true]));
    }

    public function testASlidingDoorWithoutHandlesOnlyPaysForItsRails(): void
    {
        $rails = self::hardware(self::leaf('sliding_door'), null, 2000);

        self::assertSame($rails + 25, self::hardware(self::leaf('sliding_door'), ['modelId' => 7], 2000));
        self::assertSame($rails, self::hardware(self::leaf('sliding_door'), ['modelId' => 7, 'noHandles' => true], 2000));
        self::assertSame($rails, self::hardware(self::leaf('sliding_door', ['handleHidden' => true]), ['modelId' => 7], 2000));
        self::assertSame($rails + 25, self::hardware(self::leaf('sliding_door', ['handleModelId' => 8]), ['modelId' => 7, 'noHandles' => true], 2000));
    }

    private static function hardware(array $zone, ?array $handles, int $height = 800): int
    {
        $models = $handles === null ? [] : self::MODELS;
        $extra = $handles === null ? [] : ['handles' => $handles];
        return self::line(self::calculator([], $models)->estimate(self::config(1500, $height, 600, $zone, [], $extra)), 'hardware');
    }
}

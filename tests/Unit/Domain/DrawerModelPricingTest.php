<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Pricing\DrawerModels;
use App\Domain\Pricing\FurniturePriceCalculator;
use PHPUnit\Framework\TestCase;

final class DrawerModelPricingTest extends TestCase
{
    public function testEachReferenceAndDepthReadsItsOwnGridCell(): void
    {
        // depth 519 -> usable depth 500mm, which every reference's depth list already contains exactly
        // (N/M/K/E_TUBE/E_BOXCAP/E_BOXCOVER all have a 500mm slide) : the box price for each model should
        // follow its own 'drawers.<model>.depth_500' cell, independently of the others.
        $priceFor = static fn(string $model, array $gridRows): int => self::fronts(self::config(519, self::leaf('drawer', ['drawerModelId' => $model])), $gridRows);

        $baseM = $priceFor('M', []);
        $baseN = $priceFor('N', []);

        self::assertSame($baseM + 50, $priceFor('M', [self::grid('drawers', 'm', 'depth_500', 160)]));
        // Overriding M's cell must not leak into N's, which keeps its own default
        self::assertSame($baseN, $priceFor('N', [self::grid('drawers', 'm', 'depth_500', 999)]));
        self::assertSame($baseN + 20, $priceFor('N', [self::grid('drawers', 'n', 'depth_500', 130)]));
    }

    public function testUnknownOrMissingModelDefaultsToM(): void
    {
        $withoutModel = self::fronts(self::config(519, self::leaf('drawer')));
        $withM = self::fronts(self::config(519, self::leaf('drawer', ['drawerModelId' => 'M'])));
        $withUnknown = self::fronts(self::config(519, self::leaf('drawer', ['drawerModelId' => 'NOT_A_MODEL'])));

        self::assertSame($withM, $withoutModel);
        self::assertSame($withM, $withUnknown);
    }

    public function testFurnitureDepthSelectsTheLargestSlideThatFits(): void
    {
        // depth 569 -> usable depth 550mm exactly: M's largest fitting slide is 550mm
        $at550 = self::fronts(self::config(569, self::leaf('drawer', ['drawerModelId' => 'M'])), [self::grid('drawers', 'm', 'depth_550', 200), self::grid('drawers', 'm', 'depth_500', 300)]);
        // depth 568 -> usable depth 549mm: 550mm no longer fits, falls back to 500mm
        $at549 = self::fronts(self::config(568, self::leaf('drawer', ['drawerModelId' => 'M'])), [self::grid('drawers', 'm', 'depth_550', 200), self::grid('drawers', 'm', 'depth_500', 300)]);

        self::assertSame($at550 + 100, $at549);
    }

    public function testFlushMountingReducesTheUsableDepthFurther(): void
    {
        $grid = [self::grid('drawers', 'm', 'depth_550', 200), self::grid('drawers', 'm', 'depth_500', 300)];
        // depth 569 -> usable depth 550mm when applied in front, but 523mm once recessed 27mm further: drops
        // from the 550mm slide to the 500mm one
        $applique = self::fronts(self::config(569, self::leaf('drawer', ['drawerModelId' => 'M']), 'applique'), $grid);
        $encastre = self::fronts(self::config(569, self::leaf('drawer', ['drawerModelId' => 'M']), 'encastre'), $grid);

        self::assertSame($applique + 100, $encastre);
    }

    public function testTooShallowForAnyStandardSlideFallsBackToTheShortestOne(): void
    {
        // The configurator limits furniture depth to 200mm minimum (usable depth 181mm) : N's shortest slide
        // (400mm) does not fit, so it must still be priced at N's depth_400 cell rather than free (0).
        $base = self::fronts(self::config(200, self::leaf('drawer', ['drawerModelId' => 'N'])));
        $overridden = self::fronts(self::config(200, self::leaf('drawer', ['drawerModelId' => 'N'])), [self::grid('drawers', 'n', 'depth_400', 999)]);

        self::assertGreaterThan(0, $base);
        self::assertSame($base + (999 - 110), $overridden);
    }

    public function testUsableDepthMmMatchesTheFrontFormula(): void
    {
        self::assertSame(500.0, DrawerModels::usableDepthMm(519.0, false));
        self::assertSame(473.0, DrawerModels::usableDepthMm(519.0, true));
    }

    public function testResolveDepthMmPicksTheLargestFittingSlide(): void
    {
        self::assertSame(500.0, DrawerModels::resolveDepthMm('M', 500.0));
        self::assertSame(500.0, DrawerModels::resolveDepthMm('M', 549.0));
        self::assertSame(181.0, DrawerModels::resolveDepthMm('N', 181.0));
    }

    public function testPriceDepthMmFallsBackToTheShortestKnownSlide(): void
    {
        self::assertSame(500, DrawerModels::priceDepthMm('M', 500.0));
        self::assertSame(400, DrawerModels::priceDepthMm('N', 181.0));
    }

    private static function fronts(array $config, array $gridRows = []): int
    {
        return self::line(FurniturePriceCalculator::fromConfigRows($gridRows)->estimate($config), 'fronts');
    }

    private static function line(array $estimate, string $key): int
    {
        foreach ($estimate['lines'] as $line) {
            if ($line['key'] === $key) {
                return $line['amount'];
            }
        }
        self::fail('Missing line ' . $key);
    }

    private static function grid(string $category, string $item, string $name, float $value): array
    {
        return ['category' => $category, 'item_type' => $item, 'param_name' => $name, 'param_value' => (string) $value];
    }

    private static function config(int $depth, array $zone, string $mountingStyle = 'applique'): array
    {
        return [
            'dimensions' => ['width' => 1500, 'height' => 800, 'depth' => $depth],
            'styling' => ['materialKey' => 'mdf_melamine', 'socle' => 'none'],
            'features' => ['doorType' => 'none', 'mountingStyle' => $mountingStyle],
            'advancedZones' => $zone,
        ];
    }

    private static function leaf(?string $content = null, array $extra = []): array
    {
        return ['id' => 'z', 'type' => 'leaf', 'content' => $content ?? 'empty'] + $extra;
    }
}

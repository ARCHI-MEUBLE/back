<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;

final class DrawerDividerPricingTest extends TestCase
{
    use PricingFixtures;

    public function testAStackOfDrawersHasNoBoardBetweenThem(): void
    {
        $stack = $this->panels(self::split('horizontal', [self::leaf('drawer'), self::leaf('push_drawer'), self::leaf('drawer')]));

        self::assertSame($this->panels(self::leaf()), $stack);
    }

    public function testTheCustomerCanKeepTheBoardsBetweenDrawers(): void
    {
        $kept = $this->panels(self::split('horizontal', [self::leaf('drawer'), self::leaf('drawer'), self::leaf('drawer')], ['keepDividers' => true]));

        self::assertSame($this->panels(self::split('horizontal', [self::leaf(), self::leaf(), self::leaf()])), $kept);
        self::assertGreaterThan($this->panels(self::leaf()), $kept);
    }

    public function testAMixedStackOnlyKeepsTheBoardsNextToAnotherCompartment(): void
    {
        $mixed = $this->panels(self::split('horizontal', [
            self::leaf('drawer'), self::leaf('drawer'), self::leaf(), self::leaf('drawer'), self::leaf('drawer'),
        ]));

        self::assertSame($this->panels(self::split('horizontal', [self::leaf(), self::leaf(), self::leaf()])), $mixed);
    }

    public function testColumnsOfDrawersKeepTheirPartitions(): void
    {
        $columns = $this->panels(self::split('vertical', [self::leaf('drawer'), self::leaf('drawer')]));

        self::assertGreaterThan($this->panels(self::leaf()), $columns);
    }

    private function panels(array $zone): int
    {
        return self::line(self::calculator()->estimate(self::config(1200, 900, 500, $zone)), 'panels');
    }
}

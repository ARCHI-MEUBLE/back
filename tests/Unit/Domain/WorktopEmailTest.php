<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Email\ConfigurationDetailSections;
use PHPUnit\Framework\TestCase;

final class WorktopEmailTest extends TestCase
{
    public function testDetailsSayWhetherTheFurnitureHasAWorktop(): void
    {
        $with = ConfigurationDetailSections::materialsAndDoors(['socle' => 'wood'], ['worktop' => true]);
        $without = ConfigurationDetailSections::materialsAndDoors(['socle' => 'wood'], []);

        self::assertStringContainsString('Plateau de meuble', $with);
        self::assertStringContainsString('Oui, posé sur le dessus', $with);
        self::assertStringContainsString('Sans plateau', $without);
        self::assertStringContainsString('Socle bois', $with);
    }

    public function testDoorsKeepTheirOwnSection(): void
    {
        $html = ConfigurationDetailSections::materialsAndDoors([], ['doorType' => 'single', 'doorSide' => 'right', 'worktop' => true]);

        self::assertStringContainsString('Système d\'ouverture', $html);
        self::assertStringContainsString('Porte simple', $html);
        self::assertStringContainsString('Droite', $html);
        self::assertStringNotContainsString('Système d\'ouverture', ConfigurationDetailSections::materialsAndDoors([], ['doorType' => 'none']));
    }

    public function testMultiColourDetailsNameTheWorktop(): void
    {
        self::assertStringContainsString('Plateau', ConfigurationDetailSections::multiColor(['worktop' => ['hex' => '#8B5A2B']]));
    }
}

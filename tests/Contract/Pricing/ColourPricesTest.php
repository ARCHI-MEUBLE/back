<?php

declare(strict_types=1);

namespace Tests\Contract\Pricing;

use Tests\Support\ContractTestCase;

final class ColourPricesTest extends ContractTestCase
{
    use ColourFixtures;

    private const MATERIALS = '/backend/api/admin/material-prices.php';

    public function testEachColourCanHaveItsOwnPricePerSquareMetre(): void
    {
        $admin = $this->admin();
        $type = $admin->get(self::SAMPLES)->data()['data'][0];
        $dearColour = $type['colors'][0]['id'];
        $sameWoodColour = $this->createColour($type['id'], '#123456');

        try {
            $materialPrice = $this->estimate($dearColour);
            self::assertSame($materialPrice, $this->estimate($sameWoodColour));

            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $dearColour, 'furniture_price_per_m2' => 900]);
            self::assertGreaterThan($materialPrice, $this->estimate($dearColour));
            self::assertSame($materialPrice, $this->estimate($sameWoodColour));

            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $dearColour, 'furniture_price_per_m2' => null]);
            self::assertSame($materialPrice, $this->estimate($dearColour));
        } finally {
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $dearColour, 'furniture_price_per_m2' => null]);
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $sameWoodColour]);
        }
    }

    public function testAMaterialPriceChangeReachesOnlyTheColoursWithoutTheirOwnPrice(): void
    {
        $admin = $this->admin();
        $type = $admin->get(self::SAMPLES)->data()['data'][0];
        $ownPriceColour = $type['colors'][0]['id'];
        $plainColour = $this->createColour($type['id'], '#654321');
        $material = null;
        foreach ($admin->get(self::MATERIALS)->data()['data']['materials'] as $row) {
            if (strtolower($row['material']) === strtolower(trim($type['material']))) {
                $material = $row;
            }
        }
        self::assertNotNull($material, 'Material ' . $type['material'] . ' missing from the material prices');
        self::assertNotNull($material['price_per_m2'], 'Material ' . $type['material'] . ' has no price to restore');

        $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $ownPriceColour, 'furniture_price_per_m2' => 300]);
        try {
            $ownPrice = $this->estimate($ownPriceColour);
            $plainBefore = $this->estimate($plainColour);
            $admin->post(self::MATERIALS, ['action' => 'set', 'material' => $material['material'], 'price_per_m2' => 1500]);
            self::assertGreaterThan($plainBefore, $this->estimate($plainColour));
            self::assertSame($ownPrice, $this->estimate($ownPriceColour));
        } finally {
            $admin->post(self::MATERIALS, ['action' => 'set', 'material' => $material['material'], 'price_per_m2' => (float) $material['price_per_m2']]);
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $ownPriceColour, 'furniture_price_per_m2' => null]);
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $plainColour]);
        }
    }

    public function testASingleColourAvailableForBacksCanBeTheDefaultBack(): void
    {
        $admin = $this->admin();
        $type = $admin->get(self::SAMPLES)->data()['data'][0];
        $first = $this->createColour($type['id'], '#111111');
        $second = $this->createColour($type['id'], '#222222');
        $flags = function (int $id) use ($admin): array {
            foreach ($admin->get(self::SAMPLES)->data()['data'] as $t) {
                foreach ($t['colors'] as $c) {
                    if ($c['id'] === $id) {
                        return [$c['back_allowed'], $c['back_default']];
                    }
                }
            }
            return [];
        };

        try {
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $first, 'back_default' => true]);
            self::assertSame([true, true], $flags($first));

            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $second, 'back_default' => true]);
            self::assertSame([true, false], $flags($first));
            self::assertSame([true, true], $flags($second));

            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $second, 'back_allowed' => false]);
            self::assertSame([false, false], $flags($second));

            $refused = $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $second, 'back_default' => true]);
            self::assertSame(400, $refused->status, $refused->body);
            self::assertSame([false, false], $flags($second));
        } finally {
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $first]);
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $second]);
        }
    }

    private function estimate(int $colorId): int
    {
        return $this->client()->post('/backend/api/pricing/estimate.php', ['config_data' => [
            'dimensions' => ['width' => 1000, 'height' => 800, 'depth' => 400],
            'styling' => ['colorId' => $colorId],
            'features' => ['doorType' => 'none'],
        ]])->data()['data']['price'];
    }
}

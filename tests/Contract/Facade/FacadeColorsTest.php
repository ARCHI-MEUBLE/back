<?php

declare(strict_types=1);

namespace Tests\Contract\Facade;

use Tests\Support\ContractTestCase;
use Tests\Support\DatabaseUrl;

final class FacadeColorsTest extends ContractTestCase
{
    private const SAMPLES = '/backend/api/admin/samples.php';
    private const MATERIALS = '/backend/api/admin/material-prices.php';
    private const COLORS = '/backend/api/facade-colors.php';
    private const CART = '/backend/api/cart/facades.php';

    public function testFacadesOfferTheSampleColoursWithTheirMaterial(): void
    {
        $type = $this->admin()->get(self::SAMPLES)->data()['data'][0];
        $colour = $this->facadeColour((int) $type['colors'][0]['id']);
        self::assertSame($type['colors'][0]['name'], $colour['name']);
        self::assertSame(trim($type['material']), $colour['material']);
        self::assertGreaterThan(0, $colour['price_per_m2']);
    }

    public function testAFacadeCostsTheFurniturePriceOfItsColour(): void
    {
        $admin = $this->admin();
        $colourId = (int) $admin->get(self::SAMPLES)->data()['data'][0]['colors'][0]['id'];
        $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $colourId, 'furniture_price_per_m2' => 400]);
        try {
            $colour = $this->facadeColour($colourId);
            self::assertEquals(400, $colour['base_price_per_m2']);
            self::assertEqualsWithDelta(400 * $this->facadeFactor(), $colour['price_per_m2'], 0.001);
            self::assertSame('color', $colour['price_source']);
            $item = $this->addToCart($colourId);
            self::assertEqualsWithDelta(0.6 * 0.8 * 400 * $this->facadeFactor(), (float) $item['unit_price'], 0.01);
            self::assertSame($colourId, $item['config']['material']['sample_color_id']);
            self::assertNotSame('Nom choisi par le navigateur', $item['config']['material']['name']);
        } finally {
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $colourId, 'furniture_price_per_m2' => null]);
            $this->customer()->delete(self::CART);
        }
    }

    public function testAColourWithoutItsOwnPriceFollowsItsMaterialPrice(): void
    {
        $admin = $this->admin();
        $type = $admin->get(self::SAMPLES)->data()['data'][0];
        $colourId = (int) $type['colors'][0]['id'];
        $previous = null;
        foreach ($admin->get(self::MATERIALS)->data()['data']['materials'] as $row) {
            if (strtolower($row['material']) === strtolower(trim($type['material']))) {
                $previous = $row['price_per_m2'];
            }
        }
        self::assertNotNull($previous, 'Material ' . $type['material'] . ' has no price to restore');
        $admin->post(self::MATERIALS, ['action' => 'set', 'material' => trim($type['material']), 'price_per_m2' => 250]);
        try {
            $colour = $this->facadeColour($colourId);
            self::assertEquals(250, $colour['base_price_per_m2']);
            self::assertSame('material', $colour['price_source']);
            self::assertEqualsWithDelta(0.6 * 0.8 * 250 * $this->facadeFactor(), (float) $this->addToCart($colourId)['unit_price'], 0.01);
        } finally {
            $admin->post(self::MATERIALS, ['action' => 'set', 'material' => trim($type['material']), 'price_per_m2' => (float) $previous]);
            $this->customer()->delete(self::CART);
        }
    }

    public function testAnUnknownColourIsRefused(): void
    {
        $response = $this->customer()->post(self::CART, ['config' => $this->config(999999), 'quantity' => 1]);
        self::assertSame(400, $response->status, $response->body);
        self::assertStringContainsString('Couleur de façade invalide', $response->body);
    }

    private function facadeFactor(): float
    {
        $statement = DatabaseUrl::connect(DatabaseUrl::fromEnv())
            ->query("SELECT param_value FROM pricing_config WHERE category = 'fronts' AND item_type = 'facade' AND param_name = 'material_factor'");
        $factor = $statement === false ? false : $statement->fetchColumn();
        self::assertNotFalse($factor, 'Facade material factor missing from the pricing grid');
        return (float) $factor;
    }

    private function facadeColour(int $colourId): array
    {
        foreach ($this->client()->get(self::COLORS)->data()['data'] as $colour) {
            if ($colour['sample_color_id'] === $colourId) {
                return $colour;
            }
        }
        self::fail('Colour ' . $colourId . ' missing from the facade colours');
    }

    private function addToCart(int $colourId): array
    {
        $customer = $this->customer();
        $customer->delete(self::CART);
        $added = $customer->post(self::CART, ['config' => $this->config($colourId), 'quantity' => 1]);
        self::assertSame(201, $added->status, $added->body);
        return $customer->get(self::CART)->data()['items'][0];
    }

    private function config(int $colourId): array
    {
        return [
            'width' => 600,
            'height' => 800,
            'material' => ['id' => 1, 'sample_color_id' => $colourId, 'name' => 'Nom choisi par le navigateur', 'price_per_m2' => 1],
            'hinges' => ['type' => 'no-hole-no-hinge', 'count' => 0, 'direction' => 'right'],
            'drillings' => [],
        ];
    }
}

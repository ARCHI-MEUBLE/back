<?php

declare(strict_types=1);

namespace Tests\Contract\Pricing;

use Tests\Support\ContractTestCase;

final class ColourPricesTest extends ContractTestCase
{
    private const SAMPLES = '/backend/api/admin/samples.php';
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

    public function testAColourUntickedForBacksIsRefusedAsTheBackOfAFurniture(): void
    {
        $admin = $this->admin();
        $type = $admin->get(self::SAMPLES)->data()['data'][0];
        $otherColour = $type['colors'][0]['id'];
        $colour = $this->createColour($type['id'], '#abcdef');

        try {
            $listed = static function (array $types) use ($colour): ?array {
                foreach ($types as $t) {
                    foreach ($t['colors'] as $c) {
                        if ($c['id'] === $colour) {
                            return $c;
                        }
                    }
                }
                return null;
            };
            self::assertTrue($listed($admin->get(self::SAMPLES)->data()['data'])['back_allowed'] ?? null);
            self::assertTrue($this->estimateResponse(['colorId' => $colour])['success'] ?? null);

            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $colour, 'back_allowed' => false]);
            self::assertFalse($listed($admin->get(self::SAMPLES)->data()['data'])['back_allowed'] ?? null);

            $refused = $this->estimateResponse(['colorId' => $colour]);
            self::assertFalse($refused['success'] ?? null);
            self::assertStringContainsString('fond', (string) ($refused['error'] ?? ''));

            // La même couleur reste possible pour le reste du meuble, avec un fond d'une autre couleur
            $withOtherBack = $this->estimateResponse(['colorId' => $colour], [
                'useMultiColor' => true,
                'componentColors' => ['back' => ['colorId' => $otherColour, 'hex' => null]],
            ]);
            self::assertTrue($withOtherBack['success'] ?? null, (string) json_encode($withOtherBack));

            // Une autre mise à jour de la couleur ne coche pas la case à nouveau
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $colour, 'unit_price' => 2]);
            self::assertFalse($listed($admin->get(self::SAMPLES)->data()['data'])['back_allowed'] ?? null);
        } finally {
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $colour]);
        }
    }

    public function testAColourCreatedWithoutAChoiceIsNotAllowedAsABack(): void
    {
        $admin = $this->admin();
        $type = $admin->get(self::SAMPLES)->data()['data'][0];
        $created = $admin->post(self::SAMPLES, ['action' => 'create_color', 'type_id' => $type['id'], 'name' => 'Sans choix', 'hex' => '#010203']);
        $id = (int) ($created->data()['id'] ?? 0);
        self::assertGreaterThan(0, $id, $created->body);

        try {
            $found = null;
            foreach ($admin->get(self::SAMPLES)->data()['data'] as $t) {
                foreach ($t['colors'] as $c) {
                    $found = $c['id'] === $id ? $c : $found;
                }
            }
            self::assertFalse($found['back_allowed'] ?? null);
            self::assertFalse($this->estimateResponse(['colorId' => $id])['success'] ?? null);
        } finally {
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $id]);
        }
    }

    public function testTheBackRuleIsOffWhileNoColourIsTickedAsAvailableForBacks(): void
    {
        $admin = $this->admin();
        $before = [];
        foreach ($admin->get(self::SAMPLES)->data()['data'] as $type) {
            foreach ($type['colors'] as $c) {
                $before[$c['id']] = $c['back_allowed'];
            }
        }
        self::assertNotSame([], $before);
        $first = array_key_first($before);

        try {
            foreach (array_keys($before) as $id) {
                $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $id, 'back_allowed' => false]);
            }
            // Aucune couleur cochée : le fond reste possible dans n'importe quelle couleur
            self::assertTrue($this->estimateResponse(['colorId' => $first])['success'] ?? null);

            // Dès qu'une autre couleur est cochée, la règle s'applique de nouveau aux couleurs décochées
            $other = array_keys($before)[1] ?? null;
            if ($other !== null) {
                $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $other, 'back_allowed' => true]);
                self::assertFalse($this->estimateResponse(['colorId' => $first])['success'] ?? null);
                self::assertTrue($this->estimateResponse(['colorId' => $other])['success'] ?? null);
            }
        } finally {
            foreach ($before as $id => $allowed) {
                $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $id, 'back_allowed' => $allowed]);
            }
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

            // Une seule couleur à la fois : la nouvelle remplace l'ancienne
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $second, 'back_default' => true]);
            self::assertSame([true, false], $flags($first));
            self::assertSame([true, true], $flags($second));

            // Décocher « Disponible en fond » retire aussi le fond par défaut
            $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $second, 'back_allowed' => false]);
            self::assertSame([false, false], $flags($second));

            // Une couleur qui n'existe pas en fond ne peut pas être le fond par défaut
            $refused = $admin->post(self::SAMPLES, ['action' => 'update_color', 'id' => $second, 'back_default' => true]);
            self::assertSame(400, $refused->status, $refused->body);
            self::assertSame([false, false], $flags($second));
        } finally {
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $first]);
            $admin->post(self::SAMPLES, ['action' => 'delete_color', 'id' => $second]);
        }
    }

    private function estimateResponse(array $styling, array $extra = []): array
    {
        return $this->client()->post('/backend/api/pricing/estimate.php', ['config_data' => [
            'dimensions' => ['width' => 1000, 'height' => 800, 'depth' => 400],
            'styling' => $styling,
            'features' => ['doorType' => 'none'],
        ] + $extra])->data();
    }

    private function createColour(int $typeId, string $hex): int
    {
        $created = $this->admin()->post(self::SAMPLES, ['action' => 'create_color', 'type_id' => $typeId, 'name' => 'Teinte ' . $hex, 'hex' => $hex, 'back_allowed' => true]);
        $id = (int) ($created->data()['id'] ?? 0);
        self::assertGreaterThan(0, $id, $created->body);
        return $id;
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

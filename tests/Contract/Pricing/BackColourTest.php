<?php

declare(strict_types=1);

namespace Tests\Contract\Pricing;

use Tests\Support\ContractTestCase;

final class BackColourTest extends ContractTestCase
{
    use ColourFixtures;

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

            $withOtherBack = $this->estimateResponse(['colorId' => $colour], [
                'useMultiColor' => true,
                'componentColors' => ['back' => ['colorId' => $otherColour, 'hex' => null]],
            ]);
            self::assertTrue($withOtherBack['success'] ?? null, (string) json_encode($withOtherBack));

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
            self::assertTrue($this->estimateResponse(['colorId' => $first])['success'] ?? null);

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
}

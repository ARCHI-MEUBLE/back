<?php

declare(strict_types=1);

namespace Tests\Contract\Pricing;

trait ColourFixtures
{
    private const SAMPLES = '/backend/api/admin/samples.php';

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
}

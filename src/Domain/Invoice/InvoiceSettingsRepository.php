<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use App\Db\Connection;
use App\Lib\Json;

final class InvoiceSettingsRepository
{
    public function __construct(private readonly Connection $db) {}

    public function get(): array
    {
        $stored = $this->db->scalar('SELECT data FROM invoice_settings WHERE id = 1');
        $data = is_string($stored) ? json_decode($stored, true) : null;
        return InvoiceSettings::normalize(is_array($data) ? $data : []);
    }

    public function save(array $input): array
    {
        $settings = InvoiceSettings::normalize($input);
        $this->db->execute(
            'INSERT INTO invoice_settings (id, data, updated_at) VALUES (1, CAST(? AS JSONB), CURRENT_TIMESTAMP)
             ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, updated_at = CURRENT_TIMESTAMP',
            [Json::encode($settings)],
        );
        return $settings;
    }
}

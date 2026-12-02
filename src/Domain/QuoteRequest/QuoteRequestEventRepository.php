<?php

declare(strict_types=1);

namespace App\Domain\QuoteRequest;

use App\Db\Connection;

final class QuoteRequestEventRepository
{
    public function __construct(private readonly Connection $db) {}

    public function add(int $requestId, string $kind, string $actor, string $body = '', ?int $quoteId = null): void
    {
        $this->db->execute(
            'INSERT INTO quote_request_events (request_id, quote_id, kind, actor, body) VALUES (?, ?, ?, ?, ?)',
            [$requestId, $quoteId, $kind, $actor, $body],
        );
        $this->db->execute('UPDATE quote_requests SET updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$requestId]);
    }

    public function forRequest(int $requestId): array
    {
        return $this->db->query(
            'SELECT e.id, e.kind, e.actor, e.body, e.created_at, q.number AS quote_number
             FROM quote_request_events e LEFT JOIN quotes q ON q.id = e.quote_id
             WHERE e.request_id = ? ORDER BY e.created_at, e.id',
            [$requestId],
        );
    }
}

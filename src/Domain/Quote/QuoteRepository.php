<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Db\Connection;
use App\Lib\Json;

final class QuoteRepository
{
    public const SERIES = 'DEV';

    private const COLUMNS = 'id, number, request_id, version, token, status, share_code, configurator_id, furniture_name, designation, price,
        shipping_amount, total_ttc, deposit_percentage, lead_time, valid_until, message, created_by, sent_at, viewed_at, decided_at,
        decision_name, decline_reason, order_id';

    public function __construct(private readonly Connection $db) {}

    public function connection(): Connection
    {
        return $this->db;
    }

    public function nextSequence(int $year): int
    {
        return (int) $this->db->scalar(
            'INSERT INTO invoice_counters (series, year, last_number) VALUES (?, ?, 1)
             ON CONFLICT (series, year) DO UPDATE SET last_number = invoice_counters.last_number + 1
             RETURNING last_number',
            [self::SERIES, $year],
        );
    }

    public function nextVersion(int $requestId): int
    {
        return (int) $this->db->scalar('SELECT COALESCE(MAX(version), 0) + 1 FROM quotes WHERE request_id = ?', [$requestId]);
    }

    public function insert(array $quote): int
    {
        $columns = ['number', 'series', 'year', 'sequence', 'request_id', 'version', 'token', 'share_code', 'configurator_id', 'furniture_name', 'designation',
            'price', 'shipping_amount', 'total_ttc', 'deposit_percentage', 'lead_time', 'valid_until', 'message', 'created_by', 'snapshot', 'pdf_base64'];
        $values = array_map(static fn(string $column): mixed => $column === 'snapshot' ? Json::encode($quote[$column]) : $quote[$column], $columns);
        $placeholders = implode(', ', array_map(static fn(string $column): string => $column === 'snapshot' ? 'CAST(? AS JSONB)' : '?', $columns));
        return $this->db->insertReturningId('INSERT INTO quotes (' . implode(', ', $columns) . ") VALUES ({$placeholders}) RETURNING id", $values);
    }

    public function find(int $id): ?array
    {
        return $this->db->queryOne('SELECT ' . self::COLUMNS . ' FROM quotes WHERE id = ?', [$id]);
    }

    public function findByToken(string $token): ?array
    {
        return $this->db->queryOne('SELECT ' . self::COLUMNS . ' FROM quotes WHERE token = ?', [$token]);
    }

    public function pdf(int $id): ?array
    {
        return $this->db->queryOne('SELECT number, pdf_base64 FROM quotes WHERE id = ?', [$id]);
    }

    public function snapshot(int $id): array
    {
        $snapshot = json_decode((string) $this->db->scalar('SELECT snapshot FROM quotes WHERE id = ?', [$id]), true);
        return is_array($snapshot) ? $snapshot : [];
    }

    public function latestToken(int $requestId): ?string
    {
        $token = $this->db->scalar('SELECT token FROM quotes WHERE request_id = ? ORDER BY version DESC LIMIT 1', [$requestId]);
        return is_string($token) ? $token : null;
    }

    public function forRequest(int $requestId): array
    {
        return $this->db->query('SELECT ' . self::COLUMNS . ' FROM quotes WHERE request_id = ? ORDER BY version DESC', [$requestId]);
    }

    public function supersedeOthers(int $requestId, int $keptId): void
    {
        $this->db->execute("UPDATE quotes SET status = 'superseded' WHERE request_id = ? AND id <> ? AND status = 'sent'", [$requestId, $keptId]);
    }

    public function withdrawPending(int $requestId): void
    {
        $this->db->execute("UPDATE quotes SET status = 'withdrawn' WHERE request_id = ? AND status = 'sent'", [$requestId]);
    }

    public function markViewed(int $id): bool
    {
        return $this->db->execute('UPDATE quotes SET viewed_at = CURRENT_TIMESTAMP WHERE id = ? AND viewed_at IS NULL', [$id]) > 0;
    }

    public function claimAcceptance(int $id, string $name, string $ip, string $today): bool
    {
        return $this->db->execute(
            "UPDATE quotes SET status = 'accepted', decided_at = CURRENT_TIMESTAMP, decision_name = ?, decision_ip = ?
             WHERE id = ? AND status = 'sent' AND valid_until >= CAST(? AS DATE)",
            [$name, $ip, $id, $today],
        ) > 0;
    }

    public function attachOrder(int $id, int $orderId): void
    {
        $this->db->execute('UPDATE quotes SET order_id = ? WHERE id = ?', [$orderId, $id]);
    }

    public function decline(int $id, string $reason, string $today): bool
    {
        return $this->db->execute(
            "UPDATE quotes SET status = 'declined', decided_at = CURRENT_TIMESTAMP, decline_reason = ?
             WHERE id = ? AND status = 'sent' AND valid_until >= CAST(? AS DATE)",
            [$reason, $id, $today],
        ) > 0;
    }

    public function activePaymentLink(int $orderId): ?array
    {
        return $this->db->queryOne(
            "SELECT token, payment_type, amount, expires_at FROM payment_links
             WHERE order_id = ? AND status = 'active' AND expires_at > CURRENT_TIMESTAMP ORDER BY created_at DESC, id DESC LIMIT 1",
            [$orderId],
        );
    }
}

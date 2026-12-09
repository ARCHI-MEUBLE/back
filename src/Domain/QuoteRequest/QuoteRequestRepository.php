<?php

declare(strict_types=1);

namespace App\Domain\QuoteRequest;

use App\Db\Connection;

final class QuoteRequestRepository
{
    public const STATUSES = ['new', 'quoted', 'changes_requested', 'accepted', 'declined', 'refused', 'closed'];

    public function __construct(private readonly Connection $db) {}

    public function create(array $fields): int
    {
        return $this->db->insertReturningId(
            "INSERT INTO quote_requests (first_name, last_name, email, phone, description, installation_address, customer_address, status, source)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'new', 'form') RETURNING id",
            [$fields['first_name'], $fields['last_name'], $fields['email'], $fields['phone'], $fields['description'], $fields['installation_address'], $fields['customer_address']],
        );
    }

    public function createFromConfigurator(array $contact, string $shareCode, ?float $estimate): int
    {
        return $this->db->insertReturningId(
            "INSERT INTO quote_requests (first_name, last_name, email, phone, description, installation_address, customer_address, status, source, share_code, estimated_price)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'new', 'configurator', ?, ?) RETURNING id",
            [$contact['first_name'], $contact['last_name'], $contact['email'], $contact['phone'], $contact['message'], $contact['installation_address'], $contact['customer_address'], $shareCode, $estimate],
        );
    }

    public function addFile(int $quoteRequestId, string $fileName, string $storedName, string $fileType, int $fileSize): void
    {
        $this->db->execute(
            'INSERT INTO quote_request_files (quote_request_id, file_name, file_path, file_type, file_size) VALUES (?, ?, ?, ?, ?)',
            [$quoteRequestId, $fileName, $storedName, $fileType, $fileSize],
        );
    }

    public function recent(int $limit): array
    {
        return $this->db->query(
            'SELECT qr.*, COUNT(qrf.id) as file_count FROM quote_requests qr
             LEFT JOIN quote_request_files qrf ON qr.id = qrf.quote_request_id
             GROUP BY qr.id ORDER BY qr.created_at DESC LIMIT ?',
            [$limit],
        );
    }

    public function filesFor(array $quoteRequestIds): array
    {
        if ($quoteRequestIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($quoteRequestIds), '?'));
        $rows = $this->db->query(
            "SELECT * FROM quote_request_files WHERE quote_request_id IN ({$placeholders}) ORDER BY created_at ASC",
            array_values($quoteRequestIds),
        );
        $byQuoteRequest = [];
        foreach ($rows as $row) {
            $byQuoteRequest[(int) $row['quote_request_id']][] = $row;
        }
        return $byQuoteRequest;
    }

    public function find(int $id): ?array
    {
        return $this->db->queryOne(
            'SELECT qr.*, cs.configurator_id, cs.prompt AS share_prompt, cs.config_data AS share_config
             FROM quote_requests qr LEFT JOIN configuration_shares cs ON cs.code = qr.share_code WHERE qr.id = ?',
            [$id],
        );
    }

    public function list(?string $status, int $limit): array
    {
        $where = $status !== null ? 'WHERE qr.status = ?' : '';
        return $this->db->query(
            "SELECT qr.id, qr.first_name, qr.last_name, qr.email, qr.phone, qr.status, qr.source, qr.share_code, qr.estimated_price,
                    qr.order_id, qr.created_at, qr.updated_at, (SELECT COUNT(*) FROM quote_request_files f WHERE f.quote_request_id = qr.id) AS file_count,
                    q.number AS quote_number, q.status AS quote_status, q.total_ttc AS quote_total, q.valid_until AS quote_valid_until,
                    o.order_number, o.payment_status
             FROM quote_requests qr
             LEFT JOIN LATERAL (SELECT number, status, total_ttc, valid_until FROM quotes WHERE request_id = qr.id ORDER BY version DESC LIMIT 1) q ON TRUE
             LEFT JOIN orders o ON o.id = qr.order_id
             {$where} ORDER BY COALESCE(qr.updated_at, qr.created_at) DESC, qr.id DESC LIMIT ?",
            $status !== null ? [$status, $limit] : [$limit],
        );
    }

    public function counts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($this->db->query('SELECT status, COUNT(*) AS total FROM quote_requests GROUP BY status') as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->execute('UPDATE quote_requests SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$status, $id]);
    }

    public function attachOrder(int $id, int $orderId): void
    {
        $this->db->execute("UPDATE quote_requests SET order_id = ?, status = 'accepted', updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$orderId, $id]);
    }

    public function delete(int $id): array
    {
        $files = array_column($this->db->query('SELECT file_path FROM quote_request_files WHERE quote_request_id = ?', [$id]), 'file_path');
        $this->db->execute('DELETE FROM quote_requests WHERE id = ?', [$id]);
        return array_map('strval', $files);
    }
}

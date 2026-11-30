<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use App\Db\Connection;
use App\Lib\Json;

final class InvoiceRepository
{
    private const LIST_COLUMNS = 'id, number, kind, order_id, related_invoice_id, customer_name, total_ht, total_vat, total_ttc, issued_at';

    public function __construct(private readonly Connection $db) {}

    public function connection(): Connection
    {
        return $this->db;
    }

    public function nextSequence(string $series, int $year): int
    {
        return (int) $this->db->scalar(
            'INSERT INTO invoice_counters (series, year, last_number) VALUES (?, ?, 1)
             ON CONFLICT (series, year) DO UPDATE SET last_number = invoice_counters.last_number + 1
             RETURNING last_number',
            [$series, $year],
        );
    }

    public function insert(array $invoice): int
    {
        return $this->db->insertReturningId(
            'INSERT INTO invoices (number, series, year, sequence, kind, order_id, source_key, related_invoice_id, customer_name,
                total_ht, total_vat, total_ttc, issued_at, snapshot, pdf_base64)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CAST(? AS JSONB), ?) RETURNING id',
            [
                $invoice['number'], $invoice['series'], $invoice['year'], $invoice['sequence'], $invoice['kind'], $invoice['order_id'],
                $invoice['source_key'], $invoice['related_invoice_id'], $invoice['customer_name'], $invoice['total_ht'],
                $invoice['total_vat'], $invoice['total_ttc'], $invoice['issued_at'], Json::encode($invoice['snapshot']), $invoice['pdf_base64'],
            ],
        );
    }

    public function findBySourceKey(string $key): ?array
    {
        return $this->db->queryOne('SELECT ' . self::LIST_COLUMNS . ', snapshot FROM invoices WHERE source_key = ?', [$key]);
    }

    public function findWithPdf(int $id): ?array
    {
        return $this->db->queryOne('SELECT ' . self::LIST_COLUMNS . ', pdf_base64 FROM invoices WHERE id = ?', [$id]);
    }

    public function forOrder(int $orderId): array
    {
        return $this->db->query('SELECT ' . self::LIST_COLUMNS . ' FROM invoices WHERE order_id = ? ORDER BY issued_at, id', [$orderId]);
    }

    public function depositsFor(int $orderId): array
    {
        return $this->db->query(
            "SELECT id, number, total_ttc, issued_at FROM invoices WHERE order_id = ? AND kind = 'deposit' ORDER BY issued_at, id",
            [$orderId],
        );
    }

    public function creditedTotal(int $invoiceId): float
    {
        return (float) ($this->db->scalar("SELECT COALESCE(SUM(total_ttc), 0) FROM invoices WHERE related_invoice_id = ? AND kind = 'credit_note'", [$invoiceId]) ?? 0);
    }

    public function all(?int $year, int $limit, int $offset): array
    {
        $where = $year !== null ? ' WHERE EXTRACT(YEAR FROM issued_at) = ?' : '';
        $params = $year !== null ? [$year, $limit, $offset] : [$limit, $offset];
        return $this->db->query('SELECT ' . self::LIST_COLUMNS . ' FROM invoices' . $where . ' ORDER BY issued_at DESC, id DESC LIMIT ? OFFSET ?', $params);
    }

    public function countInSeries(string $series, int $year): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM invoices WHERE series = ? AND year = ?', [$series, $year]);
    }

    public function count(?int $year): int
    {
        $where = $year !== null ? ' WHERE EXTRACT(YEAR FROM issued_at) = ?' : '';
        return (int) $this->db->scalar('SELECT COUNT(*) FROM invoices' . $where, $year !== null ? [$year] : []);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Email;

use App\Db\Connection;
use Throwable;

final class EmailLogRepository
{
    private const COLUMNS = 'id, recipient, subject, status, error, attachments, created_at';

    public function __construct(private readonly Connection $db) {}

    public function record(string $recipient, string $subject, string $status, ?string $error, int $attachments): void
    {
        try {
            $this->db->execute(
                'INSERT INTO email_log (recipient, subject, status, error, attachments) VALUES (?, ?, ?, ?, ?)',
                [mb_substr($recipient, 0, 320), mb_substr($subject, 0, 300), $status, $error !== null ? mb_substr($error, 0, 1000) : null, $attachments],
            );
            $this->db->execute("DELETE FROM email_log WHERE created_at < CURRENT_TIMESTAMP - INTERVAL '365 days'");
        } catch (Throwable $e) {
            error_log('Email log failed: ' . $e->getMessage());
        }
    }

    public function forRecipient(string $recipient, int $limit): array
    {
        return $this->db->query(
            'SELECT ' . self::COLUMNS . ' FROM email_log WHERE LOWER(recipient) = LOWER(?) ORDER BY created_at DESC, id DESC LIMIT ?',
            [trim($recipient), $limit],
        );
    }

    public function recent(int $limit): array
    {
        return $this->db->query('SELECT ' . self::COLUMNS . ' FROM email_log ORDER BY created_at DESC, id DESC LIMIT ?', [$limit]);
    }
}

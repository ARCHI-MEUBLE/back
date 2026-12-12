<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

final class NullMailer implements Mailer
{
    public function send(string $to, string $subject, string $html, array $attachments = []): bool
    {
        $files = $attachments === [] ? '' : ' with ' . implode(', ', array_column($attachments, 'filename'));
        error_log("NullMailer: would send '{$subject}' to {$to}{$files}");
        return true;
    }
}

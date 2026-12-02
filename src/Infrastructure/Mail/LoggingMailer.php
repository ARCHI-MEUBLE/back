<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Domain\Email\EmailLogRepository;
use Throwable;

final class LoggingMailer implements Mailer
{
    public function __construct(
        private readonly Mailer $inner,
        private readonly EmailLogRepository $log,
        private readonly bool $simulated,
    ) {}

    public function send(string $to, string $subject, string $html, array $attachments = []): bool
    {
        $error = null;
        try {
            $sent = $this->inner->send($to, $subject, $html, $attachments);
        } catch (Throwable $e) {
            $sent = false;
            $error = $e->getMessage();
        }
        if (!$sent && $error === null) {
            $error = $this->inner instanceof ResendMailer ? $this->inner->lastError() : "Envoi refusé par le service d'e-mail";
        }
        $status = $sent ? ($this->simulated ? 'simulated' : 'sent') : 'failed';
        $this->log->record($to, $subject, $status, $error, count($attachments));
        return $sent;
    }
}

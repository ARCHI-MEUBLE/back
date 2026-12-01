<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Config\MailSettings;
use App\Domain\Email\QuoteEmails;

final class QuoteMailer
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly MailSettings $mail,
        private readonly string $frontendUrl,
    ) {}

    public function quoteUrl(string $token): string
    {
        return rtrim($this->frontendUrl, '/') . '/devis/' . $token;
    }

    public function adminRequestUrl(int $requestId): string
    {
        $base = rtrim($this->frontendUrl, '/');
        $dashboard = $this->mail->adminPath === '' ? $base : "{$base}/{$this->mail->adminPath}/dashboard";
        return $dashboard . '?section=leads&request=' . $requestId;
    }

    public function sendQuote(array $quote, array $request, string $pdf): bool
    {
        $attachments = $pdf !== '' ? [['filename' => $quote['number'] . '.pdf', 'content' => $pdf]] : [];
        return $this->mailer->send((string) $request['email'], QuoteEmails::quoteSubject($quote), QuoteEmails::quote($quote, $request, $this->quoteUrl((string) $quote['token']), $this->mail->adminEmail), $attachments);
    }

    public function sendMessage(array $request, string $message): bool
    {
        return $this->mailer->send((string) $request['email'], QuoteEmails::messageSubject(), QuoteEmails::message($request, $message, $this->mail->adminEmail));
    }

    public function sendRefusal(array $request, string $reason): bool
    {
        return $this->mailer->send((string) $request['email'], QuoteEmails::refusalSubject(), QuoteEmails::refusal($request, $reason));
    }

    public function notifyAdmin(string $event, array $quote, array $request, string $text): bool
    {
        $customer = trim(($request['first_name'] ?? '') . ' ' . ($request['last_name'] ?? ''));
        $customer = $customer !== '' ? $customer : (string) ($request['email'] ?? 'Client');
        return $this->mailer->send(
            $this->mail->adminEmail,
            QuoteEmails::adminSubject($event, $quote, $customer),
            QuoteEmails::admin($event, $quote, $customer, $text, $this->adminRequestUrl((int) $quote['request_id'])),
        );
    }
}

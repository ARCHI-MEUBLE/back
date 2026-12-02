<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

final class ResendMailer implements Mailer
{
    private ?string $lastError = null;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $from = 'contact@archimeuble.com',
    ) {}

    public function send(string $to, string $subject, string $html, array $attachments = []): bool
    {
        $data = ['from' => "ArchiMeuble <{$this->from}>", 'to' => [$to], 'subject' => $subject, 'html' => $html];
        if ($attachments !== []) {
            $data['attachments'] = array_map(static fn(array $file): array => [
                'filename' => (string) $file['filename'],
                'content' => base64_encode((string) $file['content']),
            ], $attachments);
        }
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_THROW_ON_ERROR));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json']);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode >= 200 && $httpCode < 300) {
            $this->lastError = null;
            error_log("EmailService: Email sent successfully via Resend API to {$to}");
            return true;
        }
        $body = is_string($response) ? $response : curl_error($ch);
        $this->lastError = $httpCode === 0 ? 'Resend injoignable : ' . $body : "Resend a refusé l'envoi (HTTP {$httpCode}) : {$body}";
        error_log("EmailService ERROR: Resend API failed with code {$httpCode}. Response: {$body}");
        return false;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }
}

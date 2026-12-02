<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\QuoteRequest\QuoteRequestEventRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Infrastructure\Mail\QuoteMailer;
use App\Lib\Clock;

final class QuoteIssuer
{
    public function __construct(
        private readonly QuoteDraft $drafts,
        private readonly QuoteRepository $quotes,
        private readonly QuoteRequestRepository $requests,
        private readonly QuoteRequestEventRepository $events,
        private readonly QuoteMailer $mailer,
        private readonly Clock $clock,
    ) {}

    public function issue(array $input, string $adminEmail): array
    {
        ['request' => $request, 'draft' => $draft] = $this->drafts->prepare($input);
        $requestId = (int) $request['id'];
        $year = (int) QuoteState::now($this->clock)->format('Y');
        $quoteId = $this->quotes->connection()->transaction(function () use ($draft, $requestId, $year, $adminEmail): int {
            $sequence = $this->quotes->nextSequence($year);
            $version = $this->quotes->nextVersion($requestId);
            $document = $draft['document'];
            $document['number'] = sprintf('%s-%d-%05d', QuoteRepository::SERIES, $year, $sequence);
            $document['version'] = $version;
            $share = $draft['share'];
            $id = $this->quotes->insert([
                'number' => $document['number'], 'series' => QuoteRepository::SERIES, 'year' => $year, 'sequence' => $sequence,
                'request_id' => $requestId, 'version' => $version, 'token' => bin2hex(random_bytes(24)),
                'share_code' => $share['code'] ?? null, 'configurator_id' => $share['configurator_id'] ?? null,
                'furniture_name' => $draft['furniture_name'], 'designation' => $draft['designation'], 'price' => $draft['price'],
                'shipping_amount' => $draft['shipping_amount'], 'total_ttc' => $document['totals']['ttc'],
                'deposit_percentage' => $draft['deposit_percentage'], 'lead_time' => $draft['lead_time'], 'valid_until' => $draft['valid_until'],
                'message' => $draft['message'], 'created_by' => $adminEmail,
                'snapshot' => $document + ['config' => $draft['config'], 'prompt' => $share['prompt'] ?? ''],
                'pdf_base64' => base64_encode($this->drafts->render($document)),
            ]);
            $this->quotes->supersedeOthers($requestId, $id);
            $this->requests->setStatus($requestId, 'quoted');
            $this->events->add($requestId, 'quote_sent', $adminEmail, $document['number'], $id);
            return $id;
        });
        return $this->send($quoteId);
    }

    public function resend(int $quoteId): array
    {
        $quote = $this->quotes->find($quoteId);
        if ($quote === null) {
            throw new NotFoundException('Devis introuvable');
        }
        $state = QuoteState::of($quote, QuoteState::today($this->clock));
        if ($state !== 'sent') {
            throw new DomainException('Seul un devis en attente de réponse peut être renvoyé : ' . mb_strtolower(QuoteState::closedMessage($state)));
        }
        return $this->send($quoteId);
    }

    private function send(int $quoteId): array
    {
        $quote = (array) $this->quotes->find($quoteId);
        $request = (array) $this->requests->find((int) $quote['request_id']);
        $pdf = base64_decode((string) ($this->quotes->pdf($quoteId)['pdf_base64'] ?? ''), true);
        $sent = $this->mailer->sendQuote($quote, $request, is_string($pdf) ? $pdf : '');
        return ['quote' => $quote, 'email_sent' => $sent, 'email_to' => (string) $request['email']];
    }
}

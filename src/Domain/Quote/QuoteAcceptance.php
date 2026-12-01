<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\Invoice\InvoiceAmounts;
use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\Payment\PaymentLinkRepository;
use App\Domain\QuoteRequest\QuoteRequestEventRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Infrastructure\Mail\QuoteMailer;
use App\Lib\Clock;

final class QuoteAcceptance
{
    public const NOT_FOUND = 'Devis introuvable : vérifiez le lien reçu par e-mail.';
    public const PAYMENT_LINK_DAYS = 30;

    public function __construct(
        private readonly QuoteRepository $quotes,
        private readonly QuoteRequestRepository $requests,
        private readonly QuoteRequestEventRepository $events,
        private readonly QuoteOrderFactory $orders,
        private readonly PaymentLinkRepository $links,
        private readonly AdminNotificationRepository $notifications,
        private readonly QuoteMailer $mailer,
        private readonly Clock $clock,
    ) {}

    public function open(string $token): array
    {
        $quote = preg_match('/^[a-f0-9]{48}$/', $token) === 1 ? $this->quotes->findByToken($token) : null;
        if ($quote === null) {
            throw new NotFoundException(self::NOT_FOUND);
        }
        return $quote;
    }

    public function accept(string $token, array $input, string $ip): array
    {
        $quote = $this->open($token);
        if ($quote['status'] === 'accepted' && $quote['order_id'] !== null) {
            $link = $this->quotes->activePaymentLink((int) $quote['order_id']);
            return ['order_id' => (int) $quote['order_id'], 'payment_token' => $link['token'] ?? null, 'already_accepted' => true];
        }
        $data = QuoteInput::acceptance($input);
        $now = QuoteState::now($this->clock);
        $today = $now->format('Y-m-d');
        $state = QuoteState::of($quote, $today);
        if ($state !== 'sent') {
            throw new DomainException(QuoteState::closedMessage($state), 409);
        }
        $request = (array) $this->requests->find((int) $quote['request_id']);
        $result = $this->quotes->connection()->transaction(function () use ($quote, $request, $data, $ip, $today): array {
            if (!$this->quotes->claimAcceptance((int) $quote['id'], $data['signature'], $ip, $today)) {
                throw new DomainException(QuoteState::closedMessage('accepted'), 409);
            }
            $order = $this->orders->create($quote, $this->quotes->snapshot((int) $quote['id']), $request, $data, $today);
            $this->quotes->attachOrder((int) $quote['id'], $order['order_id']);
            $this->requests->attachOrder((int) $request['id'], $order['order_id']);
            $this->events->add((int) $request['id'], 'quote_accepted', $data['signature'], $quote['number'], (int) $quote['id']);
            $link = $this->links->generateLink($order['order_id'], 'devis ' . $quote['number'], self::PAYMENT_LINK_DAYS, $order['payment_type']);
            return $order + ['payment_token' => $link['token'], 'amount' => (float) $link['amount'], 'already_accepted' => false];
        });
        $summary = sprintf('Commande %s créée : %s à payer en ligne (%s).', $result['order_number'], InvoiceAmounts::format($result['amount']), $result['payment_type'] === 'deposit' ? 'acompte' : 'paiement intégral');
        $this->notifications->notifyAllAdmins('quote_accepted', "Devis {$quote['number']} accepté par {$data['signature']} · {$summary}", $result['order_id']);
        $this->mailer->notifyAdmin('accepted', $quote, $request, $summary);
        return $result;
    }

    public function decline(string $token, array $input): void
    {
        $quote = $this->open($token);
        $reason = mb_substr(trim(is_scalar($input['reason'] ?? null) ? (string) $input['reason'] : ''), 0, 1000);
        $state = QuoteState::of($quote, QuoteState::today($this->clock));
        if ($state !== 'sent' || !$this->quotes->decline((int) $quote['id'], $reason, QuoteState::today($this->clock))) {
            throw new DomainException(QuoteState::closedMessage($state === 'sent' ? 'accepted' : $state), 409);
        }
        $request = (array) $this->requests->find((int) $quote['request_id']);
        $this->requests->setStatus((int) $request['id'], 'declined');
        $this->events->add((int) $request['id'], 'quote_declined', self::customerName($request), $reason, (int) $quote['id']);
        $this->notifications->notifyAllAdmins('quote_declined', "Devis {$quote['number']} refusé par le client" . ($reason !== '' ? " : {$reason}" : ''), (int) $request['id']);
        $this->mailer->notifyAdmin('declined', $quote, $request, $reason !== '' ? $reason : 'Aucun motif donné.');
    }

    public function requestChange(string $token, array $input): void
    {
        $quote = $this->open($token);
        $message = trim(is_scalar($input['message'] ?? null) ? (string) $input['message'] : '');
        if (mb_strlen($message) < 3 || mb_strlen($message) > 3000) {
            throw new DomainException('Décrivez la modification souhaitée (3 000 caractères au plus).');
        }
        $state = QuoteState::of($quote, QuoteState::today($this->clock));
        if (!in_array($state, ['sent', 'expired'], true)) {
            throw new DomainException(QuoteState::closedMessage($state), 409);
        }
        $request = (array) $this->requests->find((int) $quote['request_id']);
        $this->requests->setStatus((int) $request['id'], 'changes_requested');
        $this->events->add((int) $request['id'], 'change_requested', self::customerName($request), $message, (int) $quote['id']);
        $this->notifications->notifyAllAdmins('quote_change_requested', "Modification demandée sur le devis {$quote['number']}", (int) $request['id']);
        $this->mailer->notifyAdmin('change_requested', $quote, $request, $message);
    }

    public static function customerName(array $request): string
    {
        $name = trim(($request['first_name'] ?? '') . ' ' . ($request['last_name'] ?? ''));
        return $name !== '' ? $name : (string) ($request['email'] ?? 'Client');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Db\Connection;
use App\Domain\Invoice\InvoiceRepository;
use App\Domain\Invoice\InvoiceSettingsRepository;
use App\Domain\QuoteRequest\QuoteRequestEventRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Lib\Clock;

final class QuotePublicView
{
    private const DOCUMENT_KEYS = ['issued_on', 'valid_until', 'nature', 'lines', 'vat_rate', 'totals', 'schedule', 'conditions', 'mentions'];

    public function __construct(
        private readonly Connection $db,
        private readonly QuoteAcceptance $acceptance,
        private readonly QuoteRepository $quotes,
        private readonly QuoteRequestRepository $requests,
        private readonly QuoteRequestEventRepository $events,
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceSettingsRepository $settings,
        private readonly Clock $clock,
    ) {}

    public function show(string $token, bool $byAdmin): array
    {
        $quote = $this->acceptance->open($token);
        $request = (array) $this->requests->find((int) $quote['request_id']);
        $state = QuoteState::of($quote, QuoteState::today($this->clock));
        if ($state === 'sent' && !$byAdmin && $this->quotes->markViewed((int) $quote['id'])) {
            $this->events->add((int) $request['id'], 'quote_viewed', QuoteAcceptance::customerName($request), '', (int) $quote['id']);
        }
        $snapshot = $this->quotes->snapshot((int) $quote['id']);
        $seller = $this->settings->get();
        return [
            'quote' => array_intersect_key($snapshot, array_flip(self::DOCUMENT_KEYS)) + [
                'number' => $quote['number'],
                'version' => (int) $quote['version'],
                'state' => $state,
                'furniture_name' => $quote['furniture_name'],
                'designation' => $quote['designation'],
                'lead_time' => $quote['lead_time'],
                'message' => $quote['message'],
                'deposit_percentage' => (float) $quote['deposit_percentage'],
                'decided_at' => $quote['decided_at'],
                'decision_name' => $quote['decision_name'],
                'furniture_path' => $quote['share_code'] !== null && $quote['configurator_id'] !== null
                    ? '/configurator/' . rawurlencode((string) $quote['configurator_id']) . '?partage=' . rawurlencode((string) $quote['share_code'])
                    : null,
            ],
            'latest_token' => $state === 'superseded' ? $this->quotes->latestToken((int) $request['id']) : null,
            'seller' => ['name' => $seller['seller_name'], 'email' => $seller['email'], 'phone' => $seller['phone'], 'address' => $seller['address']],
            'customer' => [
                'first_name' => $request['first_name'], 'last_name' => $request['last_name'], 'email' => $request['email'], 'phone' => $request['phone'],
                'address' => (string) ($request['customer_address'] ?? ''), 'installation_address' => (string) ($request['installation_address'] ?? ''),
            ],
            'order' => $quote['order_id'] !== null ? $this->tracking((int) $quote['order_id']) : null,
        ];
    }

    public function invoiceFor(string $token, int $invoiceId): ?array
    {
        $quote = $this->acceptance->open($token);
        $invoice = $this->invoices->findWithPdf($invoiceId);
        return $invoice !== null && $quote['order_id'] !== null && (int) $invoice['order_id'] === (int) $quote['order_id'] ? $invoice : null;
    }

    private function tracking(int $orderId): ?array
    {
        $order = $this->db->queryOne(
            'SELECT order_number, status, payment_status, payment_strategy, deposit_payment_status, balance_payment_status, total_amount,
                    deposit_amount, remaining_amount, created_at, shipped_at, delivered_at FROM orders WHERE id = ?',
            [$orderId],
        );
        if ($order === null) {
            return null;
        }
        $link = $this->quotes->activePaymentLink($orderId);
        return $order + [
            'payment_link' => $link !== null ? ['token' => $link['token'], 'payment_type' => $link['payment_type'], 'amount' => (float) $link['amount']] : null,
            'invoices' => array_map(static fn(array $invoice): array => [
                'id' => (int) $invoice['id'], 'number' => $invoice['number'], 'kind' => $invoice['kind'],
                'total_ttc' => (float) $invoice['total_ttc'], 'issued_at' => $invoice['issued_at'],
            ], $this->invoices->forOrder($orderId)),
        ];
    }
}

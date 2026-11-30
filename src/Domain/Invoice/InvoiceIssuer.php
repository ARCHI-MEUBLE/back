<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use App\Domain\Customer\CustomerRepository;
use App\Domain\Order\OrderRepository;
use App\Lib\Clock;
use DateTimeZone;
use Throwable;

final class InvoiceIssuer
{
    private const KINDS = ['full' => 'invoice', 'deposit' => 'deposit', 'balance' => 'balance'];

    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceSettingsRepository $settings,
        private readonly OrderRepository $orders,
        private readonly CustomerRepository $customers,
        private readonly InvoiceLines $lines,
        private readonly InvoiceRenderer $renderer,
        private readonly Clock $clock,
    ) {}

    public function issueForPayment(int $orderId, string $paymentType): ?array
    {
        $kind = self::KINDS[$paymentType] ?? null;
        $key = "payment:{$orderId}:{$paymentType}";
        $existing = $this->invoices->findBySourceKey($key);
        if ($kind === null || $existing !== null) {
            return $existing;
        }
        $order = $this->orders->findById($orderId);
        if ($order === null || !self::isPaid($order, $paymentType)) {
            return null;
        }
        $amount = InvoiceAmounts::money(match ($paymentType) {
            'deposit' => $order['deposit_amount'] ?? 0,
            'balance' => $order['remaining_amount'] ?? 0,
            default => $order['total_amount'] ?? 0,
        });
        if ($amount <= 0) {
            return null;
        }
        $context = ['amount' => $amount];
        if ($kind === 'balance') {
            $deposits = $this->invoices->depositsFor($orderId);
            $context['deposits'] = $deposits !== [] ? $deposits : [['number' => null, 'total_ttc' => $order['deposit_amount'] ?? 0, 'issued_at' => $order['confirmed_at'] ?? null]];
        }
        return $this->issue($kind, $order, $key, null, $context);
    }

    public function issueCreditNote(int $orderId, string $paymentType, float $refundedTotal): ?array
    {
        $original = $this->invoices->findBySourceKey("payment:{$orderId}:{$paymentType}");
        $order = $this->orders->findById($orderId);
        if ($original === null || $order === null) {
            return null;
        }
        $amount = round(min($refundedTotal, (float) $original['total_ttc']) - $this->invoices->creditedTotal((int) $original['id']), 2);
        if ($amount <= 0) {
            return null;
        }
        $key = sprintf('refund:%d:%d', (int) $original['id'], (int) round($refundedTotal * 100));
        $context = ['amount' => $amount, 'related' => ['number' => $original['number'], 'issued_at' => $original['issued_at']]];
        return $this->issue('credit_note', $order, $key, (int) $original['id'], $context);
    }

    public function issueMissing(int $orderId): array
    {
        $issued = [];
        foreach (['full', 'deposit', 'balance'] as $paymentType) {
            $invoice = $this->issueForPayment($orderId, $paymentType);
            if ($invoice !== null) {
                $issued[] = $invoice;
            }
        }
        return $issued;
    }

    public function attachments(?array $invoice): array
    {
        $row = $invoice !== null ? $this->invoices->findWithPdf((int) $invoice['id']) : null;
        $content = $row !== null ? base64_decode((string) $row['pdf_base64'], true) : false;
        return is_string($content) && $content !== '' ? [['filename' => $row['number'] . '.pdf', 'content' => $content]] : [];
    }

    public static function isPaid(array $order, string $paymentType): bool
    {
        return match ($paymentType) {
            'deposit' => ($order['deposit_payment_status'] ?? '') === 'paid',
            'balance' => ($order['balance_payment_status'] ?? '') === 'paid',
            default => ($order['payment_status'] ?? '') === 'paid' && ($order['payment_strategy'] ?? 'full') !== 'deposit',
        };
    }

    private function issue(string $kind, array $order, string $key, ?int $relatedId, array $context): array
    {
        $settings = $this->settings->get();
        $rate = InvoiceSettings::vatApplies($settings) ? (float) $settings['vat_rate'] : 0.0;
        $customer = $this->customers->findRawById((int) $order['customer_id']) ?? [];
        $now = $this->clock->now()->setTimezone(new DateTimeZone('Europe/Paris'));
        $document = InvoiceDocumentBuilder::build($kind, $order, $customer, $this->lines->forOrder($order, $rate), $settings, $now, $context);
        $series = $kind === 'credit_note' ? $settings['credit_note_prefix'] : $settings['invoice_prefix'];
        $year = (int) $now->format('Y');
        try {
            return $this->invoices->connection()->transaction(function () use ($document, $series, $year, $kind, $order, $key, $relatedId, $now): array {
                $sequence = $this->invoices->nextSequence($series, $year);
                $document['number'] = sprintf('%s-%d-%05d', $series, $year, $sequence);
                $this->invoices->insert([
                    'number' => $document['number'], 'series' => $series, 'year' => $year, 'sequence' => $sequence, 'kind' => $kind,
                    'order_id' => (int) $order['id'], 'source_key' => $key, 'related_invoice_id' => $relatedId,
                    'customer_name' => $document['customer']['name'], 'total_ht' => $document['totals']['ht'],
                    'total_vat' => $document['totals']['vat'], 'total_ttc' => $document['totals']['ttc'],
                    'issued_at' => $now->format('Y-m-d H:i:s'), 'snapshot' => $document,
                    'pdf_base64' => base64_encode($this->renderer->render($document)),
                ]);
                return (array) $this->invoices->findBySourceKey($key);
            });
        } catch (Throwable $e) {
            $concurrent = $this->invoices->findBySourceKey($key);
            if ($concurrent !== null) {
                return $concurrent;
            }
            throw $e;
        }
    }
}

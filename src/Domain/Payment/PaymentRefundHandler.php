<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Db\Connection;
use App\Domain\Invoice\InvoiceIssuer;
use App\Domain\Notification\AdminNotificationRepository;
use App\Infrastructure\Stripe\StripeObjectReader;
use Throwable;

final class PaymentRefundHandler
{
    private const COLUMNS = [
        'stripe_payment_intent_id' => ['payment_status', 'full'],
        'deposit_stripe_intent_id' => ['deposit_payment_status', 'deposit'],
        'balance_stripe_intent_id' => ['balance_payment_status', 'balance'],
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly AdminNotificationRepository $adminNotifications,
        private readonly ?InvoiceIssuer $invoices = null,
    ) {}

    public function handle(object $charge): void
    {
        $intentId = (string) StripeObjectReader::string($charge, 'payment_intent');
        if ($intentId === '') {
            return;
        }
        foreach (self::COLUMNS as $intentColumn => [$statusColumn, $paymentType]) {
            $order = $this->db->queryOne("SELECT id FROM orders WHERE {$intentColumn} = ?", [$intentId]);
            if ($order !== null) {
                $amountRefunded = StripeObjectReader::int($charge, 'amount_refunded');
                $this->apply((int) $order['id'], $statusColumn, StripeObjectReader::get($charge, 'refunded') === true, $amountRefunded);
                $this->creditNote((int) $order['id'], $paymentType, $amountRefunded);
                return;
            }
        }
    }

    private function creditNote(int $orderId, string $paymentType, int $amountRefunded): void
    {
        if ($this->invoices === null || $amountRefunded <= 0) {
            return;
        }
        try {
            $this->invoices->issueCreditNote($orderId, $paymentType, $amountRefunded / 100);
        } catch (Throwable $e) {
            error_log("Failed to issue credit note for order ID: {$orderId}: " . $e->getMessage());
            $this->adminNotifications->notifyAllAdmins('payment', "Avoir non émis pour le remboursement de la commande #{$orderId}", $orderId);
        }
    }

    private function apply(int $orderId, string $statusColumn, bool $fullyRefunded, int $amountRefunded): void
    {
        if (!$fullyRefunded) {
            $this->db->execute("UPDATE orders SET payment_status = 'partially_refunded', updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$orderId]);
            $this->adminNotifications->notifyAllAdmins('payment', sprintf('Remboursement partiel de %.2f€ sur la commande #%d', $amountRefunded / 100, $orderId), $orderId);
            return;
        }
        $cancel = $statusColumn !== 'balance_payment_status';
        $this->db->execute(
            "UPDATE orders SET {$statusColumn} = 'refunded', payment_status = 'refunded'" . ($cancel ? ", status = 'cancelled'" : '') . ', updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$orderId],
        );
        $this->adminNotifications->notifyAllAdmins('payment', sprintf('Remboursement de %.2f€ sur la commande #%d', $amountRefunded / 100, $orderId), $orderId);
    }
}

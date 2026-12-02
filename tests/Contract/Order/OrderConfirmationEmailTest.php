<?php

declare(strict_types=1);

namespace Tests\Contract\Order;

use Tests\Support\ApiClient;
use Tests\Support\ContractTestCase;
use Tests\Support\DatabaseUrl;
use Tests\Support\DbSeeder;
use Tests\Support\Orders;

final class OrderConfirmationEmailTest extends ContractTestCase
{
    public function testUnpaidCustomOrderGetsAnAcknowledgementOnce(): void
    {
        $customer = $this->customer();
        $orderId = Orders::createOrder($customer, $this->admin(), 'accuse-' . bin2hex(random_bytes(3)));
        $first = $customer->post('/backend/api/orders/send-confirmation.php', ['order_id' => $orderId]);
        self::assertSame(200, $first->status, $first->body);
        self::assertSame('Accusé de réception envoyé', $first->data()['message']);
        self::assertSame('Email déjà envoyé', $customer->post('/backend/api/orders/send-confirmation.php', ['order_id' => $orderId])->data()['message']);
        $number = $this->orderNumber($customer, $orderId);
        self::assertSame(['Mise à jour de votre commande #' . $number . ' - ArchiMeuble'], $this->subjectsFor($number));
    }

    public function testOrderPaidWithStripeIsNotConfirmedTwice(): void
    {
        $customer = $this->customer();
        $orderId = Orders::createOrder($customer, $this->admin(), 'stripe-' . bin2hex(random_bytes(3)));
        DatabaseUrl::connect(DatabaseUrl::fromEnv())->exec("UPDATE orders SET payment_status = 'paid', status = 'confirmed', stripe_payment_intent_id = 'pi_test_paid_" . $orderId . "' WHERE id = " . $orderId);
        $response = $customer->post('/backend/api/orders/send-confirmation.php', ['order_id' => $orderId]);
        self::assertSame(200, $response->status, $response->body);
        self::assertSame('Confirmation déjà envoyée après le paiement', $response->data()['message']);
        self::assertSame([], $this->subjectsFor($this->orderNumber($customer, $orderId)));
    }

    public function testFreeOrderStillGetsItsConfirmation(): void
    {
        $customer = $this->customer();
        $orderId = Orders::createOrder($customer, $this->admin(), 'gratuit-' . bin2hex(random_bytes(3)));
        DatabaseUrl::connect(DatabaseUrl::fromEnv())->exec("UPDATE orders SET payment_status = 'paid', status = 'confirmed', total_amount = 0, payment_method = 'free_samples' WHERE id = " . $orderId);
        $response = $customer->post('/backend/api/orders/send-confirmation.php', ['order_id' => $orderId]);
        self::assertSame(200, $response->status, $response->body);
        self::assertSame('Email de confirmation envoyé', $response->data()['message']);
        self::assertSame(['Confirmation de commande #' . $this->orderNumber($customer, $orderId)], $this->subjectsFor($this->orderNumber($customer, $orderId)));
    }

    private function orderNumber(ApiClient $customer, int $orderId): string
    {
        return (string) $customer->get('/backend/api/orders/list.php?id=' . $orderId)->data()['order']['order_number'];
    }

    private function subjectsFor(string $orderNumber): array
    {
        $emails = $this->admin()->get('/backend/api/admin/email-log.php?recipient=' . urlencode(DbSeeder::CUSTOMER_EMAIL) . '&limit=200')->data()['emails'];
        $subjects = array_map(static fn(array $email): string => (string) $email['subject'], $emails);
        return array_values(array_filter($subjects, static fn(string $subject): bool => str_contains($subject, $orderNumber)));
    }
}

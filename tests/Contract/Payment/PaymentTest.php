<?php

declare(strict_types=1);

namespace Tests\Contract\Payment;

use Tests\Support\ContractTestCase;
use Tests\Support\Orders;

final class PaymentTest extends ContractTestCase
{
    public function testStripeGuards(): void
    {
        $this->assertSnapshot('stripe.checkout-session.unauthorized', $this->client()->post('/backend/api/stripe/checkout-session.php', ['order_id' => 1]));
        $this->assertSnapshot('stripe.verify-session.invalid', $this->client()->post('/backend/api/stripe/verify-checkout-session.php', []));
        $this->assertSnapshot('stripe.verify-session.unconfigured', $this->client()->post('/backend/api/stripe/verify-checkout-session.php', ['session_id' => 'cs_test_x']));
        $this->assertSnapshot('stripe.webhook.unsigned', $this->client()->raw('POST', '/backend/api/stripe/webhook.php', '{}', ['Content-Type: application/json']));
    }

    public function testOrderCheckoutSession(): void
    {
        $customer = $this->customer();
        $orderId = $this->createOrder();
        $this->assertSnapshot('stripe.checkout-session.missing-order', $customer->post('/backend/api/stripe/checkout-session.php', []));
        $this->assertSnapshot('stripe.checkout-session.foreign-order', $customer->post('/backend/api/stripe/checkout-session.php', ['order_id' => 999999]));
        $response = $customer->post('/backend/api/stripe/checkout-session.php', ['order_id' => $orderId, 'payment_type' => 'full']);
        $this->assertSnapshot('stripe.checkout-session.unconfigured', $response);
        self::assertStringContainsString('Stripe', $response->body);
    }

    public function testPaymentLinks(): void
    {
        $admin = $this->admin();
        $orderId = $this->createOrder();
        $this->assertSnapshot('payment-links.generate.unauthorized', $this->client()->post('/backend/api/admin/generate-payment-link.php', ['order_id' => $orderId]));
        $this->assertSnapshot('payment-links.generate.invalid', $admin->post('/backend/api/admin/generate-payment-link.php', []));
        $generated = $admin->post('/backend/api/admin/generate-payment-link.php', ['order_id' => $orderId, 'expiry_days' => 7, 'payment_type' => 'full']);
        $this->assertSnapshot('payment-links.generate', $generated);
        $list = $admin->get('/backend/api/admin/payment-links.php?order_id=' . $orderId);
        $this->assertSnapshot('payment-links.list', $list);
        $links = $list->data()['links'];
        self::assertNotEmpty($links);
        $token = $links[0]['token'] ?? basename((string) $links[0]['url']);
        $this->assertSnapshot('payment-links.public', $this->client()->get('/backend/api/payment-link/index.php?token=' . $token));
        $this->assertSnapshot('payment-links.public.missing-token', $this->client()->get('/backend/api/payment-link/index.php'));
        $this->assertSnapshot('payment-links.public.unknown', $this->client()->get('/backend/api/payment-link/index.php?token=unknown-token'));
        $checkout = $this->client()->post('/backend/api/payment-link/checkout-session.php', ['token' => $token]);
        $this->assertSnapshot('payment-links.checkout.unconfigured', $checkout);
        self::assertStringContainsString('Stripe', $checkout->body);
        $this->assertSnapshot('payment-links.checkout.invalid', $this->client()->post('/backend/api/payment-link/checkout-session.php', ['token' => 'unknown-token']));
        $this->assertSnapshot('payment-links.checkout.missing-token', $this->client()->post('/backend/api/payment-link/checkout-session.php', []));
        $this->assertSnapshot('payment-links.invoice.unknown', $this->client()->get('/backend/api/payment-link/download-invoice.php?payment_intent_id=pi_unknown'));
        $this->assertSnapshot('payment-links.invoice.invalid-session', $this->client()->get('/backend/api/payment-link/download-invoice.php?session_id=nope'));
        $this->assertSnapshot('payment-links.revoke', $admin->post('/backend/api/admin/payment-links.php', ['action' => 'revoke', 'link_id' => $links[0]['id']]));
        $this->assertSnapshot('payment-links.public.revoked', $this->client()->get('/backend/api/payment-link/index.php?token=' . $token));
        $this->assertSnapshot('payment-links.checkout.revoked', $this->client()->post('/backend/api/payment-link/checkout-session.php', ['token' => $token]));
        $this->assertSnapshot('payment-links.list.unauthorized', $this->client()->get('/backend/api/admin/payment-links.php?order_id=' . $orderId));
    }

    private function createOrder(): int
    {
        return Orders::createOrder($this->customer(), $this->admin(), 'paiement-' . bin2hex(random_bytes(3)));
    }
}

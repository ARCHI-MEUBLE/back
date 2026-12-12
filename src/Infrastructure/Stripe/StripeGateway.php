<?php

declare(strict_types=1);

namespace App\Infrastructure\Stripe;

use App\Config\StripeSettings;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use Stripe\Checkout\Session;
use Stripe\Customer;
use Stripe\Event;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use Stripe\Stripe;
use Stripe\Webhook;

final class StripeGateway
{
    public function __construct(private readonly StripeSettings $settings) {}

    public function retrievePaymentIntent(string $id): PaymentIntent
    {
        $this->ensureConfigured();
        return PaymentIntent::retrieve($id);
    }

    public function createPaymentIntent(array $params): PaymentIntent
    {
        $this->ensureConfigured();
        return PaymentIntent::create($params);
    }

    public function succeededIntentsForOrder(int $orderId): array
    {
        $this->ensureConfigured();
        $intents = [];
        foreach (PaymentIntent::search(['query' => "status:'succeeded' AND metadata['order_id']:'{$orderId}'", 'limit' => 20])->data as $intent) {
            $intents[] = $intent;
        }
        return $intents;
    }

    public function createCheckoutSession(array $params): Session
    {
        $this->ensureConfigured();
        return Session::create($params);
    }

    public function retrieveCheckoutSession(string $id): Session
    {
        if (preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/', $id) !== 1) {
            throw new DomainException('Session de paiement invalide');
        }
        $this->ensureConfigured();
        try {
            return Session::retrieve(['id' => $id, 'expand' => ['payment_intent']]);
        } catch (InvalidRequestException $e) {
            throw new NotFoundException('Session de paiement introuvable', $e);
        }
    }

    public function paidIntentOf(Session $session): ?PaymentIntent
    {
        if ($session->payment_status !== 'paid') {
            return null;
        }
        $intent = $session->payment_intent;
        if (is_string($intent) && $intent !== '') {
            $intent = $this->retrievePaymentIntent($intent);
        }
        return $intent instanceof PaymentIntent && $intent->status === 'succeeded' ? $intent : null;
    }

    public function createCustomer(array $params): Customer
    {
        $this->ensureConfigured();
        return Customer::create($params);
    }

    public function hasUsableWebhookSecret(): bool
    {
        $secret = $this->settings->webhookSecret;
        return $secret !== null && !in_array($secret, ['whsec_YOUR_WEBHOOK_SECRET_HERE', 'whsec_test_local_dev'], true);
    }

    public function constructWebhookEvent(string $payload, string $signature): Event
    {
        $this->ensureConfigured();
        return Webhook::constructEvent($payload, $signature, (string) $this->settings->webhookSecret);
    }

    public function ensureConfigured(): void
    {
        if (!$this->settings->isConfigured()) {
            throw new DomainException('Clé Stripe non configurée', 500);
        }
        Stripe::setApiKey((string) $this->settings->secretKey);
    }
}

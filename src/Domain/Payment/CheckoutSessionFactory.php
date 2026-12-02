<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Customer\CustomerRepository;
use App\Domain\Shared\DomainException;
use App\Infrastructure\Stripe\StripeGateway;
use Stripe\Exception\InvalidRequestException;

final class CheckoutSessionFactory
{
    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly CustomerRepository $customers,
        private readonly string $frontendUrl,
    ) {}

    public function create(array $order, string $paymentType, array $metadata, string $cancelPath): string
    {
        $cents = PaymentAmountPolicy::cents(PaymentAmountPolicy::dueAmount($order, $paymentType));
        if ($cents <= 0) {
            throw new DomainException('Aucun montant à payer pour cette commande', 409);
        }
        $this->stripe->ensureConfigured();
        $customerId = (int) $order['customer_id'];
        $metadata = ['order_id' => (int) $order['id'], 'order_number' => (string) $order['order_number'], 'customer_id' => $customerId, 'payment_type' => $paymentType] + $metadata;
        $label = self::label($order, $paymentType);
        $params = [
            'mode' => 'payment',
            'client_reference_id' => (string) $order['id'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => ['currency' => PaymentAmountPolicy::CURRENCY, 'unit_amount' => $cents, 'product_data' => ['name' => $label]],
            ]],
            'payment_intent_data' => ['metadata' => $metadata, 'description' => 'ArchiMeuble - ' . $label],
            'metadata' => $metadata,
            'locale' => 'fr',
            'success_url' => $this->frontendUrl . '/paiement/confirmation?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $this->frontendUrl . $cancelPath,
        ];
        try {
            $session = $this->stripe->createCheckoutSession(['customer' => $this->stripeCustomerId($customerId, false)] + $params);
        } catch (InvalidRequestException $e) {
            if ($e->getStripeParam() !== 'customer') {
                throw $e;
            }
            $session = $this->stripe->createCheckoutSession(['customer' => $this->stripeCustomerId($customerId, true)] + $params);
        }
        if (!is_string($session->url) || !str_starts_with($session->url, 'https://')) {
            throw new DomainException('Page de paiement Stripe indisponible', 502);
        }
        return $session->url;
    }

    private static function label(array $order, string $paymentType): string
    {
        $number = (string) $order['order_number'];
        $percentage = is_numeric($order['deposit_percentage'] ?? null) ? round((float) $order['deposit_percentage'], 2) : 0.0;
        return match ($paymentType) {
            'deposit' => ($percentage > 0 ? 'Acompte (' . $percentage . ' %)' : 'Acompte') . ' - commande ' . $number,
            'balance' => 'Solde - commande ' . $number,
            default => 'Commande ' . $number,
        };
    }

    private function stripeCustomerId(int $customerId, bool $replaceStored): string
    {
        $customer = $this->customers->findRawById($customerId);
        if ($customer === null) {
            throw new DomainException('Client introuvable', 500);
        }
        $stripeCustomerId = $customer['stripe_customer_id'] ?? null;
        if (!$replaceStored && is_string($stripeCustomerId) && $stripeCustomerId !== '') {
            return $stripeCustomerId;
        }
        $details = array_filter([
            'email' => $customer['email'] ?? null,
            'name' => trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')),
            'phone' => $customer['phone'] ?? null,
        ], static fn(mixed $value): bool => is_string($value) && $value !== '');
        $stripeCustomer = $this->stripe->createCustomer($details + ['metadata' => ['customer_id' => $customerId]]);
        $this->customers->updateStripeCustomerId($customerId, $stripeCustomer->id);
        return $stripeCustomer->id;
    }
}

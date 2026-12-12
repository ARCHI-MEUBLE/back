<?php

declare(strict_types=1);

namespace App\Domain\Payment;

final class PaymentTargetResolver
{
    public const COLUMNS = [
        'full' => ['stripe_payment_intent_id', 'payment_status'],
        'deposit' => ['deposit_stripe_intent_id', 'deposit_payment_status'],
        'balance' => ['balance_stripe_intent_id', 'balance_payment_status'],
    ];

    public static function validType(mixed $type): ?string
    {
        return is_string($type) && isset(self::COLUMNS[$type]) ? $type : null;
    }

    public static function typeFor(array $order, ?string $requestedType): ?string
    {
        if (in_array($order['payment_status'] ?? null, ['paid', 'refunded'], true) || ($order['status'] ?? null) === 'cancelled') {
            return null;
        }
        $types = $requestedType !== null ? [$requestedType] : (($order['payment_strategy'] ?? 'full') === 'deposit' ? ['deposit', 'balance', 'full'] : ['full', 'deposit', 'balance']);
        foreach ($types as $type) {
            if (($order[self::COLUMNS[$type][1]] ?? null) === 'paid' || ($type === 'balance' && ($order['deposit_payment_status'] ?? null) !== 'paid')) {
                continue;
            }
            if (PaymentAmountPolicy::cents(PaymentAmountPolicy::dueAmount($order, $type)) > 0) {
                return $type;
            }
        }
        return null;
    }
}

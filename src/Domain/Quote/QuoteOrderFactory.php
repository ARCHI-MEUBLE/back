<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Db\Connection;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Payment\PaymentStrategyRepository;
use App\Lib\Json;

final class QuoteOrderFactory
{
    public function __construct(
        private readonly Connection $db,
        private readonly CustomerRepository $customers,
    ) {}

    public function create(array $quote, array $snapshot, array $request, array $data, string $acceptedOn): array
    {
        $customerId = $this->customerId($request, $data);
        $config = is_array($snapshot['config'] ?? null) ? $snapshot['config'] : ['name' => $quote['furniture_name']];
        $price = round((float) $quote['price'], 2);
        $shipping = round((float) $quote['shipping_amount'], 2);
        $total = round((float) $quote['total_ttc'], 2);
        $percentage = (float) $quote['deposit_percentage'];
        [$deposit, $remaining] = $percentage > 0 ? PaymentStrategyRepository::split($total, $percentage) : [null, null];
        $estimate = is_numeric($request['estimated_price'] ?? null) ? (float) $request['estimated_price'] : null;
        $configuratorId = (string) ($quote['configurator_id'] ?? '');
        $configId = $this->db->insertReturningId(
            "INSERT INTO configurations (user_id, template_id, config_string, prompt, price, status, price_includes_delivery, price_adjusted, price_note)
             VALUES (?, ?, ?, ?, ?, 'en_commande', CAST(? AS BOOLEAN), CAST(? AS BOOLEAN), ?) RETURNING id",
            [(string) $customerId, ctype_digit($configuratorId) ? (int) $configuratorId : null, Json::encode($config), (string) ($snapshot['prompt'] ?? ''), $price,
                $shipping <= 0 ? 'true' : 'false', $estimate === null || abs($estimate - $price) >= 0.01 ? 'true' : 'false', 'Devis ' . $quote['number']],
        );
        $orderNumber = 'ORD-' . substr($acceptedOn, 0, 4) . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        $orderId = $this->db->insertReturningId(
            "INSERT INTO orders (customer_id, order_number, total_amount, shipping_amount, shipping_address, billing_address, payment_method, payment_status, status,
                admin_notes, payment_strategy, deposit_percentage, deposit_amount, remaining_amount)
             VALUES (?, ?, ?, ?, ?, ?, 'card', 'pending', 'pending', ?, ?, ?, ?, ?) RETURNING id",
            [$customerId, $orderNumber, $total, $shipping, $data['shipping_address'] ?? $data['billing_address'], $data['billing_address'],
                sprintf('Devis %s accepté en ligne le %s par « %s »', $quote['number'], date('d/m/Y', (int) strtotime($acceptedOn)), $data['signature']),
                $percentage > 0 ? 'deposit' : 'full', $percentage, $deposit, $remaining],
        );
        $this->db->execute(
            "INSERT INTO order_items (order_id, configuration_id, prompt, config_data, quantity, unit_price, total_price, production_status) VALUES (?, ?, ?, ?, 1, ?, ?, 'pending')",
            [$orderId, $configId, (string) ($snapshot['prompt'] ?? ''), Json::encode($config), $price, $price],
        );
        return ['order_id' => $orderId, 'order_number' => $orderNumber, 'customer_id' => $customerId, 'payment_type' => $percentage > 0 ? 'deposit' : 'full'];
    }

    private function customerId(array $request, array $data): int
    {
        $email = strtolower(trim((string) $request['email']));
        $existing = $this->customers->findAuthRowByEmail($email);
        $id = $existing !== null ? (int) $existing['id'] : $this->customers->createPasswordless($email, $data['first_name'], $data['last_name']);
        $this->db->execute(
            "UPDATE customers SET phone = COALESCE(NULLIF(phone, ''), ?), first_name = COALESCE(NULLIF(first_name, ''), ?), last_name = COALESCE(NULLIF(last_name, ''), ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            [$data['phone'] ?? (($request['phone'] ?? '') !== '' ? $request['phone'] : null), $data['first_name'], $data['last_name'], $id],
        );
        return $id;
    }
}

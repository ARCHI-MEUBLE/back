<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Db\Connection;
use App\Domain\Cart\CartShipping;
use App\Domain\Configuration\ConfigurationShareRepository;
use App\Domain\Configuration\ShareCode;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Invoice\InvoiceLines;
use App\Domain\Pricing\FurniturePricing;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Lib\Json;
use Throwable;

final class OrderFromShareService
{
    public function __construct(
        private readonly Connection $db,
        private readonly ConfigurationShareRepository $shares,
        private readonly CustomerRepository $customers,
        private readonly FurniturePricing $pricing,
        private readonly CartShipping $shipping,
    ) {}

    public static function code(string $input): string
    {
        $input = trim($input);
        return preg_match('/[?&]partage=([A-Za-z0-9]+)/', $input, $match) === 1 ? $match[1] : $input;
    }

    public function preview(string $input): array
    {
        $share = $this->share($input);
        $config = $share['config_data'];
        $name = $this->modelName($share['configurator_id']);
        return [
            'code' => $share['code'],
            'name' => $name,
            'designation' => InvoiceLines::furniture(['name' => $name] + $config),
            'installation' => OrderLines::installationSuffix($config) !== '',
            'price' => $this->estimate($config),
            'shipping' => $this->shipping->furniture($config),
        ];
    }

    public function create(array $input, string $adminEmail): array
    {
        $data = OrderFromShareInput::validate($input);
        $share = $this->share($data['share']);
        $estimate = $this->estimate($share['config_data']);
        $price = $data['price'] ?? $estimate;
        if ($price === null || $price <= 0) {
            throw new DomainException('Prix du meuble introuvable : saisissez-le.');
        }
        $price = round($price, 2);
        $config = ['name' => $data['furniture_name'] ?? $this->modelName($share['configurator_id'])] + $share['config_data'];
        $shipping = $data['delivery_included'] ? 0.0 : $this->shipping->furniture($config);
        $total = round($price + $shipping, 2);
        $adjusted = $estimate === null || abs($price - $estimate) >= 0.01;
        $note = $data['price_note'] ?? null;
        return $this->db->transaction(function (Connection $db) use ($data, $share, $config, $price, $shipping, $total, $adjusted, $note, $adminEmail): array {
            $customerId = $this->customerId($data);
            $configId = $db->insertReturningId(
                "INSERT INTO configurations (user_id, template_id, config_string, prompt, price, status, price_includes_delivery, price_adjusted, price_note)
                 VALUES (?, ?, ?, ?, ?, 'en_commande', CAST(? AS BOOLEAN), CAST(? AS BOOLEAN), ?) RETURNING id",
                [(string) $customerId, ctype_digit($share['configurator_id']) ? (int) $share['configurator_id'] : null, Json::encode($config), $share['prompt'], $price, $data['delivery_included'] ? 'true' : 'false', $adjusted ? 'true' : 'false', $note],
            );
            $orderNumber = 'ORD-' . date('Y') . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
            $orderId = $db->insertReturningId(
                "INSERT INTO orders (customer_id, order_number, total_amount, shipping_amount, shipping_address, billing_address, payment_method, payment_status, status, notes, admin_notes)
                 VALUES (?, ?, ?, ?, ?, ?, 'card', 'pending', 'pending', ?, ?) RETURNING id",
                [$customerId, $orderNumber, $total, $shipping, $data['shipping_address'] ?? $data['billing_address'], $data['billing_address'], $data['notes'] ?? null,
                    "Créée par {$adminEmail} depuis la demande {$share['code']}" . ($note !== null ? " · prix : {$note}" : '')],
            );
            $db->execute(
                "INSERT INTO order_items (order_id, configuration_id, prompt, config_data, quantity, unit_price, total_price, production_status) VALUES (?, ?, ?, ?, 1, ?, ?, 'pending')",
                [$orderId, $configId, $share['prompt'], Json::encode($config), $price, $price],
            );
            return ['order_id' => $orderId, 'order_number' => $orderNumber, 'customer_id' => $customerId, 'configuration_id' => $configId, 'price' => $price, 'shipping_amount' => $shipping, 'total_amount' => $total];
        });
    }

    private function customerId(array $data): int
    {
        $existing = $this->customers->findAuthRowByEmail($data['email']);
        $id = $existing !== null ? (int) $existing['id'] : $this->customers->createPasswordless($data['email'], $data['first_name'], $data['last_name']);
        $this->db->execute(
            "UPDATE customers SET phone = COALESCE(NULLIF(phone, ''), ?), first_name = COALESCE(NULLIF(first_name, ''), ?), last_name = COALESCE(NULLIF(last_name, ''), ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            [$data['phone'] ?? null, $data['first_name'], $data['last_name'], $id],
        );
        return $id;
    }

    private function share(string $input): array
    {
        $code = self::code($input);
        $share = ShareCode::isValid($code) ? $this->shares->open($code) : null;
        if ($share === null || !FurniturePricing::canEstimate($share['config_data'])) {
            throw new NotFoundException('Lien de meuble introuvable : collez le lien reçu dans l\'e-mail de demande (…?partage=XXXXXXXX).');
        }
        return $share;
    }

    private function estimate(array $config): ?float
    {
        try {
            return round((float) $this->pricing->estimate($config)['price'], 2);
        } catch (Throwable $e) {
            error_log('Order from share: price estimate failed: ' . $e->getMessage());
            return null;
        }
    }

    private function modelName(string $configuratorId): string
    {
        $name = ctype_digit($configuratorId) ? $this->db->scalar('SELECT name FROM models WHERE id = ?', [(int) $configuratorId]) : null;
        return is_string($name) && trim($name) !== '' ? trim($name) : 'Meuble sur mesure';
    }
}

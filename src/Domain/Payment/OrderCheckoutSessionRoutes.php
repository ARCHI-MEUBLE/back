<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Db\Connection;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\ForbiddenException;
use App\Http\Guard\CustomerGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Http\Session;

final class OrderCheckoutSessionRoutes
{
    public function __construct(
        private readonly Connection $db,
        private readonly CheckoutSessionFactory $sessions,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('stripe/checkout-session', [new CustomerGuard()])->post(null, fn(Request $r, Session $s): Response => $this->create($r, (int) $s->customerId()));
    }

    private function create(Request $r, int $customerId): Response
    {
        $data = $r->jsonOrEmpty();
        $orderId = isset($data['order_id']) && is_numeric($data['order_id']) ? (int) $data['order_id'] : 0;
        if ($orderId <= 0) {
            throw new DomainException('ID de commande manquant');
        }
        $order = $this->db->queryOne('SELECT * FROM orders WHERE id = ? AND customer_id = ?', [$orderId, $customerId]);
        if ($order === null) {
            throw new ForbiddenException('Accès interdit');
        }
        $type = PaymentTargetResolver::typeFor($order, PaymentTargetResolver::validType($data['payment_type'] ?? null));
        if ($type === null) {
            throw new DomainException('Aucun paiement en attente pour cette commande', 409);
        }
        $url = $this->sessions->create($order, $type, ['source' => 'checkout'], '/checkout?order_id=' . $orderId . '&annule=1');
        return Response::json(['success' => true, 'url' => $url]);
    }
}

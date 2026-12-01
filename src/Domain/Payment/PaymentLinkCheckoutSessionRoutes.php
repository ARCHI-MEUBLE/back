<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Db\Connection;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Http\ErrorStyle;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;

final class PaymentLinkCheckoutSessionRoutes
{
    public function __construct(
        private readonly PaymentLinkRepository $links,
        private readonly Connection $db,
        private readonly CheckoutSessionFactory $sessions,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('payment-link/checkout-session', errorStyle: ErrorStyle::Success)->post(null, fn(Request $r): Response => $this->create($r));
    }

    private function create(Request $r): Response
    {
        $token = $r->jsonOrEmpty()['token'] ?? null;
        $token = is_string($token) ? trim($token) : '';
        if ($token === '') {
            throw new DomainException('Token manquant');
        }
        $validation = $this->links->validateLink($token);
        $link = $validation['link'];
        if ($validation['valid'] !== true || !is_array($link)) {
            throw new DomainException((string) $validation['message']);
        }
        $order = $this->db->queryOne('SELECT * FROM orders WHERE id = ?', [(int) $link['order_id']]);
        if ($order === null) {
            throw new NotFoundException('Commande introuvable');
        }
        $this->links->markAsAccessed($token);
        $url = $this->sessions->create(
            $order,
            (string) ($link['payment_type'] ?? 'full'),
            ['payment_link_token' => $token, 'source' => 'payment_link'],
            '/paiement/' . rawurlencode($token) . '?annule=1',
        );
        return Response::json(['success' => true, 'data' => ['url' => $url]]);
    }
}

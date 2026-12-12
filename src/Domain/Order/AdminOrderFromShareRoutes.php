<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Notification\AdminNotificationRepository;
use App\Http\Guard\AdminGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Http\Session;

final class AdminOrderFromShareRoutes
{
    public function __construct(
        private readonly OrderFromShareService $service,
        private readonly AdminNotificationRepository $adminNotifications,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('admin/orders/from-share', [new AdminGuard()])
            ->get(null, fn(Request $r): Response => Response::json(['success' => true, 'furniture' => $this->service->preview($r->queryString('share') ?? '')]))
            ->post(null, fn(Request $r, Session $s): Response => $this->create($r->json(), (string) $s->string('admin_email')));
    }

    private function create(array $input, string $adminEmail): Response
    {
        $order = $this->service->create($input, $adminEmail);
        $this->adminNotifications->notifyAllAdmins('new_order', "Nouvelle commande #{$order['order_number']} créée depuis une demande", $order['order_id']);
        return Response::json(['success' => true, 'order' => $order], 201);
    }
}

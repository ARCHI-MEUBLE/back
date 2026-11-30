<?php

declare(strict_types=1);

namespace App;

use App\Config\Settings;
use App\Db\Connection;
use App\Domain\Cart\CartRepository;
use App\Domain\Cart\CartShipping;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Facade\FacadePriceCalculator;
use App\Domain\Handle\HandleModelRepository;
use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\Notification\NotificationRepository;
use App\Domain\Configuration\ConfigurationShareRepository;
use App\Domain\Email\AdminEmailLogRoutes;
use App\Domain\Email\EmailLogRepository;
use App\Domain\Order\AdminOrderFromConfigRoutes;
use App\Domain\Order\AdminOrderFromShareRoutes;
use App\Domain\Order\OrderFromShareService;
use App\Domain\Order\AdminOrderRoutes;
use App\Domain\Order\OrderCreateRoutes;
use App\Domain\Order\OrderCreationRepository;
use App\Domain\Order\OrderCreationService;
use App\Domain\Order\OrderDeleteRoutes;
use App\Domain\Order\OrderListRoutes;
use App\Domain\Order\OrderRepository;
use App\Domain\Order\OrderSendConfirmationRoutes;
use App\Domain\Order\OrderValidateRoutes;
use App\Domain\Pricing\FurniturePricing;
use App\Domain\Pricing\PricingConfigRepository;
use App\Http\RouteCollection;
use App\Infrastructure\Mail\EmailGatewayFactory;

final class OrderRouteRegistry
{
    public static function register(RouteCollection $routes, Settings $settings, Connection $db): void
    {
        $orders = new OrderRepository($db);
        $customers = new CustomerRepository($db);
        $mail = EmailGatewayFactory::create($settings, $db);
        $pricing = new FurniturePricing(new PricingConfigRepository($db), new HandleModelRepository($db));
        $shipping = new CartShipping($pricing);
        $creation = new OrderCreationService(
            $db,
            new OrderCreationRepository($db, new CartRepository($db)),
            $customers,
            new FacadePriceCalculator($db),
            $shipping,
        );
        (new OrderCreateRoutes($creation, new AdminNotificationRepository($db)))->register($routes);
        (new OrderListRoutes($orders))->register($routes);
        (new OrderDeleteRoutes($orders))->register($routes);
        (new OrderValidateRoutes($db))->register($routes);
        (new OrderSendConfirmationRoutes($orders, $db, $mail))->register($routes);
        (new AdminOrderRoutes($orders, $customers, $db, new NotificationRepository($db), $mail))->register($routes);
        (new AdminOrderFromConfigRoutes($db, new AdminNotificationRepository($db), $shipping))->register($routes);
        $fromShare = new OrderFromShareService($db, new ConfigurationShareRepository($db), $customers, $pricing, $shipping);
        (new AdminOrderFromShareRoutes($fromShare, new AdminNotificationRepository($db)))->register($routes);
        (new AdminEmailLogRoutes(new EmailLogRepository($db)))->register($routes);
    }
}

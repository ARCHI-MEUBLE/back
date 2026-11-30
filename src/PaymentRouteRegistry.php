<?php

declare(strict_types=1);

namespace App;

use App\Config\Settings;
use App\Db\Connection;
use App\Domain\Cart\CartRepository;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Invoice\AdminInvoiceRoutes;
use App\Domain\Invoice\InvoiceIssuer;
use App\Domain\Invoice\InvoiceLines;
use App\Domain\Invoice\InvoiceRepository;
use App\Domain\Invoice\InvoiceSettingsRepository;
use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\Notification\NotificationRepository;
use App\Domain\Order\OrderLines;
use App\Domain\Order\OrderRepository;
use App\Domain\Payment\AdminGeneratePaymentLinkRoutes;
use App\Domain\Payment\AdminPaymentLinksRoutes;
use App\Domain\Payment\ExportPaymentsRoutes;
use App\Domain\Payment\OrderInvoiceRoutes;
use App\Domain\Payment\OrderPaymentConfirmedRoutes;
use App\Domain\Payment\OrderPaymentIntentRoutes;
use App\Domain\Payment\PaymentAmountPolicy;
use App\Domain\Payment\PaymentAnalyticsRepository;
use App\Domain\Payment\PaymentAnalyticsRoutes;
use App\Domain\Payment\PaymentConfirmationService;
use App\Domain\Payment\PaymentFailedHandler;
use App\Domain\Payment\PaymentLinkCreateIntentRoutes;
use App\Domain\Payment\PaymentLinkDownloadInvoiceRoutes;
use App\Domain\Payment\PaymentLinkPublicRoutes;
use App\Domain\Payment\PaymentLinkRepository;
use App\Domain\Payment\PaymentLinkVerifyRoutes;
use App\Domain\Payment\PaymentRefundHandler;
use App\Domain\Payment\PaymentStrategyRepository;
use App\Domain\Payment\PaymentStrategyRoutes;
use App\Domain\Payment\PaymentSucceededHandler;
use App\Domain\Payment\PaymentTargetResolver;
use App\Domain\Payment\RecentTransactionsRoutes;
use App\Domain\Payment\StripeCreatePaymentIntentRoutes;
use App\Domain\Payment\StripeWebhookRoutes;
use App\Domain\Payment\SyncPaymentStatusRoutes;
use App\Http\RouteCollection;
use App\Infrastructure\Invoice\FpdfInvoiceRenderer;
use App\Infrastructure\Mail\EmailGatewayFactory;
use App\Infrastructure\Stripe\StripeGateway;
use App\Lib\Logger;
use App\Lib\SystemClock;

final class PaymentRouteRegistry
{
    public static function register(RouteCollection $routes, Settings $settings, Connection $db, Logger $logger): void
    {
        $stripe = new StripeGateway($settings->stripe);
        $customers = new CustomerRepository($db);
        $orders = new OrderRepository($db);
        $lines = new OrderLines($orders);
        $mail = EmailGatewayFactory::create($settings, $db);
        $links = new PaymentLinkRepository($db);
        $amounts = new PaymentAmountPolicy($links);
        $targets = new PaymentTargetResolver($db);
        $adminNotifications = new AdminNotificationRepository($db);
        $invoices = new InvoiceRepository($db);
        $invoiceSettings = new InvoiceSettingsRepository($db);
        $issuer = new InvoiceIssuer($invoices, $invoiceSettings, $orders, $customers, new InvoiceLines($orders), new FpdfInvoiceRenderer(), new SystemClock());
        $confirmation = new PaymentConfirmationService(
            $db,
            $orders,
            $customers,
            new CartRepository($db),
            $adminNotifications,
            $mail,
            $issuer,
            $links,
            $amounts,
            $lines,
        );
        (new AdminInvoiceRoutes($invoices, $invoiceSettings, $issuer, new SystemClock()))->register($routes);
        (new PaymentStrategyRoutes(new PaymentStrategyRepository($db)))->register($routes);
        (new PaymentAnalyticsRoutes(new PaymentAnalyticsRepository($db)))->register($routes);
        (new RecentTransactionsRoutes($db))->register($routes);
        (new ExportPaymentsRoutes($db))->register($routes);
        (new SyncPaymentStatusRoutes($db, $stripe, $confirmation))->register($routes);
        (new OrderPaymentIntentRoutes($db, $stripe, $targets))->register($routes);
        (new OrderPaymentConfirmedRoutes($db, $stripe, $confirmation))->register($routes);
        (new StripeCreatePaymentIntentRoutes($stripe, $customers, $db, $targets))->register($routes);
        (new PaymentLinkPublicRoutes($links))->register($routes);
        (new PaymentLinkCreateIntentRoutes($links, $stripe, $db))->register($routes);
        (new PaymentLinkDownloadInvoiceRoutes($orders, $invoices, $issuer, $stripe))->register($routes);
        (new OrderInvoiceRoutes($orders, $invoices, $issuer))->register($routes);
        (new AdminGeneratePaymentLinkRoutes($links, $db, new NotificationRepository($db), $mail, $lines, $settings->frontendUrl))->register($routes);
        (new AdminPaymentLinksRoutes($links, $settings->frontendUrl))->register($routes);
        (new PaymentLinkVerifyRoutes($db, $stripe, $confirmation))->register($routes);
        $failed = new PaymentFailedHandler($db, $orders, $customers, $adminNotifications, $mail);
        (new StripeWebhookRoutes($stripe, $logger, new PaymentSucceededHandler($confirmation), $failed, new PaymentRefundHandler($db, $adminNotifications, $issuer)))->register($routes);
    }
}

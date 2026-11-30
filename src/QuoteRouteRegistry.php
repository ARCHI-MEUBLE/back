<?php

declare(strict_types=1);

namespace App;

use App\Config\Settings;
use App\Db\Connection;
use App\Domain\Cart\CartShipping;
use App\Domain\Configuration\ConfigurationShareRepository;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Handle\HandleModelRepository;
use App\Domain\Invoice\InvoiceRepository;
use App\Domain\Invoice\InvoiceSettingsRepository;
use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\Payment\PaymentLinkRepository;
use App\Domain\Payment\PaymentStrategyRepository;
use App\Domain\Pricing\FurniturePricing;
use App\Domain\Pricing\PricingConfigRepository;
use App\Domain\Quote\AdminQuoteRoutes;
use App\Domain\Quote\PublicQuoteRoutes;
use App\Domain\Quote\QuoteAcceptance;
use App\Domain\Quote\QuoteDraft;
use App\Domain\Quote\QuoteIssuer;
use App\Domain\Quote\QuoteOrderFactory;
use App\Domain\Quote\QuotePublicView;
use App\Domain\Quote\QuoteRepository;
use App\Domain\Quote\QuoteRequestActions;
use App\Domain\Quote\QuoteRequestDetails;
use App\Domain\QuoteRequest\QuoteRequestEventRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Http\RouteCollection;
use App\Infrastructure\Invoice\FpdfQuoteRenderer;
use App\Infrastructure\Mail\EmailGatewayFactory;
use App\Infrastructure\RateLimit\RateLimiter;
use App\Infrastructure\RateLimit\Throttle;
use App\Lib\SystemClock;

final class QuoteRouteRegistry
{
    public static function register(RouteCollection $routes, Settings $settings, Connection $db): void
    {
        $clock = new SystemClock();
        $mailer = EmailGatewayFactory::quotes($settings, $db);
        $quotes = new QuoteRepository($db);
        $requests = new QuoteRequestRepository($db);
        $events = new QuoteRequestEventRepository($db);
        $invoiceSettings = new InvoiceSettingsRepository($db);
        $pricing = new FurniturePricing(new PricingConfigRepository($db), new HandleModelRepository($db));
        $drafts = new QuoteDraft($requests, new ConfigurationShareRepository($db), $invoiceSettings, new FpdfQuoteRenderer(), $clock);
        $acceptance = new QuoteAcceptance(
            $quotes,
            $requests,
            $events,
            new QuoteOrderFactory($db, new CustomerRepository($db)),
            new PaymentLinkRepository($db),
            new AdminNotificationRepository($db),
            $mailer,
            $clock,
        );
        (new AdminQuoteRoutes(
            new QuoteRequestDetails($db, $requests, $events, $quotes, new PaymentStrategyRepository($db), new CartShipping($pricing), $clock),
            new QuoteRequestActions($requests, $events, $quotes, $mailer, $settings->paths->uploadsDir . '/quote-requests'),
            new QuoteIssuer($drafts, $quotes, $requests, $events, $mailer, $clock),
            $drafts,
            $quotes,
        ))->register($routes);
        (new PublicQuoteRoutes(
            new QuotePublicView($db, $acceptance, $quotes, $requests, $events, new InvoiceRepository($db), $invoiceSettings, $clock),
            $acceptance,
            $quotes,
            new Throttle(new RateLimiter($db)),
        ))->register($routes);
    }
}

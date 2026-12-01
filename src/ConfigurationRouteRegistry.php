<?php

declare(strict_types=1);

namespace App;

use App\Config\Settings;
use App\Db\Connection;
use App\Domain\Configuration\AdminConfigurationPriceRoutes;
use App\Domain\Configuration\AdminConfigurationRoutes;
use App\Domain\Configuration\AdminConfigurationStatusRoutes;
use App\Domain\Configuration\ArModelRoutes;
use App\Domain\Configuration\ConfigurationApiRoutes;
use App\Domain\Configuration\ConfigurationDxfRoutes;
use App\Domain\Configuration\ConfigurationRepository;
use App\Domain\Configuration\ConfigurationRequestService;
use App\Domain\Configuration\ConfigurationSaveRoutes;
use App\Domain\Configuration\ConfigurationSaveService;
use App\Domain\Configuration\ConfigurationShareRepository;
use App\Domain\Configuration\ConfigurationShareRoutes;
use App\Domain\Configuration\ConfigurationShareService;
use App\Domain\Configuration\CustomerConfigurationRoutes;
use App\Domain\Configuration\GenerateRoutes;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Handle\HandleModelRepository;
use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\Pricing\FurniturePricing;
use App\Domain\Pricing\PricingConfigRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Http\RouteCollection;
use App\Infrastructure\Mail\EmailGatewayFactory;
use App\Infrastructure\Python\ProcOpenRunner;
use App\Infrastructure\RateLimit\RateLimiter;
use App\Infrastructure\RateLimit\Throttle;
use App\Lib\Logger;

final class ConfigurationRouteRegistry
{
    public static function register(RouteCollection $routes, Settings $settings, Connection $db, Logger $logger): void
    {
        $configurations = new ConfigurationRepository($db);
        (new ConfigurationApiRoutes($configurations))->register($routes);
        (new CustomerConfigurationRoutes($configurations))->register($routes);
        (new AdminConfigurationRoutes($configurations))->register($routes);
        (new AdminConfigurationStatusRoutes($configurations))->register($routes);
        (new AdminConfigurationPriceRoutes($configurations))->register($routes);
        (new ConfigurationDxfRoutes($db, $settings->rootDir))->register($routes);
        $mail = EmailGatewayFactory::create($settings, $db);
        $pricing = new FurniturePricing(new PricingConfigRepository($db), new HandleModelRepository($db));
        $saveService = new ConfigurationSaveService($configurations, new CustomerRepository($db), $mail, $pricing);
        (new ConfigurationSaveRoutes($saveService))->register($routes);
        $shares = new ConfigurationShareRepository($db);
        $throttle = new Throttle(new RateLimiter($db));
        (new ConfigurationShareRoutes(
            new ConfigurationShareService($shares, $throttle),
            new ConfigurationRequestService($shares, $mail, $throttle, $pricing, new QuoteRequestRepository($db), new AdminNotificationRepository($db), EmailGatewayFactory::quotes($settings, $db)),
        ))->register($routes);
        (new GenerateRoutes(
            new ProcOpenRunner(),
            $logger,
            $settings->paths->modelsDir,
            $settings->python->scriptPath,
            $settings->python->binary,
            $settings->python->timeoutSeconds,
            new Throttle(new RateLimiter($db)),
        ))->register($routes);
        (new ArModelRoutes(new RateLimiter($db), $logger, $settings->paths->modelsDir))->register($routes);
    }
}

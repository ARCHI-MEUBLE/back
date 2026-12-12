<?php

declare(strict_types=1);

namespace App;

use App\Config\Settings;
use App\Db\Connection;
use App\Domain\Asset\AdminImageUploadRoutes;
use App\Domain\Asset\Base64ImageUploadRoutes;
use App\Domain\Asset\TextureUploadRoutes;
use App\Domain\ContactRequest\ContactRequestRepository;
use App\Domain\ContactRequest\ContactRequestRoutes;
use App\Domain\ContactRequest\ContactRequestService;
use App\Domain\Facade\FacadeColorCatalog;
use App\Domain\Facade\FacadeColorRoutes;
use App\Domain\Facade\FacadeDrillingTypeRepository;
use App\Domain\Facade\FacadeDrillingTypeRoutes;
use App\Domain\Facade\FacadeDxfGenerator;
use App\Domain\Facade\FacadeDxfRoutes;
use App\Domain\Facade\FacadeMaterialRepository;
use App\Domain\Facade\FacadeMaterialRoutes;
use App\Domain\Facade\FacadePriceCalculator;
use App\Domain\Facade\FacadeRepository;
use App\Domain\Facade\FacadeRoutes;
use App\Domain\Facade\FacadeSettingRepository;
use App\Domain\Facade\FacadeSettingRoutes;
use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\QuoteRequest\QuoteRequestRoutes;
use App\Domain\QuoteRequest\QuoteRequestService;
use App\Http\RouteCollection;
use App\Infrastructure\Mail\EmailGatewayFactory;
use App\Infrastructure\RateLimit\RateLimiter;
use App\Infrastructure\RateLimit\Throttle;

final class CommerceRouteRegistry
{
    public static function register(RouteCollection $routes, Settings $settings, Connection $db): void
    {
        $mail = EmailGatewayFactory::create($settings, $db);
        $throttle = new Throttle(new RateLimiter($db));
        (new FacadeMaterialRoutes(new FacadeMaterialRepository($db)))->register($routes);
        (new FacadeColorRoutes(new FacadeColorCatalog($db), new FacadePriceCalculator($db)))->register($routes);
        (new FacadeDrillingTypeRoutes(new FacadeDrillingTypeRepository($db)))->register($routes);
        (new FacadeRoutes(new FacadeRepository($db)))->register($routes);
        (new FacadeSettingRoutes(new FacadeSettingRepository($db)))->register($routes);
        (new FacadeDxfRoutes($db, new FacadeDxfGenerator($settings->rootDir . '/templates/dxf')))->register($routes);
        (new QuoteRequestRoutes(new QuoteRequestService(
            new QuoteRequestRepository($db),
            new AdminNotificationRepository($db),
            $mail,
            $settings->paths->uploadsDir . '/quote-requests',
            $throttle,
        )))->register($routes);
        (new ContactRequestRoutes(new ContactRequestService(
            new ContactRequestRepository($db),
            new AdminNotificationRepository($db),
            $mail,
            $throttle,
        )))->register($routes);
        (new Base64ImageUploadRoutes($settings->paths->uploadsDir . '/models'))->register($routes);
        (new AdminImageUploadRoutes('/data', $settings->paths->legacyUploadsDir))->register($routes);
        (new TextureUploadRoutes($settings->paths->texturesDir))->register($routes);
    }
}

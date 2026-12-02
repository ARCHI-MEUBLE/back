<?php

declare(strict_types=1);

namespace App\Domain\Facade;

use App\Http\ErrorStyle;
use App\Http\Response;
use App\Http\RouteCollection;

final class FacadeColorRoutes
{
    public function __construct(
        private readonly FacadeColorCatalog $colors,
        private readonly FacadePriceCalculator $prices,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('facade-colors', errorStyle: ErrorStyle::Success)
            ->get(null, fn(): Response => Response::json([
                'success' => true,
                'data' => $this->colors->active($this->prices->settings()['material_price_per_m2']),
            ]));
    }
}

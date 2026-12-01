<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\Invoice\AdminInvoiceRoutes;
use App\Domain\Shared\NotFoundException;
use App\Http\ErrorStyle;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Http\Session;
use App\Infrastructure\RateLimit\RateLimiter;
use App\Infrastructure\RateLimit\Throttle;

final class PublicQuoteRoutes
{
    public function __construct(
        private readonly QuotePublicView $view,
        private readonly QuoteAcceptance $acceptance,
        private readonly QuoteRepository $quotes,
        private readonly Throttle $throttle,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('quote/index', errorStyle: ErrorStyle::Success)
            ->get(null, fn(Request $r, Session $s): Response => Response::json(['success' => true] + $this->view->show(self::token($r->queryString('token')), $s->isAdmin())));
        $routes->script('quote/pdf')->get(null, function (Request $r): Response {
            $quote = $this->acceptance->open(self::token($r->queryString('token')));
            $pdf = $this->quotes->pdf((int) $quote['id']);
            return AdminQuoteRoutes::pdf((string) base64_decode((string) ($pdf['pdf_base64'] ?? ''), true), $quote['number'] . '.pdf');
        });
        $routes->script('quote/invoice')->get(null, function (Request $r): Response {
            $invoice = $this->view->invoiceFor(self::token($r->queryString('token')), $r->queryInt('id') ?? 0);
            if ($invoice === null) {
                throw new NotFoundException('Facture introuvable');
            }
            return AdminInvoiceRoutes::pdf($invoice);
        });
        $routes->script('quote/accept', errorStyle: ErrorStyle::Success)->post(null, function (Request $r): Response {
            $input = $this->guarded($r);
            return Response::json(['success' => true] + $this->acceptance->accept(self::token($input['token'] ?? null), $input, RateLimiter::clientIp($_SERVER)));
        });
        $routes->script('quote/decline', errorStyle: ErrorStyle::Success)->post(null, function (Request $r): Response {
            $input = $this->guarded($r);
            $this->acceptance->decline(self::token($input['token'] ?? null), $input);
            return Response::json(['success' => true]);
        });
        $routes->script('quote/change', errorStyle: ErrorStyle::Success)->post(null, function (Request $r): Response {
            $input = $this->guarded($r);
            $this->acceptance->requestChange(self::token($input['token'] ?? null), $input);
            return Response::json(['success' => true]);
        });
    }

    private function guarded(Request $r): array
    {
        $this->throttle->consume(RateLimiter::clientIp($_SERVER), 'quote_public_ip', 20, 60);
        return $r->json();
    }

    private static function token(mixed $token): string
    {
        return is_string($token) ? trim($token) : '';
    }
}

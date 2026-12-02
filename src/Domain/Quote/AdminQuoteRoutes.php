<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Http\Guard\AdminGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Http\Session;

final class AdminQuoteRoutes
{
    public function __construct(
        private readonly QuoteRequestDetails $details,
        private readonly QuoteRequestActions $actions,
        private readonly QuoteIssuer $issuer,
        private readonly QuoteDraft $drafts,
        private readonly QuoteRepository $quotes,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $guards = [new AdminGuard()];
        $routes->script('admin/quote-requests', $guards)->get(null, fn(Request $r): Response => $this->requests($r));
        $routes->script('admin/quote-requests/action', $guards)->post(null, fn(Request $r, Session $s): Response => $this->action($r->json(), self::admin($s)));
        $routes->script('admin/quote-requests/delete', $guards)->post(null, function (Request $r): Response {
            $this->actions->delete(self::id($r->json()));
            return Response::json(['success' => true]);
        });
        $routes->script('admin/quotes', $guards)->post(null, fn(Request $r, Session $s): Response => Response::json(['success' => true] + $this->issuer->issue($r->json(), self::admin($s)), 201));
        $routes->script('admin/quotes/preview', $guards)->post(null, fn(Request $r): Response => self::pdf($this->drafts->previewPdf($r->json()), 'apercu-devis.pdf'));
        $routes->script('admin/quotes/resend', $guards)->post(null, fn(Request $r): Response => Response::json(['success' => true] + $this->issuer->resend(self::id($r->json()))));
        $routes->script('admin/quotes/download', $guards)->get(null, function (Request $r): Response {
            $quote = $this->quotes->pdf($r->queryInt('id') ?? 0);
            if ($quote === null) {
                throw new NotFoundException('Devis introuvable');
            }
            return self::pdf((string) base64_decode((string) $quote['pdf_base64'], true), $quote['number'] . '.pdf');
        });
    }

    public static function pdf(string $bytes, string $name): Response
    {
        if ($bytes === '') {
            throw new NotFoundException('PDF du devis introuvable');
        }
        return Response::text($bytes, 'application/pdf')
            ->withHeader('Content-Disposition', Response::disposition('inline', $name))
            ->withHeader('Cache-Control', 'private, no-store');
    }

    private function requests(Request $r): Response
    {
        $id = $r->queryInt('id');
        if ($id !== null) {
            return Response::json(['success' => true] + $this->details->detail($id));
        }
        $status = $r->queryString('status');
        if ($status !== null && !in_array($status, QuoteRequestRepository::STATUSES, true)) {
            throw new DomainException('Statut inconnu');
        }
        $limit = max(1, min(500, $r->queryInt('limit') ?? 200));
        return Response::json(['success' => true] + $this->details->list($status, $limit));
    }

    private function action(array $input, string $admin): Response
    {
        $action = is_string($input['action'] ?? null) ? $input['action'] : '';
        $text = is_scalar($input['text'] ?? null) ? (string) $input['text'] : '';
        $id = self::id($input);
        $result = $this->actions->apply($id, $action, $text, $admin);
        return Response::json(['success' => true] + $result + $this->details->detail($id));
    }

    private static function id(array $input): int
    {
        $id = is_numeric($input['id'] ?? null) ? (int) $input['id'] : 0;
        if ($id <= 0) {
            throw new DomainException('id requis');
        }
        return $id;
    }

    private static function admin(Session $s): string
    {
        return $s->string('admin_email') ?? 'admin';
    }
}

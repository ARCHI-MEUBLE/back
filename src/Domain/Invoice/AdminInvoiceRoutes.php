<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Http\Guard\AdminGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Lib\Clock;
use DateTimeZone;

final class AdminInvoiceRoutes
{
    private const PREFIXES = ['invoice_prefix' => 'factures', 'credit_note_prefix' => 'avoirs'];

    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceSettingsRepository $settings,
        private readonly InvoiceIssuer $issuer,
        private readonly Clock $clock,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('admin/invoices', [new AdminGuard()])
            ->get(null, fn(Request $r): Response => $this->list($r))
            ->post(null, fn(Request $r): Response => $this->issueMissing($r->json()));
        $routes->script('admin/invoices/download', [new AdminGuard()])
            ->get(null, fn(Request $r): Response => self::pdf($this->invoices->findWithPdf($r->queryInt('id') ?? 0)));
        $routes->script('admin/invoice-settings', [new AdminGuard()])
            ->get(null, fn(): Response => $this->settingsResponse($this->settings->get()))
            ->put(null, fn(Request $r): Response => $this->save($r->json()));
    }

    public static function pdf(?array $invoice): Response
    {
        if ($invoice === null) {
            throw new NotFoundException('Facture introuvable');
        }
        $bytes = base64_decode((string) $invoice['pdf_base64'], true);
        if ($bytes === false || $bytes === '') {
            throw new NotFoundException('PDF de la facture introuvable');
        }
        return Response::text($bytes, 'application/pdf')
            ->withHeader('Content-Disposition', Response::disposition('inline', $invoice['number'] . '.pdf'))
            ->withHeader('Cache-Control', 'private, no-store');
    }

    private function list(Request $r): Response
    {
        $orderId = $r->queryInt('order_id');
        if ($orderId !== null) {
            return Response::json(['success' => true, 'invoices' => $this->invoices->forOrder($orderId)]);
        }
        $year = $r->queryInt('year');
        $limit = max(1, min(500, $r->queryInt('limit') ?? 100));
        $offset = max(0, $r->queryInt('offset') ?? 0);
        return Response::json([
            'success' => true,
            'invoices' => $this->invoices->all($year, $limit, $offset),
            'total' => $this->invoices->count($year),
            'missing_settings' => InvoiceSettings::missing($this->settings->get()),
        ]);
    }

    private function issueMissing(array $data): Response
    {
        $orderId = is_numeric($data['order_id'] ?? null) ? (int) $data['order_id'] : 0;
        if ($orderId <= 0) {
            throw new DomainException('order_id requis');
        }
        $this->issuer->issueMissing($orderId);
        return Response::json(['success' => true, 'invoices' => $this->invoices->forOrder($orderId)]);
    }

    private function save(array $input): Response
    {
        $current = $this->settings->get();
        $next = InvoiceSettings::normalize($input);
        $errors = CompanyIds::errors($next);
        $locked = $this->lockedPrefixes($current);
        foreach (self::PREFIXES as $key => $label) {
            if ($locked[$key] && $next[$key] !== $current[$key]) {
                $errors[$key] = sprintf('Le préfixe des %s reste « %s » jusqu\'au 31 décembre : des %s ont déjà été émis avec ce préfixe cette année.', $label, $current[$key], $label);
            }
        }
        if ($errors !== []) {
            return Response::json(['success' => false, 'error' => implode(' ', $errors), 'errors' => $errors], 422);
        }
        return $this->settingsResponse($this->settings->save($next));
    }

    private function lockedPrefixes(array $settings): array
    {
        $year = (int) $this->clock->now()->setTimezone(new DateTimeZone('Europe/Paris'))->format('Y');
        $locked = [];
        foreach (array_keys(self::PREFIXES) as $key) {
            $locked[$key] = $this->invoices->countInSeries((string) $settings[$key], $year) > 0;
        }
        return $locked;
    }

    private function settingsResponse(array $settings): Response
    {
        return Response::json([
            'success' => true,
            'settings' => $settings,
            'missing' => InvoiceSettings::missing($settings),
            'locked_prefixes' => $this->lockedPrefixes($settings),
        ]);
    }
}

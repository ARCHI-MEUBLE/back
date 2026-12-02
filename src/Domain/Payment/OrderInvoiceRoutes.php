<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Invoice\AdminInvoiceRoutes;
use App\Domain\Invoice\InvoiceIssuer;
use App\Domain\Invoice\InvoiceRepository;
use App\Domain\Order\OrderRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\ForbiddenException;
use App\Domain\Shared\NotFoundException;
use App\Domain\Shared\UnauthorizedException;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Http\Session;

final class OrderInvoiceRoutes
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceIssuer $issuer,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('orders/invoice')->get(null, fn(Request $r, Session $s): Response => $this->show($r, $s));
    }

    private function show(Request $r, Session $s): Response
    {
        $isClient = $s->customerId() !== null;
        $isAdmin = $s->isAdmin();
        if (!$isClient && !$isAdmin) {
            throw new UnauthorizedException('Non authentifié');
        }
        $id = $r->queryString('id');
        if ($id === null) {
            throw new DomainException('ID de commande requis');
        }
        $orderId = (int) $id;
        $order = $this->orders->findById($orderId);
        if ($order === null) {
            throw new NotFoundException('Commande introuvable');
        }
        if ($isClient && !$isAdmin && (int) $order['customer_id'] !== (int) $s->customerId()) {
            throw new ForbiddenException('Accès refusé');
        }
        $invoices = $this->invoices->forOrder($orderId);
        if ($invoices === []) {
            $this->issuer->issueMissing($orderId);
            $invoices = $this->invoices->forOrder($orderId);
        }
        if ($invoices === []) {
            throw new DomainException('La commande doit être payée pour générer une facture');
        }
        $requested = $r->queryInt('invoice_id');
        $matching = array_values(array_filter($invoices, static fn(array $invoice): bool => (int) $invoice['id'] === $requested));
        $invoice = $matching[0] ?? $invoices[count($invoices) - 1];
        if ($r->queryString('download') === 'true') {
            return AdminInvoiceRoutes::pdf($this->invoices->findWithPdf((int) $invoice['id']));
        }
        return Response::json([
            'success' => true,
            'invoice_number' => $invoice['number'],
            'filename' => $invoice['number'] . '.pdf',
            'download_url' => "/backend/api/orders/invoice.php?id={$orderId}&invoice_id={$invoice['id']}&download=true",
            'invoices' => array_map(static fn(array $row): array => [
                'id' => (int) $row['id'],
                'number' => $row['number'],
                'kind' => $row['kind'],
                'total_ttc' => $row['total_ttc'],
                'issued_at' => $row['issued_at'],
                'download_url' => "/backend/api/orders/invoice.php?id={$orderId}&invoice_id={$row['id']}&download=true",
            ], $invoices),
        ]);
    }
}

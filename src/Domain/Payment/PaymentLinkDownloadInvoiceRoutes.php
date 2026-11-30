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
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Http\Session;
use App\Infrastructure\Stripe\StripeGateway;

final class PaymentLinkDownloadInvoiceRoutes
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly InvoiceRepository $invoices,
        private readonly InvoiceIssuer $issuer,
        private readonly StripeGateway $stripe,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('payment-link/download-invoice')->get(null, fn(Request $r, Session $s): Response => $this->download($r, $s));
    }

    private function download(Request $r, Session $s): Response
    {
        $intentId = $r->queryString('payment_intent_id');
        if ($intentId === null) {
            throw new DomainException('payment_intent_id requis');
        }
        $payment = $this->orders->findPaymentByIntentId($intentId);
        if ($payment === null) {
            throw new NotFoundException('Commande introuvable');
        }
        $order = $payment['order'];
        $this->assertCanDownload($r, $s, $order, $intentId);
        $invoice = $this->issuer->issueForPayment((int) $order['id'], $payment['payment_type']);
        if ($invoice === null) {
            throw new DomainException('La commande doit être payée pour télécharger la facture');
        }
        return AdminInvoiceRoutes::pdf($this->invoices->findWithPdf((int) $invoice['id']));
    }

    private function assertCanDownload(Request $r, Session $s, array $order, string $intentId): void
    {
        if ($s->isAdmin() || ($s->customerId() !== null && (int) $order['customer_id'] === $s->customerId())) {
            return;
        }
        $secret = $r->queryString('payment_intent_client_secret') ?? '';
        if (!str_starts_with($secret, $intentId . '_secret_')) {
            throw new ForbiddenException('Accès refusé à cette facture');
        }
        $this->stripe->ensureConfigured();
        if (!hash_equals((string) $this->stripe->retrievePaymentIntent($intentId)->client_secret, $secret)) {
            throw new ForbiddenException('Accès refusé à cette facture');
        }
    }
}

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
        $sessionId = $r->queryString('session_id');
        $intentId = $sessionId !== null ? $this->paidIntentId($sessionId) : $r->queryString('payment_intent_id');
        if ($intentId === null) {
            throw new DomainException('session_id requis');
        }
        $payment = $this->orders->findPaymentByIntentId($intentId);
        if ($payment === null) {
            throw new NotFoundException('Commande introuvable');
        }
        $order = $payment['order'];
        $isOwner = $s->customerId() !== null && (int) $order['customer_id'] === $s->customerId();
        if ($sessionId === null && !$s->isAdmin() && !$isOwner) {
            throw new ForbiddenException('Accès refusé à cette facture');
        }
        $invoice = $this->issuer->issueForPayment((int) $order['id'], $payment['payment_type']);
        if ($invoice === null) {
            throw new DomainException('La commande doit être payée pour télécharger la facture');
        }
        return AdminInvoiceRoutes::pdf($this->invoices->findWithPdf((int) $invoice['id']));
    }

    private function paidIntentId(string $sessionId): string
    {
        $intent = $this->stripe->paidIntentOf($this->stripe->retrieveCheckoutSession(trim($sessionId)));
        if ($intent === null) {
            throw new DomainException('La commande doit être payée pour télécharger la facture');
        }
        return $intent->id;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Db\Connection;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Http\ErrorStyle;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;
use App\Infrastructure\Stripe\StripeGateway;
use App\Infrastructure\Stripe\StripeObjectReader;

final class CheckoutSessionVerifyRoutes
{
    public function __construct(
        private readonly Connection $db,
        private readonly StripeGateway $stripe,
        private readonly PaymentConfirmationService $confirmation,
    ) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('stripe/verify-checkout-session', errorStyle: ErrorStyle::Success)->post(null, fn(Request $r): Response => $this->verify($r));
    }

    private function verify(Request $r): Response
    {
        $sessionId = $r->jsonOrEmpty()['session_id'] ?? null;
        $session = $this->stripe->retrieveCheckoutSession(is_string($sessionId) ? trim($sessionId) : '');
        $intent = $this->stripe->paidIntentOf($session);
        if ($intent === null) {
            $status = $session->status === 'complete' ? 'processing' : 'unpaid';
            return Response::json(['success' => false, 'status' => $status, 'message' => 'Paiement non confirmé']);
        }
        $metadata = StripeObjectReader::metadataArray($intent);
        $result = $this->confirmation->confirm($intent->id, $metadata, StripeObjectReader::amountReceived($intent), (string) $intent->currency);
        if ($result->order === null) {
            throw new NotFoundException('Commande introuvable pour ce paiement');
        }
        if ($result->amountMismatch) {
            return Response::json(['success' => false, 'status' => 'amount_mismatch', 'message' => 'Le montant payé ne correspond pas à la commande. Notre équipe a été prévenue.'], 409);
        }
        $final = $this->db->queryOne('SELECT id, order_number, payment_status, status, shipping_address, billing_address FROM orders WHERE id = ?', [$result->order['id']]);
        if ($final === null) {
            throw new DomainException("Impossible de récupérer l'état final de la commande", 500);
        }
        return Response::json(['success' => true, 'status' => 'succeeded', 'already_processed' => $result->alreadyProcessed, 'order' => [
            'id' => (int) $final['id'],
            'order_number' => $final['order_number'],
            'payment_type' => $result->paymentType,
            'payment_status' => $final['payment_status'] ?? 'pending',
            // Affichées sur la page de retour du paiement, pour que le client vérifie où le meuble sera livré
            'shipping_address' => (string) ($final['shipping_address'] ?? ''),
            'billing_address' => (string) ($final['billing_address'] ?? ''),
            'source' => $metadata['source'] ?? null,
            'quote_token' => $this->db->scalar("SELECT token FROM quotes WHERE order_id = ? AND status = 'accepted' LIMIT 1", [$final['id']]),
        ]]);
    }
}

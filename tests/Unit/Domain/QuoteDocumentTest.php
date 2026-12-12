<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Invoice\InvoiceSettings;
use App\Domain\Quote\QuoteDocumentBuilder;
use App\Domain\Quote\QuoteInput;
use App\Domain\Quote\QuoteState;
use App\Domain\Shared\DomainException;
use App\Infrastructure\Invoice\FpdfQuoteRenderer;
use App\Lib\Validation\ValidationException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class QuoteDocumentTest extends TestCase
{
    private const REQUEST = ['first_name' => 'Camille', 'last_name' => 'Exemple', 'email' => 'client@example.com', 'phone' => ''];

    public function testAQuoteWithADepositSplitsTheTotalAndStatesItsConditions(): void
    {
        $document = $this->build(['price' => 1990.0, 'shipping_amount' => 80.0, 'deposit_percentage' => 30.0]);

        self::assertSame('DEVIS', $document['title']);
        self::assertSame('30/12/2026', $document['valid_until']);
        self::assertCount(2, $document['lines']);
        self::assertSame(['ht' => 1725.0, 'vat' => 345.0, 'ttc' => 2070.0], $document['totals']);
        self::assertSame([621.0, 1449.0], array_column($document['schedule'], 'amount'));
        self::assertSame(['deposit', 'balance'], array_column($document['schedule'], 'type'));
        self::assertContains('Devis gratuit, valable jusqu\'au 30/12/2026 inclus.', $document['conditions']);
        self::assertContains('Délai de fabrication et de livraison : 6 à 8 semaines, à compter du paiement de l\'acompte.', $document['conditions']);
        self::assertContains(QuoteDocumentBuilder::RETRACTION, $document['conditions']);
        self::assertNotContains('Livraison comprise dans le prix.', $document['conditions']);
        self::assertContains('Assurance professionnelle : AXA, contrat 42', $document['mentions']);
    }

    public function testAFullPaymentQuoteWithFreeDeliveryHasOneLineAndOneInstalment(): void
    {
        $document = $this->build(['price' => 1500.0, 'shipping_amount' => 0.0, 'deposit_percentage' => 0.0]);

        self::assertCount(1, $document['lines']);
        self::assertSame([['label' => "Paiement intégral à l'acceptation du devis", 'amount' => 1500.0, 'type' => 'full']], $document['schedule']);
        self::assertContains('Livraison comprise dans le prix.', $document['conditions']);
        self::assertStringStartsWith('%PDF', (new FpdfQuoteRenderer())->render(['number' => 'DEV-2026-00001'] + $document));
    }

    public function testTheQuoteNamesTheCustomerAddressAndTheInstallationPlace(): void
    {
        $request = ['customer_address' => '12 rue de Lille, 59000 Lille', 'installation_address' => str_repeat('Résidence des Dunes, ', 8) . '62600 Berck'] + self::REQUEST;
        $settings = InvoiceSettings::normalize(['legal_status' => 'entrepreneur_individuel']);
        $draft = ['price' => 900.0, 'shipping_amount' => 0.0, 'deposit_percentage' => 0.0, 'designation' => 'Buffet', 'lead_time' => '6 semaines', 'message' => null, 'installation' => true];
        $document = QuoteDocumentBuilder::build($request, $draft, $settings, new DateTimeImmutable('2026-11-30'), new DateTimeImmutable('2026-12-30'));

        self::assertSame('12 rue de Lille, 59000 Lille', $document['customer']['address']);
        self::assertStringEndsWith('62600 Berck', $document['customer']['installation_address']);
        self::assertStringStartsWith('%PDF', (new FpdfQuoteRenderer())->render(['number' => 'DEV-2026-00002'] + $document));
        self::assertSame('', $this->build(['price' => 1.0, 'shipping_amount' => 0.0, 'deposit_percentage' => 0.0])['customer']['address']);
    }

    public function testExpiredAndClosedStates(): void
    {
        self::assertSame('sent', QuoteState::of(['status' => 'sent', 'valid_until' => '2026-12-30'], '2026-12-30'));
        self::assertSame('expired', QuoteState::of(['status' => 'sent', 'valid_until' => '2026-12-30'], '2026-12-31'));
        self::assertSame('accepted', QuoteState::of(['status' => 'accepted', 'valid_until' => '2026-12-30'], '2027-01-31'));
    }

    public function testAcceptanceNeedsTheTermsTheAddressAndASignature(): void
    {
        $valid = ['first_name' => 'Camille', 'last_name' => 'Exemple', 'billing_address' => '12 rue de Lille, 59000 Lille', 'signature' => 'Camille Exemple', 'accept_terms' => true];
        self::assertNull(QuoteInput::acceptance($valid)['shipping_address']);
        $this->expectException(DomainException::class);
        QuoteInput::acceptance(['accept_terms' => false] + $valid);
    }

    public function testAQuoteNeedsALeadTimeAndAReasonableDeposit(): void
    {
        $input = ['request_id' => 1, 'furniture_name' => 'Buffet', 'price' => 1000, 'lead_time' => '6 semaines'];
        self::assertSame(30, QuoteInput::validate($input)['valid_days']);
        $this->expectException(ValidationException::class);
        QuoteInput::validate(['deposit_percentage' => 95] + $input);
    }

    private function build(array $draft): array
    {
        $settings = InvoiceSettings::normalize(['legal_status' => 'entrepreneur_individuel', 'insurance' => 'AXA, contrat 42']);
        $draft += ['designation' => 'Buffet salon — meuble sur mesure', 'lead_time' => '6 à 8 semaines', 'message' => null, 'installation' => false];
        return QuoteDocumentBuilder::build(self::REQUEST, $draft, $settings, new DateTimeImmutable('2026-11-30 10:00:00'), new DateTimeImmutable('2026-12-30 10:00:00'));
    }
}

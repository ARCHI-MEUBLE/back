<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Invoice\InvoiceAmounts;
use App\Domain\Invoice\InvoiceDocumentBuilder;
use App\Domain\Invoice\InvoiceLines;
use App\Domain\Invoice\InvoiceSettings;
use App\Infrastructure\Invoice\FpdfInvoiceRenderer;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class InvoiceDocumentTest extends TestCase
{
    private const ORDER = [
        'id' => 1, 'order_number' => 'ORD-2026-000001', 'total_amount' => '3183.00', 'deposit_percentage' => '30',
        'created_at' => '2026-11-30 09:00:00', 'shipping_address' => '1 rue des Tests, 59000 Lille, France', 'billing_address' => '2 rue du Siège, 59800 Lille, France',
    ];
    private const CUSTOMER = ['first_name' => 'Camille', 'last_name' => 'Exemple', 'email' => 'client@example.com', 'phone' => '06 00 00 00 00'];

    public function testFullInvoiceHasTheSellerTheCustomerAndTheVatTotals(): void
    {
        $document = $this->build('invoice', ['amount' => 3183]);

        self::assertSame('FACTURE', $document['title']);
        self::assertSame('30/11/2026', $document['issued_on']);
        self::assertSame('Camille Exemple', $document['customer']['name']);
        self::assertSame('2 rue du Siège, 59800 Lille, France', $document['customer']['billing_address']);
        self::assertSame('1 rue des Tests, 59000 Lille, France', $document['customer']['shipping_address']);
        self::assertSame(['ht' => 2652.5, 'vat' => 530.5, 'ttc' => 3183.0], $document['totals']);
        self::assertSame('Livraison de biens et prestation de services (pose et montage)', $document['nature']);
        self::assertStringStartsWith('Acquittée : payée le 30/11/2026', $document['payment']);
        self::assertContains('Assurance professionnelle : AXA, contrat 42', $document['mentions']);
    }

    public function testDepositAndBalanceShowWhatIsPaidAndWhatIsDeducted(): void
    {
        $deposit = $this->build('deposit', ['amount' => 954.9]);
        $balance = $this->build('balance', ['amount' => 2228.1, 'deposits' => [['number' => 'FAC-2026-00001', 'total_ttc' => '954.90', 'issued_at' => '2026-11-02 10:00:00']]]);

        self::assertSame("FACTURE D'ACOMPTE", $deposit['title']);
        self::assertSame([['Total de la commande TTC', 3183.0], ['Acompte de 30 % sur la commande', 954.9]], $deposit['summary']);
        self::assertSame(['Acompte versé le 02/11/2026 (facture n° FAC-2026-00001)', -954.9], $balance['summary'][1]);
        self::assertSame(2228.1, $balance['totals']['ttc']);
    }

    public function testFranchiseRemovesTheVatAndPrintsItsMention(): void
    {
        $settings = ['vat_regime' => 'franchise', 'vat_on_debits' => true] + $this->settings();
        $document = InvoiceDocumentBuilder::build('invoice', self::ORDER, self::CUSTOMER, $this->lines(0), InvoiceSettings::normalize($settings), new DateTimeImmutable('2026-11-30'), ['amount' => 3183]);

        self::assertSame(['ht' => 3183.0, 'vat' => 0.0, 'ttc' => 3183.0], $document['totals']);
        self::assertSame('TVA non applicable, art. 293 B du CGI', $document['mentions'][0]);
        self::assertNotContains("Option pour le paiement de la taxe d'après les débits.", $document['mentions']);
    }

    public function testFurnitureDesignationIsPrecise(): void
    {
        $config = ['name' => 'Buffet', 'dimensions' => ['width' => 1800, 'depth' => 450, 'height' => 900], 'styling' => ['materialKey' => 'agglomere', 'colorLabel' => 'Chene naturel'], 'features' => ['installation' => true]];

        self::assertSame('Buffet — meuble sur mesure, 1800 × 450 × 900 mm (L × P × H), Aggloméré, teinte Chêne naturel, pose et montage compris', InvoiceLines::furniture($config));
        self::assertSame('Meuble — meuble sur mesure', InvoiceLines::furniture([]));
    }

    public function testPdfIsRenderedWithPageNumbersOnSeveralPages(): void
    {
        $lines = ['lines' => array_fill(0, 60, InvoiceAmounts::line('Façade 60 × 80 cm · Chêne, perçages compris pour charnières', 1, 87.5, 87.5, 20)), 'installation' => false];
        $document = InvoiceDocumentBuilder::build('invoice', self::ORDER, self::CUSTOMER, $lines, InvoiceSettings::normalize($this->settings()), new DateTimeImmutable('2026-11-30'), ['amount' => 5250]);
        $document['number'] = 'FAC-2026-00001';

        $pdf = (new FpdfInvoiceRenderer())->render($document);

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('FAC-2026-00001', $pdf);
        self::assertMatchesRegularExpression('/\/Count [2-9]/', $pdf);
    }

    private function build(string $kind, array $context): array
    {
        return InvoiceDocumentBuilder::build($kind, self::ORDER, self::CUSTOMER, $this->lines(20), InvoiceSettings::normalize($this->settings()), new DateTimeImmutable('2026-11-30 10:00:00'), $context);
    }

    private function lines(float $rate): array
    {
        return ['lines' => [InvoiceAmounts::line('Buffet', 1, 3110, 3110, $rate), InvoiceAmounts::line('Livraison', 1, 73, 73, $rate)], 'installation' => true];
    }

    private function settings(): array
    {
        return ['legal_status' => 'societe', 'legal_form' => 'SAS', 'share_capital' => '1 000 €', 'siren' => '732829320', 'vat_number' => 'FR44732829320', 'insurance' => 'AXA, contrat 42'];
    }
}

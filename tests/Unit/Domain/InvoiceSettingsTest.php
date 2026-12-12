<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Invoice\CompanyIds;
use App\Domain\Invoice\InvoiceAmounts;
use App\Domain\Invoice\InvoiceSettings;
use PHPUnit\Framework\TestCase;

final class InvoiceSettingsTest extends TestCase
{
    private const COMPLETE = [
        'seller_name' => 'ArchiMeuble',
        'legal_status' => 'societe',
        'legal_form' => 'SAS',
        'share_capital' => '1 000 €',
        'address' => '30 Rue Henri Regnault, 59000 Lille, France',
        'siren' => '732 829 320',
        'vat_number' => 'FR44732829320',
        'insurance' => 'AXA, contrat n° 42, France métropolitaine',
    ];

    public function testDefaultsListEveryMissingMandatoryMention(): void
    {
        $missing = InvoiceSettings::missing(InvoiceSettings::normalize([]));

        self::assertContains('Statut juridique (société ou entrepreneur individuel)', $missing);
        self::assertContains('Numéro SIREN (9 chiffres) ou SIRET (14 chiffres) valide', $missing);
        self::assertContains('Numéro de TVA intracommunautaire', $missing);
        self::assertNotContains('Dénomination sociale ou nom et prénom', $missing);
    }

    public function testCompleteCompanySettingsHaveNothingMissing(): void
    {
        self::assertSame([], InvoiceSettings::missing(InvoiceSettings::normalize(self::COMPLETE)));
    }

    public function testCompanyNeedsLegalFormAndCapitalButIndividualDoesNot(): void
    {
        $company = InvoiceSettings::missing(InvoiceSettings::normalize(['legal_form' => '', 'share_capital' => ''] + self::COMPLETE));
        $individual = InvoiceSettings::missing(InvoiceSettings::normalize(['legal_status' => 'entrepreneur_individuel', 'legal_form' => '', 'share_capital' => ''] + self::COMPLETE));

        self::assertSame(['Forme juridique (SAS, SARL…)', 'Montant du capital social'], $company);
        self::assertSame([], $individual);
    }

    public function testFranchiseNeedsItsMentionInsteadOfAVatNumber(): void
    {
        $settings = InvoiceSettings::normalize(['vat_regime' => 'franchise', 'vat_number' => '', 'franchise_mention' => ''] + self::COMPLETE);

        self::assertSame(['Mention de franchise en base de TVA'], InvoiceSettings::missing($settings));
        self::assertFalse(InvoiceSettings::vatApplies($settings));
    }

    public function testNormalizeRejectsUnknownValuesAndKeepsSeriesDistinct(): void
    {
        $settings = InvoiceSettings::normalize([
            'legal_status' => 'association', 'vat_regime' => 'autre', 'vat_rate' => '250', 'vat_on_debits' => 'oui',
            'invoice_prefix' => 'av', 'credit_note_prefix' => 'AV', 'seller_name' => '  Atelier  ',
        ]);

        self::assertSame('', $settings['legal_status']);
        self::assertSame('standard', $settings['vat_regime']);
        self::assertSame(100.0, $settings['vat_rate']);
        self::assertFalse($settings['vat_on_debits']);
        self::assertSame('AV', $settings['invoice_prefix']);
        self::assertSame('AVO', $settings['credit_note_prefix']);
        self::assertSame('Atelier', $settings['seller_name']);
        self::assertSame('FAC', InvoiceSettings::normalize(['invoice_prefix' => 'F/2026'])['invoice_prefix']);
    }

    public function testSirenAndSiretCarryAControlKey(): void
    {
        self::assertTrue(InvoiceSettings::isSirenOrSiret('732 829 320'));
        self::assertTrue(InvoiceSettings::isSirenOrSiret('732 829 320 00074'));
        self::assertFalse(InvoiceSettings::isSirenOrSiret('123 456 789'));
        self::assertFalse(InvoiceSettings::isSirenOrSiret('732 829 320 00075'));
        self::assertFalse(InvoiceSettings::isSirenOrSiret('12345'));
        self::assertTrue(InvoiceSettings::isSirenOrSiret('356 000 000 49837'));
        self::assertFalse(InvoiceSettings::isSirenOrSiret('356 000 000 00048'));
    }

    public function testVatNumberIsComputedFromTheSiren(): void
    {
        self::assertSame('FR40303265045', CompanyIds::vatNumber('303265045'));
        self::assertSame([], CompanyIds::errors(self::COMPLETE + ['vat_regime' => 'standard']));
        self::assertArrayHasKey('siren', CompanyIds::errors(['siren' => '123 456 789']));
        self::assertStringContainsString('clé', CompanyIds::errors(['vat_regime' => 'standard', 'vat_number' => 'FR45732829320'])['vat_number']);
        self::assertStringContainsString('attendu : FR44732829320', CompanyIds::errors(['vat_regime' => 'standard', 'siren' => '732829320', 'vat_number' => 'FR40303265045'])['vat_number']);
        self::assertStringContainsString('11 chiffres', CompanyIds::errors(['vat_regime' => 'standard', 'vat_number' => 'FR123'])['vat_number']);
        self::assertSame([], CompanyIds::errors(['vat_regime' => 'franchise', 'vat_number' => 'FR123', 'siren' => '']));
    }

    public function testAmountsSplitTaxIncludedPrices(): void
    {
        self::assertSame(['ht' => 1000.0, 'vat' => 200.0, 'ttc' => 1200.0], InvoiceAmounts::split(1200, 20));
        self::assertSame(['ht' => 2652.5, 'vat' => 530.5, 'ttc' => 3183.0], InvoiceAmounts::split(3183, 20));
        self::assertSame(['ht' => 99.0, 'vat' => 0.0, 'ttc' => 99.0], InvoiceAmounts::split(99, 0));
        $line = InvoiceAmounts::line('Livraison', 1, 73, 73, 20);
        self::assertSame(60.83, $line['unit_ht']);
        self::assertSame(60.83, $line['total_ht']);
        self::assertSame('1 234,50 €', InvoiceAmounts::format(1234.5));
        self::assertSame('20 %', InvoiceAmounts::rate(20));
        self::assertSame('5,5 %', InvoiceAmounts::rate(5.5));
    }
}

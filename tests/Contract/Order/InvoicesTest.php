<?php

declare(strict_types=1);

namespace Tests\Contract\Order;

use PDO;
use Tests\Support\ContractTestCase;
use Tests\Support\DatabaseUrl;
use Tests\Support\Orders;

final class InvoicesTest extends ContractTestCase
{
    private const COMPLETE = [
        'seller_name' => 'ArchiMeuble', 'legal_status' => 'societe', 'legal_form' => 'SAS', 'share_capital' => '1 000 €',
        'address' => '30 Rue Henri Regnault, 59000 Lille, France', 'siren' => '732829320', 'vat_number' => 'FR44732829320',
        'insurance' => 'Assureur, contrat 1, France', 'invoice_prefix' => 'FAC',
    ];

    public function testSettingsAreAdminOnlyAndListWhatIsMissing(): void
    {
        self::assertSame(401, $this->client()->get('/backend/api/admin/invoice-settings.php')->status);
        self::assertSame(401, $this->client()->put('/backend/api/admin/invoice-settings.php', self::COMPLETE)->status);
        $admin = $this->admin();
        $saved = $admin->put('/backend/api/admin/invoice-settings.php', ['siren' => '', 'vat_number' => ''] + self::COMPLETE);
        self::assertSame(200, $saved->status, $saved->body);
        self::assertSame(['Numéro SIREN (9 chiffres) ou SIRET (14 chiffres) valide', 'Numéro de TVA intracommunautaire'], $saved->data()['missing']);
        $typo = $admin->put('/backend/api/admin/invoice-settings.php', ['siren' => '732829321'] + self::COMPLETE);
        self::assertSame(422, $typo->status);
        self::assertSame(['siren'], array_keys($typo->data()['errors']));
        $otherCompany = $admin->put('/backend/api/admin/invoice-settings.php', ['vat_number' => 'FR40303265045'] + self::COMPLETE);
        self::assertSame(422, $otherCompany->status);
        self::assertStringContainsString('FR44732829320', $otherCompany->data()['errors']['vat_number']);
        self::assertSame('', $admin->get('/backend/api/admin/invoice-settings.php')->data()['settings']['siren']);
        $complete = $admin->put('/backend/api/admin/invoice-settings.php', self::COMPLETE)->data();
        self::assertSame([], $complete['missing']);
        self::assertSame('SAS', $admin->get('/backend/api/admin/invoice-settings.php')->data()['settings']['legal_form']);
    }

    public function testEachPaymentGetsOneImmutableInvoiceInAContinuousSeries(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $admin->put('/backend/api/admin/invoice-settings.php', self::COMPLETE);
        $pdo = DatabaseUrl::connect(DatabaseUrl::fromEnv());
        $full = Orders::createOrder($customer, $admin, 'facture-' . bin2hex(random_bytes(3)));
        self::assertSame(400, $customer->get('/backend/api/orders/invoice.php?id=' . $full . '&json=true')->status);

        $pdo->exec("UPDATE orders SET payment_status = 'paid', payment_strategy = 'full' WHERE id = {$full}");
        $first = $admin->post('/backend/api/admin/invoices.php', ['order_id' => $full])->data()['invoices'];
        $again = $admin->post('/backend/api/admin/invoices.php', ['order_id' => $full])->data()['invoices'];
        self::assertCount(1, $first);
        self::assertSame($first, $again);
        self::assertSame('invoice', $first[0]['kind']);
        self::assertMatchesRegularExpression('/^FAC-\d{4}-\d{5}$/', $first[0]['number']);
        self::assertSame((float) $this->orderTotal($pdo, $full), (float) $first[0]['total_ttc']);

        $pdf = $admin->get('/backend/api/admin/invoices/download.php?id=' . $first[0]['id']);
        self::assertSame(200, $pdf->status);
        self::assertStringStartsWith('application/pdf', $pdf->contentType());
        self::assertStringStartsWith('%PDF-', $pdf->body);
        self::assertSame(401, $this->client()->get('/backend/api/admin/invoices/download.php?id=' . $first[0]['id'])->status);
        $mine = $customer->get('/backend/api/orders/invoice.php?id=' . $full . '&json=true');
        self::assertSame($first[0]['number'], $mine->data()['invoice_number'], $mine->body);
        self::assertStringStartsWith('%PDF-', $customer->get('/backend/api/orders/invoice.php?id=' . $full . '&download=true')->body);

        $split = Orders::createOrder($customer, $admin, 'acompte-' . bin2hex(random_bytes(3)));
        $pdo->exec("UPDATE orders SET payment_strategy = 'deposit', deposit_percentage = 30, deposit_amount = ROUND(total_amount * 0.3, 2),
            remaining_amount = total_amount - ROUND(total_amount * 0.3, 2), deposit_payment_status = 'paid', payment_status = 'partially_paid' WHERE id = {$split}");
        $deposit = $admin->post('/backend/api/admin/invoices.php', ['order_id' => $split])->data()['invoices'];
        self::assertSame(['deposit'], array_column($deposit, 'kind'));
        $pdo->exec("UPDATE orders SET balance_payment_status = 'paid', payment_status = 'paid' WHERE id = {$split}");
        $both = $admin->post('/backend/api/admin/invoices.php', ['order_id' => $split])->data()['invoices'];
        self::assertSame(['deposit', 'balance'], array_column($both, 'kind'));
        self::assertEqualsWithDelta((float) $this->orderTotal($pdo, $split), array_sum(array_map('floatval', array_column($both, 'total_ttc'))), 0.001);

        $sequences = array_map(static fn(array $invoice): int => (int) substr((string) $invoice['number'], -5), [$first[0], ...$both]);
        self::assertSame([$sequences[0], $sequences[0] + 1, $sequences[0] + 2], $sequences);
        $list = $admin->get('/backend/api/admin/invoices.php')->data();
        self::assertGreaterThanOrEqual(3, $list['total']);
        self::assertSame([], $list['missing_settings']);
        $settings = $admin->get('/backend/api/admin/invoice-settings.php')->data();
        self::assertSame(['invoice_prefix' => true, 'credit_note_prefix' => false], $settings['locked_prefixes']);
        $renamed = $admin->put('/backend/api/admin/invoice-settings.php', ['invoice_prefix' => 'FCT'] + self::COMPLETE);
        self::assertSame(422, $renamed->status);
        self::assertSame(['invoice_prefix'], array_keys($renamed->data()['errors']));
        self::assertSame('AVR', $admin->put('/backend/api/admin/invoice-settings.php', ['credit_note_prefix' => 'AVR'] + self::COMPLETE)->data()['settings']['credit_note_prefix']);
        $pdo->exec("DELETE FROM orders WHERE id IN ({$full}, {$split})");
        self::assertSame('3', self::scalar($pdo, "SELECT COUNT(*) FROM invoices WHERE order_id IN ({$full}, {$split})"));
    }

    private function orderTotal(PDO $pdo, int $orderId): string
    {
        return self::scalar($pdo, 'SELECT total_amount FROM orders WHERE id = ' . $orderId);
    }

    private static function scalar(PDO $pdo, string $sql): string
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            self::fail('Requête impossible : ' . $sql);
        }
        return (string) $statement->fetchColumn();
    }
}

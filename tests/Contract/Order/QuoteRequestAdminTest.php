<?php

declare(strict_types=1);

namespace Tests\Contract\Order;

use Tests\Support\ContractTestCase;

final class QuoteRequestAdminTest extends ContractTestCase
{
    public function testTheChefAnswersRefusesAndDeletesRequests(): void
    {
        $admin = $this->admin();
        $email = 'chef-' . bin2hex(random_bytes(3)) . '@example.com';
        $id = QuoteFlowTest::sendRequest($this->client(), $email);
        $action = fn(string $action, string $text = ''): array => $admin->post('/backend/api/admin/quote-requests/action.php', ['id' => $id, 'action' => $action, 'text' => $text])->data();

        self::assertSame(400, $admin->post('/backend/api/admin/quote-requests/action.php', ['id' => $id, 'action' => 'note', 'text' => ''])->status);
        $action('note', 'Appelée le 30/11 : préfère le chêne foncé.');
        $message = $action('message', 'Bonjour, quelle hauteur sous plafond avez-vous ?');
        self::assertTrue($message['email_sent']);
        self::assertArrayHasKey('Votre projet de meuble sur mesure - ArchiMeuble', QuoteFlowTest::emails($admin, $email));

        $quote = $admin->post('/backend/api/admin/quotes.php', ['request_id' => $id, 'furniture_name' => 'Buffet', 'price' => 1500, 'lead_time' => '6 semaines'])->data()['quote'];
        $refused = $action('refuse', 'Dimensions hors de notre atelier.');
        self::assertSame('refused', $refused['request']['status']);
        self::assertSame('withdrawn', $refused['quotes'][0]['state']);
        self::assertSame(['note', 'message', 'quote_sent', 'refused'], array_column($refused['events'], 'kind'));
        self::assertArrayHasKey('Votre demande de devis - ArchiMeuble', QuoteFlowTest::emails($admin, $email));
        self::assertSame(409, $this->client()->post('/backend/api/quote/accept.php', QuoteFlowTest::acceptance($quote['token']))->status);
        self::assertSame('new', $action('reopen')['request']['status']);
        self::assertSame('closed', $action('close')['request']['status']);

        self::assertSame(200, $admin->post('/backend/api/admin/quote-requests/delete.php', ['id' => $id])->status);
        self::assertSame(404, $admin->get('/backend/api/admin/quote-requests.php?id=' . $id)->status);
    }

    public function testTheCustomerDeclinesTheQuote(): void
    {
        $admin = $this->admin();
        $id = QuoteFlowTest::sendRequest($this->client(), 'refus-' . bin2hex(random_bytes(3)) . '@example.com');
        $quote = $admin->post('/backend/api/admin/quotes.php', ['request_id' => $id, 'furniture_name' => 'Buffet', 'price' => 1500, 'lead_time' => '6 semaines'])->data()['quote'];

        self::assertSame(200, $this->client()->post('/backend/api/quote/decline.php', ['token' => $quote['token'], 'reason' => 'Trop cher'])->status);
        self::assertSame(409, $this->client()->post('/backend/api/quote/decline.php', ['token' => $quote['token']])->status);
        $detail = $admin->get('/backend/api/admin/quote-requests.php?id=' . $id)->data();
        self::assertSame('declined', $detail['request']['status']);
        self::assertSame('Trop cher', $detail['quotes'][0]['decline_reason']);
        self::assertSame('declined', $this->client()->get('/backend/api/quote/index.php?token=' . $quote['token'])->data()['quote']['state']);
        self::assertSame(400, $admin->post('/backend/api/admin/quotes/resend.php', ['id' => $quote['id']])->status);
    }
}

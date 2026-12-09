<?php

declare(strict_types=1);

namespace Tests\Contract\Order;

use Tests\Support\ApiClient;
use Tests\Support\ContractTestCase;
use Tests\Support\DatabaseUrl;

final class QuoteFlowTest extends ContractTestCase
{
    public const CONFIG = [
        'dimensions' => ['width' => 1800, 'depth' => 450, 'height' => 900],
        'styling' => ['materialKey' => 'agglomere', 'materialLabel' => 'Agglomere', 'color' => '#d6c5b2', 'colorLabel' => 'Chene naturel', 'colorId' => 1, 'socle' => 'none'],
        'features' => ['mountingStyle' => 'applique'],
        'advancedZones' => ['id' => 'root', 'type' => 'vertical', 'children' => [['id' => 'root-0', 'type' => 'leaf', 'content' => 'drawer'], ['id' => 'root-1', 'type' => 'leaf', 'content' => 'door']]],
    ];

    public function testTheCustomerAsksForAQuoteAcceptsItsSecondVersionAndPaysTheDeposit(): void
    {
        $admin = $this->admin();
        $email = 'devis-' . bin2hex(random_bytes(3)) . '@example.com';
        $requestId = self::sendRequest($this->client(), $email);
        self::assertSame(401, $this->client()->get('/backend/api/admin/quote-requests.php')->status);
        $list = $admin->get('/backend/api/admin/quote-requests.php?status=new')->data();
        self::assertContains($email, array_column($list['requests'], 'email'));
        $detail = $admin->get('/backend/api/admin/quote-requests.php?id=' . $requestId)->data();
        self::assertSame('configurator', $detail['request']['source']);
        self::assertSame(['Berck', 'Berck'], [$detail['request']['installation_address'], $detail['request']['customer_address']]);
        self::assertStringContainsString('1800 × 450 × 900 mm', $detail['furniture']['designation']);
        self::assertGreaterThan(0, $detail['defaults']['price']);

        $quote = ['request_id' => $requestId, 'furniture_name' => 'Buffet salon', 'price' => 1990, 'shipping_amount' => 80, 'deposit_percentage' => 30, 'message' => 'Bonjour, voici notre proposition.'];
        self::assertStringContainsString('délai', $admin->post('/backend/api/admin/quotes.php', $quote)->body);
        $quote['lead_time'] = '6 à 8 semaines';
        $preview = $admin->post('/backend/api/admin/quotes/preview.php', $quote);
        self::assertSame(200, $preview->status);
        self::assertStringStartsWith('%PDF', $preview->body);
        $first = $admin->post('/backend/api/admin/quotes.php', $quote);
        self::assertSame(201, $first->status, $first->body);
        self::assertTrue($first->data()['email_sent']);
        $v1 = $first->data()['quote'];
        self::assertMatchesRegularExpression('/^DEV-\d{4}-\d{5}$/', $v1['number']);
        $sent = self::emails($admin, $email);
        self::assertSame(1, $sent['Votre devis ArchiMeuble n° ' . $v1['number']]['attachments']);

        $public = $this->client()->get('/backend/api/quote/index.php?token=' . $v1['token'])->data();
        self::assertSame('sent', $public['quote']['state']);
        self::assertSame('Berck', $public['customer']['installation_address']);
        self::assertSame(2070.0, (float) $public['quote']['totals']['ttc']);
        self::assertSame([621.0, 1449.0], array_map('floatval', array_column($public['quote']['schedule'], 'amount')));
        self::assertSame(404, $this->client()->get('/backend/api/quote/index.php?token=' . str_repeat('a', 48))->status);
        self::assertSame(200, $this->client()->post('/backend/api/quote/change.php', ['token' => $v1['token'], 'message' => 'Pouvez-vous faire 1 900 € ?'])->status);
        $detail = $admin->get('/backend/api/admin/quote-requests.php?id=' . $requestId)->data();
        self::assertSame('changes_requested', $detail['request']['status']);
        self::assertSame(['quote_sent', 'quote_viewed', 'change_requested'], array_column($detail['events'], 'kind'));

        $v2 = $admin->post('/backend/api/admin/quotes.php', ['price' => 1900] + $quote)->data()['quote'];
        self::assertSame(2, (int) $v2['version']);
        $old = $this->client()->get('/backend/api/quote/index.php?token=' . $v1['token'])->data();
        self::assertSame('superseded', $old['quote']['state']);
        self::assertSame($v2['token'], $old['latest_token']);
        self::assertSame(409, $this->client()->post('/backend/api/quote/accept.php', self::acceptance($v1['token']))->status);
        $noTerms = $this->client()->post('/backend/api/quote/accept.php', ['accept_terms' => false] + self::acceptance($v2['token']));
        self::assertSame(400, $noTerms->status);

        $accepted = $this->client()->post('/backend/api/quote/accept.php', self::acceptance($v2['token']));
        self::assertSame(200, $accepted->status, $accepted->body);
        $paymentToken = $accepted->data()['payment_token'];
        $again = $this->client()->post('/backend/api/quote/accept.php', self::acceptance($v2['token']))->data();
        self::assertTrue($again['already_accepted']);
        self::assertSame($paymentToken, $again['payment_token']);
        $payment = $this->client()->get('/backend/api/payment-link/index.php?token=' . $paymentToken)->data()['data']['order'];
        self::assertSame('deposit', $payment['payment_type']);
        self::assertSame(594.0, (float) $payment['amount']);
        self::assertSame(1980.0, (float) $payment['total_amount']);

        $detail = $admin->get('/backend/api/admin/quote-requests.php?id=' . $requestId)->data();
        self::assertSame('accepted', $detail['request']['status']);
        self::assertSame('deposit', $detail['order']['payment_strategy']);
        $orderId = (int) $detail['order']['id'];
        $tracking = $this->client()->get('/backend/api/quote/index.php?token=' . $v2['token'])->data();
        self::assertSame('accepted', $tracking['quote']['state']);
        self::assertSame($paymentToken, $tracking['order']['payment_link']['token']);
        self::assertSame(400, $admin->post('/backend/api/admin/quote-requests/delete.php', ['id' => $requestId])->status);

        $pdo = DatabaseUrl::connect(DatabaseUrl::fromEnv());
        $pdo->exec("UPDATE orders SET deposit_payment_status = 'paid', payment_status = 'partially_paid' WHERE id = " . $orderId);
        $invoice = $admin->post('/backend/api/admin/invoices.php', ['order_id' => $orderId])->data()['invoices'][0];
        self::assertSame('deposit', $invoice['kind']);
        $download = $this->client()->get('/backend/api/quote/invoice.php?token=' . $v2['token'] . '&id=' . $invoice['id']);
        self::assertStringStartsWith('%PDF', $download->body);
        self::assertSame(404, $this->client()->get('/backend/api/quote/invoice.php?token=' . $v1['token'] . '&id=' . $invoice['id'])->status);
        $pdo->exec('DELETE FROM orders WHERE id = ' . $orderId);
    }

    public static function sendRequest(ApiClient $client, string $email): int
    {
        $code = (string) $client->post('/backend/api/configurations/share.php', ['configurator_id' => '1', 'prompt' => 'M1(1800,450,900)EbFV2(T,P)', 'config_data' => self::CONFIG])->data()['code'];
        $withoutEmail = $client->post('/backend/api/configurations/request.php', ['first_name' => 'Camille', 'last_name' => 'Exemple', 'share_code' => $code]);
        self::assertSame(400, $withoutEmail->status);
        $sent = $client->post('/backend/api/configurations/request.php', ['first_name' => 'Camille', 'last_name' => 'Exemple', 'email' => $email, 'message' => 'Un buffet', 'installation_address' => 'Berck', 'share_code' => $code]);
        self::assertSame(200, $sent->status, $sent->body);
        $pdo = DatabaseUrl::connect(DatabaseUrl::fromEnv());
        $statement = $pdo->prepare('SELECT id FROM quote_requests WHERE email = ? ORDER BY id DESC LIMIT 1');
        $statement->execute([$email]);
        return (int) $statement->fetchColumn();
    }

    public static function acceptance(string $token): array
    {
        return ['token' => $token, 'first_name' => 'Camille', 'last_name' => 'Exemple', 'billing_address' => "12 rue de l'Exemple, 59000 Lille", 'signature' => 'Camille Exemple', 'accept_terms' => true];
    }

    public static function emails(ApiClient $admin, string $email): array
    {
        $sent = [];
        foreach ($admin->get('/backend/api/admin/email-log.php?recipient=' . urlencode($email))->data()['emails'] as $entry) {
            $sent[(string) $entry['subject']] = $entry;
        }
        return $sent;
    }
}

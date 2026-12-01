<?php

declare(strict_types=1);

namespace Tests\Contract\Order;

use Tests\Support\ApiClient;
use Tests\Support\ContractTestCase;
use Tests\Support\DatabaseUrl;

final class OrderFromShareTest extends ContractTestCase
{
    private const CONFIG = [
        'dimensions' => ['width' => 1800, 'depth' => 450, 'height' => 900],
        'styling' => ['materialKey' => 'agglomere', 'materialLabel' => 'Agglomere', 'color' => '#d6c5b2', 'colorLabel' => 'Chene naturel', 'colorId' => 1, 'socle' => 'none'],
        'features' => ['mountingStyle' => 'applique', 'installation' => true],
        'advancedZones' => ['id' => 'root', 'type' => 'vertical', 'children' => [['id' => 'root-0', 'type' => 'leaf', 'content' => 'drawer'], ['id' => 'root-1', 'type' => 'leaf', 'content' => 'door']]],
    ];

    public function testAQuoteRequestBecomesAnOrderAndTheCustomerGetsEveryEmail(): void
    {
        $admin = $this->admin();
        $email = 'demande-' . bin2hex(random_bytes(3)) . '@example.com';
        $code = (string) $this->client()->post('/backend/api/configurations/share.php', ['configurator_id' => '1', 'prompt' => 'M1(1800,450,900)EbFV2(T,P)', 'config_data' => self::CONFIG])->data()['code'];
        $request = $this->client()->post('/backend/api/configurations/request.php', ['name' => 'Camille Exemple', 'email' => $email, 'message' => 'Un buffet', 'share_code' => $code]);
        self::assertSame(200, $request->status, $request->body);
        self::assertSame(['Nous avons bien reçu votre demande - ArchiMeuble'], $this->subjects($admin, $email));

        $link = 'http://localhost:3000/configurator/1?partage=' . $code;
        self::assertSame(401, $this->client()->get('/backend/api/admin/orders/from-share.php?share=' . urlencode($link))->status);
        $preview = $admin->get('/backend/api/admin/orders/from-share.php?share=' . urlencode($link))->data()['furniture'];
        self::assertGreaterThan(0, $preview['price']);
        self::assertStringContainsString('1800 × 450 × 900 mm', $preview['designation']);
        self::assertTrue($preview['installation']);
        self::assertSame(404, $admin->get('/backend/api/admin/orders/from-share.php?share=AAAAAAAA')->status);

        $customer = ['share' => $link, 'first_name' => 'Camille', 'last_name' => 'Exemple', 'email' => strtoupper($email), 'phone' => '06 00 00 00 00'];
        $missing = $admin->post('/backend/api/admin/orders/from-share.php', $customer);
        self::assertSame(400, $missing->status);
        self::assertStringContainsString('adresse de facturation', $missing->body);
        $created = $admin->post('/backend/api/admin/orders/from-share.php', $customer + [
            'billing_address' => "12 rue de l'Exemple, 59000 Lille, France", 'shipping_address' => '3 place du Chantier, 59800 Lille, France',
            'furniture_name' => 'Buffet salon', 'price' => 1990, 'price_note' => 'Remise accordée au téléphone',
        ]);
        self::assertSame(201, $created->status, $created->body);
        $order = $created->data()['order'];
        self::assertSame(1990.0, (float) $order['price']);
        self::assertEqualsWithDelta(1990 + (float) $order['shipping_amount'], (float) $order['total_amount'], 0.001);

        $detail = $admin->get('/backend/api/admin/orders.php?id=' . $order['order_id'])->data()['order'];
        self::assertSame("12 rue de l'Exemple, 59000 Lille, France", $detail['billing_address'] ?? null);
        self::assertSame('3 place du Chantier, 59800 Lille, France', $detail['shipping_address']);
        self::assertSame($email, $detail['customer']['email']);
        self::assertSame('Buffet salon', $detail['items'][0]['name']);
        $again = $admin->post('/backend/api/admin/orders/from-share.php', $customer + ['billing_address' => "12 rue de l'Exemple, 59000 Lille, France"])->data()['order'];
        self::assertSame($order['customer_id'], $again['customer_id']);

        $paymentLink = $admin->post('/backend/api/admin/generate-payment-link.php', ['order_id' => $order['order_id'], 'payment_type' => 'full'])->data()['data'];
        self::assertTrue($paymentLink['email_sent']);
        self::assertSame($email, $paymentLink['email_to']);
        self::assertContains('Lien de paiement pour votre commande #' . $order['order_number'], $this->subjects($admin, $email));

        $pdo = DatabaseUrl::connect(DatabaseUrl::fromEnv());
        $pdo->exec("UPDATE orders SET payment_status = 'paid' WHERE id = " . (int) $order['order_id']);
        $invoices = $admin->post('/backend/api/admin/invoices.php', ['order_id' => $order['order_id']])->data()['invoices'];
        self::assertSame('Camille Exemple', $invoices[0]['customer_name']);
        $pdo->exec('DELETE FROM orders WHERE id IN (' . (int) $order['order_id'] . ', ' . (int) $again['order_id'] . ')');
    }

    private function subjects(ApiClient $admin, string $email): array
    {
        $emails = $admin->get('/backend/api/admin/email-log.php?recipient=' . urlencode($email))->data()['emails'];
        foreach ($emails as $sent) {
            self::assertSame('simulated', $sent['status'], (string) $sent['subject']);
        }
        return array_column($emails, 'subject');
    }
}

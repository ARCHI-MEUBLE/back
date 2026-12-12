<?php

declare(strict_types=1);

namespace App\Domain\Configuration;

use App\Domain\Notification\AdminNotificationRepository;
use App\Domain\Pricing\FurniturePricing;
use App\Domain\QuoteRequest\LeadForm;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Infrastructure\Mail\EmailGateway;
use App\Infrastructure\Mail\QuoteMailer;
use App\Infrastructure\RateLimit\Throttle;
use Throwable;

final class ConfigurationRequestService
{
    public function __construct(
        private readonly ConfigurationShareRepository $shares,
        private readonly EmailGateway $mail,
        private readonly Throttle $throttle,
        private readonly FurniturePricing $pricing,
        private readonly QuoteRequestRepository $requests,
        private readonly AdminNotificationRepository $notifications,
        private readonly QuoteMailer $quoteMail,
    ) {}

    public function submit(array $form, string $ip): int
    {
        $contact = self::contact($form);
        $this->throttle->consume($ip, 'configuration_request_ip', 10, 60);
        $code = is_scalar($form['share_code'] ?? null) ? trim((string) $form['share_code']) : '';
        $share = ShareCode::isValid($code) ? $this->shares->open($code) : null;
        if ($share === null) {
            throw new NotFoundException(ConfigurationShareService::NOT_FOUND);
        }
        $price = $this->estimate($share['config_data']);
        $id = $this->requests->createFromConfigurator($contact, $share['code'], $price);
        $name = trim($contact['first_name'] . ' ' . $contact['last_name']);
        $this->notifications->notifyAllAdmins('new_quote_request', "Demande de devis de {$name} depuis le configurateur", $id);
        $request = ['name' => $name, 'price' => $price, 'admin_url' => $this->quoteMail->adminRequestUrl($id)] + $contact;
        if (!$this->mail->sendConfigurationRequest($request, $share)) {
            error_log("Configuration request {$id}: admin e-mail not sent, the request stays in the admin");
        }
        $this->mail->sendConfigurationRequestReceipt($contact['email'], $name, $share);
        return $id;
    }

    public static function contact(array $form): array
    {
        $fields = LeadForm::fields($form, [], ['first_name' => 100, 'last_name' => 100, 'name' => 150, 'phone' => 30, 'message' => 5000]);
        $first = $fields['first_name'];
        $last = $fields['last_name'];
        if ($first === '' && $fields['name'] !== '') {
            $parts = preg_split('/\s+/', $fields['name'], 2);
            $first = is_array($parts) ? (string) $parts[0] : $fields['name'];
            $last = is_array($parts) && isset($parts[1]) ? (string) $parts[1] : '';
        }
        if ($first === '' || $last === '') {
            throw new DomainException('Indiquez votre prénom et votre nom : ils figureront sur le devis');
        }
        $email = is_scalar($form['email'] ?? null) ? strtolower(trim((string) $form['email'])) : '';
        if ($email === '') {
            throw new DomainException('Indiquez votre e-mail : le devis vous est envoyé par e-mail');
        }
        if (mb_strlen($email) > 200 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Adresse email invalide');
        }
        if ($fields['phone'] !== '' && preg_match('/^[0-9+().\s-]{6,30}$/', $fields['phone']) !== 1) {
            throw new DomainException('Numéro de téléphone invalide');
        }
        return ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $fields['phone'], 'message' => $fields['message']] + LeadForm::addresses($form);
    }

    private function estimate(array $configData): ?float
    {
        if (!FurniturePricing::canEstimate($configData)) {
            return null;
        }
        try {
            return (float) $this->pricing->estimate($configData)['price'];
        } catch (Throwable $e) {
            error_log('Configuration request: price estimate failed: ' . $e->getMessage());
            return null;
        }
    }

    private function estimate(array $configData): ?float
    {
        if (!FurniturePricing::canEstimate($configData)) {
            return null;
        }
        try {
            return (float) $this->pricing->estimate($configData)['price'];
        } catch (Throwable $e) {
            error_log('Configuration request: price estimate failed: ' . $e->getMessage());
            return null;
        }
    }
}

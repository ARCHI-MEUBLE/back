<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Config\Settings;
use App\Db\Connection;
use App\Domain\Email\EmailLogRepository;
use App\Domain\Email\ItemDisplayNameResolver;
use App\Domain\Model\ModelRepository;
use App\Domain\Order\OrderRepository;

final class EmailGatewayFactory
{
    public static function create(Settings $settings, Connection $db): EmailGateway
    {
        return new EmailGateway(
            self::mailer($settings, $db),
            new ItemDisplayNameResolver(new ModelRepository($db)),
            new OrderRepository($db),
            $settings->mail,
            $settings->frontendUrl,
        );
    }

    public static function quotes(Settings $settings, Connection $db): QuoteMailer
    {
        return new QuoteMailer(self::mailer($settings, $db), $settings->mail, $settings->frontendUrl);
    }

    private static function mailer(Settings $settings, Connection $db): Mailer
    {
        $simulated = $settings->mail->resendApiKey === null && !$settings->isProduction();
        $mailer = $simulated ? new NullMailer() : new ResendMailer($settings->mail->resendApiKey, $settings->mail->fromEmail);
        return new LoggingMailer($mailer, new EmailLogRepository($db), $simulated);
    }
}

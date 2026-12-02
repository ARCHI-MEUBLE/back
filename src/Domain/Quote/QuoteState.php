<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Lib\Clock;
use DateTimeImmutable;
use DateTimeZone;

final class QuoteState
{
    public static function now(Clock $clock): DateTimeImmutable
    {
        return $clock->now()->setTimezone(new DateTimeZone('Europe/Paris'));
    }

    public static function today(Clock $clock): string
    {
        return self::now($clock)->format('Y-m-d');
    }

    public static function of(array $quote, string $today): string
    {
        $status = (string) $quote['status'];
        return $status === 'sent' && substr((string) $quote['valid_until'], 0, 10) < $today ? 'expired' : $status;
    }

    public static function closedMessage(string $state): string
    {
        return match ($state) {
            'expired' => 'Ce devis a expiré : demandez-nous une nouvelle proposition.',
            'accepted' => 'Ce devis a déjà été accepté.',
            'declined' => 'Ce devis a été refusé.',
            'superseded' => 'Ce devis a été remplacé par une version plus récente : ouvrez le dernier e-mail reçu.',
            'withdrawn' => "Ce devis n'est plus valable.",
            default => 'Ce devis ne peut plus être modifié.',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Email;

use App\Domain\Invoice\InvoiceAmounts;
use App\Domain\Quote\QuoteDocumentBuilder;
use App\Lib\Html;

final class QuoteEmails
{
    private const ADMIN_EVENTS = [
        'accepted' => ['Devis accepté', 'a accepté le devis'],
        'declined' => ['Devis refusé', 'a refusé le devis'],
        'change_requested' => ['Modification demandée', 'demande une modification du devis'],
    ];

    public static function quoteSubject(array $quote): string
    {
        return 'Votre devis ArchiMeuble n° ' . $quote['number'];
    }

    public static function quote(array $quote, array $request, string $url, string $contact): string
    {
        $total = (float) $quote['total_ttc'];
        $rows = '<tr><td>' . Html::e($quote['furniture_name']) . "</td><td class='amount'>" . InvoiceAmounts::format($total) . ' TTC</td></tr>';
        foreach (QuoteDocumentBuilder::schedule($total, (float) $quote['deposit_percentage']) as $step) {
            $rows .= '<tr><td>' . Html::e($step['label']) . "</td><td class='amount'>" . InvoiceAmounts::format((float) $step['amount']) . '</td></tr>';
        }
        $message = trim((string) ($quote['message'] ?? '')) !== '' ? "<div class='quote'>" . CustomerEmailLayout::paragraphs((string) $quote['message']) . '</div>' : '';
        $validUntil = date('d/m/Y', (int) strtotime((string) $quote['valid_until']));
        $body = '<p>' . CustomerEmailLayout::greeting($request) . '</p>'
            . '<p>Merci pour votre demande. Voici notre devis pour votre meuble sur mesure : vous le trouverez aussi en pièce jointe.</p>'
            . $message
            . "<table class='summary'>{$rows}</table>"
            . '<p>Délai de fabrication et de livraison : <strong>' . Html::e($quote['lead_time']) . '</strong>.<br>Ce devis est valable jusqu\'au <strong>' . $validUntil . '</strong>.</p>'
            . CustomerEmailLayout::button($url, 'Voir et accepter le devis')
            . "<p class='muted'>Depuis cette page, vous pouvez accepter le devis et le régler en ligne, le refuser, ou nous demander une modification. Une question ? Écrivez-nous à " . self::mailto($contact) . '.</p>';
        return CustomerEmailLayout::page('Votre devis n° ' . Html::e($quote['number']), $body);
    }

    public static function messageSubject(): string
    {
        return 'Votre projet de meuble sur mesure - ArchiMeuble';
    }

    public static function message(array $request, string $message, string $contact): string
    {
        $body = '<p>' . CustomerEmailLayout::greeting($request) . '</p>'
            . "<div class='quote'>" . CustomerEmailLayout::paragraphs($message) . '</div>'
            . "<p class='muted'>Pour nous répondre, écrivez-nous à " . self::mailto($contact) . '.</p>';
        return CustomerEmailLayout::page('Votre projet ArchiMeuble', $body);
    }

    private static function mailto(string $email): string
    {
        return "<a href='mailto:" . Html::e($email) . "' style='color: #1A1917;'>" . Html::e($email) . '</a>';
    }

    public static function refusalSubject(): string
    {
        return 'Votre demande de devis - ArchiMeuble';
    }

    public static function refusal(array $request, string $reason): string
    {
        $why = trim($reason) !== '' ? "<div class='quote'>" . CustomerEmailLayout::paragraphs($reason) . '</div>' : '';
        $body = '<p>' . CustomerEmailLayout::greeting($request) . '</p>'
            . '<p>Merci pour l\'intérêt que vous portez à ArchiMeuble. Après étude de votre demande, nous ne pouvons malheureusement pas réaliser ce projet.</p>'
            . $why
            . "<p class='muted'>Vos coordonnées ne seront pas utilisées pour autre chose. Pour un autre projet, n'hésitez pas à nous écrire.</p>";
        return CustomerEmailLayout::page('Votre demande de devis', $body);
    }

    public static function adminSubject(string $event, array $quote, string $customer): string
    {
        return (self::ADMIN_EVENTS[$event][0] ?? 'Devis') . ' ' . $quote['number'] . ' - ' . $customer;
    }

    public static function admin(string $event, array $quote, string $customer, string $text, string $adminUrl): string
    {
        $verb = self::ADMIN_EVENTS[$event][1] ?? 'a répondu au devis';
        $body = '<p><strong>' . Html::e($customer) . '</strong> ' . $verb . ' <strong>' . Html::e($quote['number']) . '</strong> ('
            . Html::e($quote['furniture_name']) . ', ' . InvoiceAmounts::format((float) $quote['total_ttc']) . ' TTC).</p>'
            . "<div class='quote'>" . CustomerEmailLayout::paragraphs($text) . '</div>'
            . CustomerEmailLayout::button($adminUrl, 'Ouvrir la demande dans l\'admin');
        return CustomerEmailLayout::page(Html::e(self::ADMIN_EVENTS[$event][0] ?? 'Devis'), $body);
    }
}

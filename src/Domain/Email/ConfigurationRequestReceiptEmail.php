<?php

declare(strict_types=1);

namespace App\Domain\Email;

final class ConfigurationRequestReceiptEmail
{
    public static function subject(): string
    {
        return 'Nous avons bien reçu votre demande - ArchiMeuble';
    }

    public static function html(string $name, string $link): string
    {
        $year = date('Y');
        return "
        <!DOCTYPE html>
        <html lang='fr'>
        <head>
            <meta charset='utf-8'>
            <style>
                body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; line-height: 1.6; color: #1A1917; margin: 0; padding: 0; }
                .container { max-width: 600px; margin: 0 auto; padding: 40px 20px; }
                .header { text-align: center; margin-bottom: 40px; }
                .logo { font-size: 24px; font-weight: bold; text-decoration: none; color: #1A1917; }
                .content { background-color: #FAFAF9; padding: 40px; border: 1px solid #E8E6E3; }
                .button { display: inline-block; padding: 16px 32px; background-color: #1A1917; color: #FFFFFF !important; text-decoration: none; font-weight: 600; }
                .footer { text-align: center; margin-top: 40px; font-size: 12px; color: #706F6C; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <span class='logo'>ArchiMeuble</span>
                </div>
                <div class='content'>
                    <h2 style='margin-top: 0;'>Bonjour {$name},</h2>
                    <p>Merci pour votre demande de devis : un menuisier ArchiMeuble étudie votre meuble et vous envoie rapidement son devis par e-mail. Vous pourrez alors l'accepter et le régler en ligne, le refuser, ou nous demander une modification.</p>
                    <p>Vous pouvez retrouver ou modifier votre meuble à tout moment :</p>
                    <p style='text-align: center; margin: 30px 0;'>
                        <a href='{$link}' class='button'>Voir mon meuble</a>
                    </p>
                    <p style='font-size: 14px; color: #706F6C;'>Le prix affiché dans le configurateur est une estimation : le prix définitif figure sur le devis, avant tout paiement.</p>
                    <p style='font-size: 14px; color: #706F6C;'>Si vous n'êtes pas à l'origine de cette demande, vous pouvez ignorer cet e-mail.</p>
                </div>
                <div class='footer'>
                    <p>&copy; {$year} ArchiMeuble. Tous droits réservés.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
}

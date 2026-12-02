<?php

declare(strict_types=1);

namespace App\Domain\Email;

use App\Lib\Html;

final class CustomerEmailLayout
{
    public static function page(string $heading, string $body): string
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
                .quote { margin: 24px 0; padding: 16px 20px; background-color: #FFFFFF; border-left: 3px solid #1A1917; }
                .muted { font-size: 14px; color: #706F6C; }
                table.summary { width: 100%; border-collapse: collapse; margin: 24px 0; }
                table.summary td { padding: 8px 0; border-bottom: 1px solid #E8E6E3; font-size: 15px; }
                table.summary td.amount { text-align: right; font-weight: 600; }
                .footer { text-align: center; margin-top: 40px; font-size: 12px; color: #706F6C; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <span class='logo'>ArchiMeuble</span>
                </div>
                <div class='content'>
                    <h2 style='margin-top: 0;'>{$heading}</h2>
                    {$body}
                </div>
                <div class='footer'>
                    <p>&copy; {$year} ArchiMeuble. Tous droits réservés.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }

    public static function button(string $url, string $label): string
    {
        return "<p style='text-align: center; margin: 30px 0;'><a href='" . Html::e($url) . "' class='button'>" . Html::e($label) . '</a></p>';
    }

    public static function paragraphs(string $text): string
    {
        return nl2br(Html::e($text));
    }

    public static function greeting(array $request): string
    {
        $name = trim(($request['first_name'] ?? '') . ' ' . ($request['last_name'] ?? ''));
        return $name !== '' ? 'Bonjour ' . Html::e($name) . ',' : 'Bonjour,';
    }
}

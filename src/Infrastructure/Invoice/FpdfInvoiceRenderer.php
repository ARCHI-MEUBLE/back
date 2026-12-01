<?php

declare(strict_types=1);

namespace App\Infrastructure\Invoice;

use App\Domain\Invoice\InvoiceRenderer;
use App\Domain\Invoice\InvoiceSettings;

final class FpdfInvoiceRenderer implements InvoiceRenderer
{
    public function render(array $document): string
    {
        $pdf = new InvoicePdf('P', 'mm', 'A4');
        $pdf->SetTitle(InvoicePdf::latin($document['title'] . ' ' . $document['number']));
        $pdf->SetAuthor(InvoicePdf::latin((string) $document['seller']['seller_name']));
        $pdf->footerText = self::identity($document['seller']);
        $pdf->AliasNbPages();
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 22);
        $pdf->AddPage();
        $this->header($pdf, $document);
        $this->parties($pdf, $document);
        (new InvoicePdfTable($pdf))->render($document);
        $this->mentions($pdf, $document);
        return $pdf->Output('S');
    }

    public static function identity(array $seller): string
    {
        $parts = [(string) $seller['seller_name']];
        if (($seller['legal_status'] ?? '') === InvoiceSettings::STATUS_INDIVIDUAL) {
            $parts[0] .= ' (EI)';
        } elseif (($seller['legal_form'] ?? '') !== '') {
            $parts[] = $seller['legal_form'] . (($seller['share_capital'] ?? '') !== '' ? ' au capital de ' . $seller['share_capital'] : '');
        }
        if (($seller['siren'] ?? '') !== '') {
            $parts[] = (strlen(preg_replace('/\s+/', '', (string) $seller['siren']) ?? '') === 14 ? 'SIRET ' : 'SIREN ') . $seller['siren'];
        }
        foreach (['registration' => '', 'vat_number' => 'TVA intracommunautaire '] as $key => $label) {
            if (($seller[$key] ?? '') !== '') {
                $parts[] = $label . $seller[$key];
            }
        }
        return implode(' · ', $parts);
    }

    private function header(InvoicePdf $pdf, array $document): void
    {
        $seller = $document['seller'];
        $top = $pdf->GetY();
        $pdf->SetFont('Helvetica', 'B', 14);
        $pdf->Cell(100, 7, InvoicePdf::latin((string) $seller['seller_name']), 0, 1);
        $pdf->SetFont('Helvetica', '', 8.5);
        $status = ($seller['legal_status'] ?? '') === InvoiceSettings::STATUS_INDIVIDUAL ? 'Entrepreneur individuel (EI)' : trim(($seller['legal_form'] ?? '') . (($seller['share_capital'] ?? '') !== '' ? ' au capital de ' . $seller['share_capital'] : ''));
        $siren = ($seller['siren'] ?? '') !== '' ? 'SIREN/SIRET : ' . $seller['siren'] : '';
        $vat = ($seller['vat_number'] ?? '') !== '' ? 'TVA intracommunautaire : ' . $seller['vat_number'] : '';
        $contact = trim(($seller['phone'] ?? '') . (($seller['phone'] ?? '') !== '' && ($seller['email'] ?? '') !== '' ? ' · ' : '') . ($seller['email'] ?? ''));
        foreach ([$status, (string) $seller['address'], $siren, (string) ($seller['registration'] ?? ''), $vat, $contact] as $line) {
            if (trim($line) !== '') {
                $pdf->Cell(100, 4.2, InvoicePdf::latin($line), 0, 1);
            }
        }
        $bottom = $pdf->GetY();
        $pdf->SetXY(115, $top);
        $pdf->SetFont('Helvetica', 'B', 15);
        $pdf->Cell(80, 8, InvoicePdf::latin($document['title']), 0, 2, 'R');
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(80, 5.5, InvoicePdf::latin('N° ' . $document['number']), 0, 2, 'R');
        $pdf->SetFont('Helvetica', '', 8.5);
        $rows = ["Date d'émission : " . $document['issued_on'], $document['sale_date_label'] . ' : ' . $document['sale_date'], 'Commande n° ' . $document['order']['number'] . ($document['order']['date'] !== '' ? ' du ' . $document['order']['date'] : '')];
        foreach ($rows as $row) {
            $pdf->Cell(80, 4.5, InvoicePdf::latin($row), 0, 2, 'R');
        }
        $pdf->SetY(max($bottom, $pdf->GetY()) + 6);
    }

    private function parties(InvoicePdf $pdf, array $document): void
    {
        $customer = $document['customer'];
        $identity = array_map('strval', [$customer['name'], $customer['billing_address'], $customer['email'], $customer['phone']]);
        $blocks = [['Facturé à', array_filter($identity, static fn(string $line): bool => trim($line) !== '')]];
        if ($customer['shipping_address'] !== null) {
            $blocks[] = ['Adresse de livraison', [$customer['shipping_address']]];
        }
        $top = $pdf->GetY();
        $bottom = $top;
        foreach ($blocks as $index => [$title, $lines]) {
            $pdf->SetXY(15 + $index * 92, $top);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->Cell(88, 5, InvoicePdf::latin(mb_strtoupper($title)), 'B', 2);
            $pdf->SetFont('Helvetica', '', 9);
            foreach ($lines as $line) {
                foreach ($pdf->wrap((string) $line, 88) as $wrapped) {
                    $pdf->Cell(88, 4.5, $wrapped, 0, 2);
                }
            }
            $bottom = max($bottom, $pdf->GetY());
        }
        $pdf->SetXY(15, $bottom + 4);
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->Cell(180, 5, InvoicePdf::latin("Nature de l'opération : " . $document['nature']), 0, 1);
        $pdf->Ln(2);
    }

    private function mentions(InvoicePdf $pdf, array $document): void
    {
        $pdf->Ln(4);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->paragraph($document['payment'], 5);
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(70, 70, 70);
        foreach ($document['mentions'] as $mention) {
            $pdf->paragraph($mention, 3.6);
            $pdf->Ln(1);
        }
        $pdf->SetTextColor(0, 0, 0);
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Invoice;

use App\Domain\Invoice\InvoiceSettings;
use App\Domain\Quote\QuoteRenderer;

final class FpdfQuoteRenderer implements QuoteRenderer
{
    public function render(array $document): string
    {
        $pdf = new InvoicePdf('P', 'mm', 'A4');
        $pdf->SetTitle(InvoicePdf::latin('Devis ' . $document['number']));
        $pdf->SetAuthor(InvoicePdf::latin((string) $document['seller']['seller_name']));
        $pdf->footerText = FpdfInvoiceRenderer::identity($document['seller']);
        $pdf->AliasNbPages();
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 22);
        $pdf->AddPage();
        $this->header($pdf, $document);
        $this->customer($pdf, $document);
        (new InvoicePdfTable($pdf))->render($document);
        $this->conditions($pdf, $document);
        $this->signature($pdf);
        return $pdf->Output('S');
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
        $pdf->Cell(80, 8, 'DEVIS', 0, 2, 'R');
        $pdf->SetFont('Helvetica', 'B', 10);
        $version = (int) ($document['version'] ?? 1) > 1 ? ' (version ' . (int) $document['version'] . ')' : '';
        $pdf->Cell(80, 5.5, InvoicePdf::latin('N° ' . $document['number'] . $version), 0, 2, 'R');
        $pdf->SetFont('Helvetica', '', 8.5);
        foreach (['Date : ' . $document['issued_on'], "Valable jusqu'au : " . $document['valid_until']] as $row) {
            $pdf->Cell(80, 4.5, InvoicePdf::latin($row), 0, 2, 'R');
        }
        $pdf->SetY(max($bottom, $pdf->GetY()) + 6);
    }

    private function customer(InvoicePdf $pdf, array $document): void
    {
        $customer = $document['customer'];
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->Cell(88, 5, 'CLIENT', 'B', 1);
        $pdf->SetFont('Helvetica', '', 9);
        foreach ([$customer['name'], $customer['address'] ?? '', $customer['email'], $customer['phone']] as $line) {
            foreach (trim((string) $line) !== '' ? $pdf->wrap(trim((string) $line), 88) : [] as $part) {
                $pdf->Cell(88, 4.5, $part, 0, 1);
            }
        }
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->Cell(180, 5, InvoicePdf::latin('Objet : ' . $document['nature']), 0, 1);
        $place = trim((string) ($customer['installation_address'] ?? ''));
        if ($place !== '' && $place !== trim((string) ($customer['address'] ?? ''))) {
            $pdf->paragraph('Lieu de pose : ' . $place, 5);
        }
        if (trim((string) ($document['message'] ?? '')) !== '') {
            $pdf->SetFont('Helvetica', 'I', 8.5);
            $pdf->paragraph((string) $document['message'], 4.2);
        }
        $pdf->Ln(2);
    }

    private function conditions(InvoicePdf $pdf, array $document): void
    {
        $pdf->Ln(5);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->paragraph('Conditions', 5);
        $pdf->SetFont('Helvetica', '', 8.5);
        foreach ($document['conditions'] as $condition) {
            $pdf->paragraph('- ' . $condition, 4.2);
        }
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetTextColor(70, 70, 70);
        foreach ($document['mentions'] as $mention) {
            $pdf->paragraph($mention, 3.6);
            $pdf->Ln(1);
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    private function signature(InvoicePdf $pdf): void
    {
        if (!$pdf->fits(30)) {
            $pdf->AddPage();
        }
        $pdf->Ln(4);
        $pdf->SetX(105);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->Cell(90, 5, InvoicePdf::latin('Bon pour accord (date, nom et signature du client)'), 'LTR', 2);
        $pdf->Cell(90, 20, '', 'LBR', 1);
        $pdf->SetFont('Helvetica', '', 7.5);
        $pdf->SetX(105);
        $pdf->Cell(90, 4, InvoicePdf::latin('Ou acceptation en ligne depuis le lien reçu par e-mail.'), 0, 1);
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Invoice;

use App\Domain\Invoice\InvoiceAmounts;

final class InvoicePdfTable
{
    private const COLUMNS = [['Désignation', 78, 'L'], ['Qté', 12, 'C'], ['P.U. HT', 24, 'R'], ['TVA', 16, 'C'], ['Total HT', 25, 'R'], ['Total TTC', 25, 'R']];
    private const TOTAL_LABELS = ['invoice' => 'Total', 'deposit' => 'Acompte', 'balance' => 'Solde', 'credit_note' => 'Avoir', 'quote' => 'Total'];

    public function __construct(private readonly InvoicePdf $pdf) {}

    public function render(array $document): void
    {
        $withVat = (float) $document['vat_rate'] > 0;
        if (!in_array($document['kind'], ['invoice', 'quote'], true)) {
            $this->pdf->SetFont('Helvetica', 'B', 9);
            $this->pdf->Cell(180, 6, InvoicePdf::latin($document['kind'] === 'credit_note' ? 'Rappel de la commande remboursée' : 'Détail de la commande'), 0, 1);
        }
        $this->headerRow();
        foreach ($document['lines'] as $line) {
            $this->row($line, $withVat);
        }
        $this->pdf->Ln(3);
        $this->summary($document, $withVat);
    }

    private function headerRow(): void
    {
        $this->pdf->SetFont('Helvetica', 'B', 8.5);
        $this->pdf->SetFillColor(235, 231, 222);
        foreach (self::COLUMNS as [$label, $width, $align]) {
            $this->pdf->Cell($width, 7, InvoicePdf::latin($label), 0, 0, $align, true);
        }
        $this->pdf->Ln();
    }

    private function row(array $line, bool $withVat): void
    {
        $this->pdf->SetFont('Helvetica', '', 8.5);
        $text = $this->pdf->wrap((string) $line['designation'], self::COLUMNS[0][1]);
        $height = max(1, count($text)) * 4.4 + 2;
        if (!$this->pdf->fits($height)) {
            $this->pdf->AddPage();
            $this->headerRow();
            $this->pdf->SetFont('Helvetica', '', 8.5);
        }
        $x = $this->pdf->GetX();
        $y = $this->pdf->GetY();
        foreach ($text as $index => $part) {
            $this->pdf->SetXY($x, $y + 1 + $index * 4.4);
            $this->pdf->Cell(self::COLUMNS[0][1], 4.4, $part);
        }
        $values = [
            (string) $line['quantity'],
            InvoiceAmounts::format((float) $line['unit_ht']),
            $withVat ? InvoiceAmounts::rate((float) $line['vat_rate']) : '—',
            InvoiceAmounts::format((float) $line['total_ht']),
            InvoiceAmounts::format((float) $line['total_ttc']),
        ];
        $this->pdf->SetXY($x + self::COLUMNS[0][1], $y);
        foreach ($values as $index => $value) {
            [, $width, $align] = self::COLUMNS[$index + 1];
            $this->pdf->Cell($width, $height, InvoicePdf::latin($value), 0, 0, $align);
        }
        $this->pdf->SetXY($x, $y + $height);
        $this->pdf->SetDrawColor(220, 215, 205);
        $this->pdf->Line($x, $y + $height, $x + 180, $y + $height);
    }

    private function summary(array $document, bool $withVat): void
    {
        $rows = [];
        foreach ($document['summary'] as [$label, $amount]) {
            $rows[] = [$label, InvoiceAmounts::format((float) $amount), false];
        }
        $prefix = self::TOTAL_LABELS[$document['kind']];
        $totals = $document['totals'];
        if ($withVat) {
            $rows[] = [$prefix . ' HT', InvoiceAmounts::format((float) $totals['ht']), false];
            $rows[] = ['TVA ' . InvoiceAmounts::rate((float) $document['vat_rate']), InvoiceAmounts::format((float) $totals['vat']), false];
            $rows[] = [$prefix . ' TTC', InvoiceAmounts::format((float) $totals['ttc']), true];
        } else {
            $rows[] = [$prefix . ' (TVA non applicable)', InvoiceAmounts::format((float) $totals['ttc']), true];
        }
        if ($document['kind'] === 'quote') {
            foreach ($document['schedule'] as $step) {
                $rows[] = [$step['label'], InvoiceAmounts::format((float) $step['amount']), false];
            }
        } elseif ($document['kind'] !== 'credit_note') {
            $rows[] = ['Montant réglé', InvoiceAmounts::format((float) $totals['ttc']), false];
            $rows[] = ['Reste à payer sur ce document', InvoiceAmounts::format(0), false];
        }
        foreach ($rows as [$label, $value, $strong]) {
            $lines = $this->pdf->wrap($label, 70);
            $height = count($lines) * 5;
            if (!$this->pdf->fits($height)) {
                $this->pdf->AddPage();
            }
            $this->pdf->SetFont('Helvetica', $strong ? 'B' : '', $strong ? 10 : 8.5);
            $y = $this->pdf->GetY();
            foreach ($lines as $index => $part) {
                $this->pdf->SetXY(85, $y + $index * 5);
                $this->pdf->Cell(70, 5, $part, 0, 0, 'R');
            }
            $this->pdf->SetXY(155, $y);
            $this->pdf->Cell(40, $height, InvoicePdf::latin($value), $strong ? 'T' : 0, 1, 'R');
        }
    }
}

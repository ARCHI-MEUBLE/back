<?php

declare(strict_types=1);

namespace App\Infrastructure\Invoice;

use FPDF;

final class InvoicePdf extends FPDF
{
    public string $footerText = '';

    public static function latin(string $value): string
    {
        $converted = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
        return is_string($converted) ? $converted : $value;
    }

    public function fits(float $height): bool
    {
        return $this->GetY() + $height <= $this->PageBreakTrigger;
    }

    public function wrap(string $value, float $width): array
    {
        $lines = [];
        $paragraphs = preg_split('/\R/', self::latin($value));
        foreach (is_array($paragraphs) ? $paragraphs : [] as $paragraph) {
            $current = '';
            $words = preg_split('/ +/', $paragraph);
            foreach (is_array($words) ? $words : [] as $word) {
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($current !== '' && $this->GetStringWidth($candidate) > $width - 2) {
                    $lines[] = $current;
                    $candidate = $word;
                }
                $current = $candidate;
            }
            $lines[] = $current;
        }
        return $lines;
    }

    public function paragraph(string $value, float $lineHeight, string $align = 'L'): void
    {
        $width = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        foreach ($this->wrap($value, $width) as $line) {
            if (!$this->fits($lineHeight)) {
                $this->AddPage();
            }
            $this->Cell($width, $lineHeight, $line, 0, 1, $align);
        }
    }

    public function Footer(): void
    {
        $this->SetY(-16);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(110, 110, 110);
        $width = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->Cell($width, 4, self::latin($this->footerText), 0, 1, 'C');
        $this->Cell($width, 4, self::latin('Page ' . $this->PageNo() . '/{nb}'), 0, 0, 'C');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Invoice;

interface InvoiceRenderer
{
    public function render(array $document): string;
}

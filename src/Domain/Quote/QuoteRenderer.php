<?php

declare(strict_types=1);

namespace App\Domain\Quote;

interface QuoteRenderer
{
    public function render(array $document): string;
}

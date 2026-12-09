<?php

declare(strict_types=1);

namespace App\Domain\Advice;

final class AdviceSlug
{
    private const MAX_LENGTH = 80;
    private const ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u',
        'ü' => 'u', 'ú' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
    ];

    public static function from(string $title): string
    {
        $ascii = strtr(mb_strtolower($title), self::ACCENTS);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
        $slug = rtrim(substr($slug, 0, self::MAX_LENGTH), '-');
        return $slug === '' ? 'conseil' : $slug;
    }
}

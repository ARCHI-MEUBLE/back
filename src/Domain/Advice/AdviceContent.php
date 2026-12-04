<?php

declare(strict_types=1);

namespace App\Domain\Advice;

use App\Domain\Shared\DomainException;

final class AdviceContent
{
    public const MAX_BLOCKS = 200;
    private const MAX_TEXT = 5000;
    private const MAX_ITEMS = 50;
    private const MAX_ITEM = 500;
    private const MAX_SHORT = 300;
    private const WORDS_PER_MINUTE = 200;

    public static function normalize(mixed $blocks): array
    {
        if (!is_array($blocks) || !array_is_list($blocks)) {
            throw new DomainException('Contenu invalide');
        }
        if (count($blocks) > self::MAX_BLOCKS) {
            throw new DomainException(sprintf('Trop de blocs (%d maximum)', self::MAX_BLOCKS));
        }
        $clean = [];
        foreach ($blocks as $block) {
            $normalized = is_array($block) ? self::block($block) : throw new DomainException('Bloc invalide');
            if ($normalized !== null) {
                $clean[] = $normalized;
            }
        }
        return $clean;
    }

    public static function readingMinutes(array $blocks): int
    {
        $words = 0;
        foreach ($blocks as $block) {
            $texts = array_merge([$block['text'] ?? '', $block['caption'] ?? ''], $block['items'] ?? []);
            foreach ($texts as $text) {
                $words += (int) preg_match_all('/\S+/u', (string) $text);
            }
        }
        return max(1, (int) ceil($words / self::WORDS_PER_MINUTE));
    }

    public static function imageUrl(mixed $value): ?string
    {
        $url = trim(is_string($value) ? $value : '');
        if ($url === '') {
            return null;
        }
        if (mb_strlen($url) > 500 || preg_match('#^(/(?!/)|https?://)\S+$#', $url) !== 1) {
            throw new DomainException("Adresse d'image invalide");
        }
        return $url;
    }

    public static function text(mixed $value, int $max, string $label): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", is_string($value) ? $value : ''));
        if (mb_strlen($text) > $max) {
            throw new DomainException(sprintf('%s trop long (%d caractères maximum)', $label, $max));
        }
        return $text;
    }

    private static function block(array $block): ?array
    {
        return match ($block['type'] ?? null) {
            'heading' => self::withText(['type' => 'heading', 'level' => ($block['level'] ?? 2) === 3 ? 3 : 2], $block, self::MAX_SHORT),
            'paragraph' => self::withText(['type' => 'paragraph'], $block, self::MAX_TEXT),
            'tip' => self::tip($block),
            'image' => self::image($block),
            'list' => self::list($block),
            default => throw new DomainException('Type de bloc inconnu'),
        };
    }

    private static function withText(array $base, array $block, int $max): ?array
    {
        $text = self::text($block['text'] ?? '', $max, 'Texte');
        return $text === '' ? null : $base + ['text' => $text];
    }

    private static function tip(array $block): ?array
    {
        $tip = self::withText(['type' => 'tip'], $block, self::MAX_TEXT);
        return $tip === null ? null : $tip + ['title' => self::text($block['title'] ?? '', self::MAX_SHORT, 'Titre')];
    }

    private static function image(array $block): ?array
    {
        $url = self::imageUrl($block['url'] ?? '');
        if ($url === null) {
            return null;
        }
        return [
            'type' => 'image',
            'url' => $url,
            'alt' => self::text($block['alt'] ?? '', self::MAX_SHORT, 'Description'),
            'caption' => self::text($block['caption'] ?? '', self::MAX_SHORT, 'Légende'),
        ];
    }

    private static function list(array $block): ?array
    {
        $items = is_array($block['items'] ?? null) ? array_values($block['items']) : [];
        if (count($items) > self::MAX_ITEMS) {
            throw new DomainException(sprintf('Trop d\'éléments dans une liste (%d maximum)', self::MAX_ITEMS));
        }
        $items = array_values(array_filter(array_map(fn(mixed $item): string => self::text($item, self::MAX_ITEM, 'Élément'), $items), fn(string $item): bool => $item !== ''));
        return $items === [] ? null : ['type' => 'list', 'ordered' => ($block['ordered'] ?? false) === true, 'items' => $items];
    }
}

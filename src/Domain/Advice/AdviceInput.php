<?php

declare(strict_types=1);

namespace App\Domain\Advice;

use App\Domain\Shared\DomainException;

final class AdviceInput
{
    private const STATUSES = ['draft', 'published'];

    public static function forCreate(array $input): array
    {
        return self::fields($input) + ['title' => self::title($input['title'] ?? '')];
    }

    public static function forUpdate(array $input): array
    {
        $data = self::fields($input);
        if (array_key_exists('title', $input)) {
            $data['title'] = self::title($input['title']);
        }
        return $data;
    }

    private static function fields(array $input): array
    {
        $data = [];
        if (array_key_exists('excerpt', $input)) {
            $data['excerpt'] = AdviceContent::text($input['excerpt'], 300, 'Résumé');
        }
        if (array_key_exists('category', $input)) {
            $data['category'] = (string) preg_replace('/\s+/u', ' ', AdviceContent::text($input['category'], 60, 'Catégorie'));
        }
        if (array_key_exists('cover_image_url', $input)) {
            $data['cover_image_url'] = AdviceContent::imageUrl($input['cover_image_url']);
        }
        if (array_key_exists('cover_image_alt', $input)) {
            $data['cover_image_alt'] = AdviceContent::text($input['cover_image_alt'], 300, 'Description');
        }
        if (array_key_exists('content', $input)) {
            $data['content'] = AdviceContent::normalize($input['content']);
        }
        if (array_key_exists('status', $input)) {
            $data['status'] = in_array($input['status'], self::STATUSES, true) ? $input['status'] : throw new DomainException('Statut invalide');
        }
        return $data;
    }

    private static function title(mixed $value): string
    {
        $title = (string) preg_replace('/\s+/u', ' ', AdviceContent::text($value, 150, 'Titre'));
        if ($title === '') {
            throw new DomainException('Le titre est obligatoire');
        }
        return $title;
    }
}

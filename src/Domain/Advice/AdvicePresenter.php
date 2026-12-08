<?php

declare(strict_types=1);

namespace App\Domain\Advice;

final class AdvicePresenter
{
    public static function summary(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title' => $row['title'],
            'excerpt' => $row['excerpt'],
            'category' => $row['category'],
            'cover_image_url' => $row['cover_image_url'],
            'cover_image_alt' => $row['cover_image_alt'],
            'reading_minutes' => (int) $row['reading_minutes'],
            'status' => $row['status'],
            'published_at' => $row['published_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }

    public static function full(array $row): array
    {
        $content = json_decode((string) ($row['content'] ?? '[]'), true);
        return self::summary($row) + ['content' => is_array($content) ? $content : []];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Advice;

use App\Db\Connection;
use App\Lib\Json;

final class AdviceRepository
{
    private const SUMMARY = 'id, slug, title, excerpt, category, cover_image_url, cover_image_alt, reading_minutes, status, published_at, created_at, updated_at';
    private const COLUMNS = ['title', 'excerpt', 'category', 'cover_image_url', 'cover_image_alt', 'content', 'status'];

    public function __construct(private readonly Connection $db) {}

    public function summaries(bool $publishedOnly): array
    {
        $where = $publishedOnly ? "WHERE status = 'published' " : '';
        return $this->db->query('SELECT ' . self::SUMMARY . ' FROM advice_articles ' . $where . 'ORDER BY COALESCE(published_at, created_at) DESC, id DESC');
    }

    public function findById(int $id): ?array
    {
        return $this->db->queryOne('SELECT ' . self::SUMMARY . ', content FROM advice_articles WHERE id = ?', [$id]);
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        return $this->db->queryOne('SELECT ' . self::SUMMARY . ", content FROM advice_articles WHERE slug = ? AND status = 'published'", [$slug]);
    }

    public function create(array $data): array
    {
        $data += ['excerpt' => '', 'category' => '', 'cover_image_url' => null, 'cover_image_alt' => '', 'content' => [], 'status' => 'draft'];
        $slug = $this->uniqueSlug(AdviceSlug::from($data['title']));
        $id = $this->db->insertReturningId(
            'INSERT INTO advice_articles (slug, title, excerpt, category, cover_image_url, cover_image_alt, content, reading_minutes, status, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?::jsonb, ?, ?, CASE WHEN CAST(? AS TEXT) = \'published\' THEN CURRENT_TIMESTAMP END) RETURNING id',
            [
                $slug, $data['title'], $data['excerpt'], $data['category'], $data['cover_image_url'], $data['cover_image_alt'],
                Json::encode($data['content']), AdviceContent::readingMinutes($data['content']), $data['status'], $data['status'],
            ],
        );
        return ['id' => $id, 'slug' => $slug];
    }

    public function update(int $id, array $data): bool
    {
        $sets = [];
        $params = [];
        foreach (self::COLUMNS as $column) {
            if (!array_key_exists($column, $data)) {
                continue;
            }
            if ($column === 'content') {
                $sets[] = 'content = ?::jsonb, reading_minutes = ?';
                array_push($params, Json::encode($data['content']), AdviceContent::readingMinutes($data['content']));
                continue;
            }
            $sets[] = $column . ' = ?';
            $params[] = $data[$column];
        }
        if ($sets === []) {
            return false;
        }
        if (($data['status'] ?? null) === 'published') {
            $sets[] = 'published_at = COALESCE(published_at, CURRENT_TIMESTAMP)';
        }
        $sets[] = 'updated_at = CURRENT_TIMESTAMP';
        $params[] = $id;
        $this->db->execute('UPDATE advice_articles SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
        return true;
    }

    public function delete(int $id): bool
    {
        return $this->db->execute('DELETE FROM advice_articles WHERE id = ?', [$id]) > 0;
    }

    private function uniqueSlug(string $base): string
    {
        $slug = $base;
        for ($suffix = 2; $this->db->scalar('SELECT 1 FROM advice_articles WHERE slug = ?', [$slug]) !== null; $suffix++) {
            $slug = $base . '-' . $suffix;
        }
        return $slug;
    }
}

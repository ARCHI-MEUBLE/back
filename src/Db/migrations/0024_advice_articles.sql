-- 0024 advice_articles: the « Conseils » pages of the site, written by the cabinetmaker in the admin.
-- An article is a title, a summary, a category (free text, the public filters are built from the published ones),
-- a cover image and an ordered list of content blocks (heading, paragraph, image, list, tip) kept as JSON: a new kind
-- of block never needs a migration. The back validates every block before saving.
-- status draft|published: a draft is only visible in the admin. published_at is set the first time the article is
-- published and kept afterwards, so unpublishing then publishing again does not change its date.
-- reading_minutes is computed at save time so the public list never has to read the content.

CREATE TABLE IF NOT EXISTS advice_articles (
    id SERIAL PRIMARY KEY,
    slug TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    excerpt TEXT NOT NULL DEFAULT '',
    category TEXT NOT NULL DEFAULT '',
    cover_image_url TEXT,
    cover_image_alt TEXT NOT NULL DEFAULT '',
    content JSONB NOT NULL DEFAULT '[]'::jsonb,
    reading_minutes INTEGER NOT NULL DEFAULT 1,
    status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'published')),
    published_at TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS advice_articles_status_idx ON advice_articles (status, published_at DESC);

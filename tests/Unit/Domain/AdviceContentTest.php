<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Advice\AdviceContent;
use App\Domain\Advice\AdviceSlug;
use App\Domain\Shared\DomainException;
use PHPUnit\Framework\TestCase;

final class AdviceContentTest extends TestCase
{
    public function testKeepsEveryKindOfBlockAndDropsTheEmptyOnes(): void
    {
        $blocks = AdviceContent::normalize([
            ['type' => 'heading', 'level' => 3, 'text' => '  Entretien  '],
            ['type' => 'heading', 'level' => 9, 'text' => 'Niveau inconnu'],
            ['type' => 'paragraph', 'text' => "Un\r\ndeux", 'ignored' => 'x'],
            ['type' => 'paragraph', 'text' => '   '],
            ['type' => 'image', 'url' => '/uploads/catalogue/a.jpg', 'alt' => 'Chêne', 'caption' => ''],
            ['type' => 'image', 'url' => ''],
            ['type' => 'list', 'ordered' => true, 'items' => ['Un', '', 'Deux']],
            ['type' => 'list', 'items' => ['', ' ']],
            ['type' => 'tip', 'title' => 'Astuce', 'text' => 'Aérer la pièce'],
        ]);

        self::assertSame([
            ['type' => 'heading', 'level' => 3, 'text' => 'Entretien'],
            ['type' => 'heading', 'level' => 2, 'text' => 'Niveau inconnu'],
            ['type' => 'paragraph', 'text' => "Un\ndeux"],
            ['type' => 'image', 'url' => '/uploads/catalogue/a.jpg', 'alt' => 'Chêne', 'caption' => ''],
            ['type' => 'list', 'ordered' => true, 'items' => ['Un', 'Deux']],
            ['type' => 'tip', 'text' => 'Aérer la pièce', 'title' => 'Astuce'],
        ], $blocks);
    }

    public function testRejectsAnUnknownKindOfBlock(): void
    {
        $this->expectException(DomainException::class);
        AdviceContent::normalize([['type' => 'script', 'text' => '<script>']]);
    }

    public function testRejectsContentThatIsNotAList(): void
    {
        $this->expectException(DomainException::class);
        AdviceContent::normalize(['type' => 'paragraph']);
    }

    public function testRejectsTooManyBlocks(): void
    {
        $this->expectException(DomainException::class);
        AdviceContent::normalize(array_fill(0, AdviceContent::MAX_BLOCKS + 1, ['type' => 'paragraph', 'text' => 'a']));
    }

    public function testRejectsTooLongText(): void
    {
        $this->expectException(DomainException::class);
        AdviceContent::normalize([['type' => 'heading', 'text' => str_repeat('a', 301)]]);
    }

    public function testOnlyAcceptsImagesFromTheSiteOrHttp(): void
    {
        self::assertSame('/uploads/a.jpg', AdviceContent::imageUrl('/uploads/a.jpg'));
        self::assertSame('https://example.com/a.jpg', AdviceContent::imageUrl('https://example.com/a.jpg'));
        self::assertNull(AdviceContent::imageUrl('  '));
        foreach (['javascript:alert(1)', '//evil.example/a.jpg', 'data:image/png;base64,AAAA', '/a b.jpg', 'ftp://x/a.jpg'] as $url) {
            try {
                AdviceContent::imageUrl($url);
                self::fail('Accepted ' . $url);
            } catch (DomainException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testReadingTimeCountsWordsAndNeverDropsBelowOneMinute(): void
    {
        self::assertSame(1, AdviceContent::readingMinutes([]));
        $words = trim(str_repeat('étagère ', 450));
        self::assertSame(3, AdviceContent::readingMinutes([['type' => 'paragraph', 'text' => $words]]));
        self::assertSame(2, AdviceContent::readingMinutes([['type' => 'list', 'items' => [trim(str_repeat('mot ', 250))]]]));
    }

    public function testSlugsHaveNoAccentsOrSymbols(): void
    {
        self::assertSame('comment-entretenir-un-meuble-en-chene', AdviceSlug::from('Comment entretenir un meuble en chêne ?'));
        self::assertSame('l-ete-a-la-maison-oeuvre', AdviceSlug::from("L'été à la maison : œuvre"));
        self::assertSame('conseil', AdviceSlug::from('?!…'));
        self::assertLessThanOrEqual(80, strlen(AdviceSlug::from(str_repeat('mot ', 60))));
    }
}

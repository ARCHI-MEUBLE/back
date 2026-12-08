<?php

declare(strict_types=1);

namespace Tests\Contract\Content;

use Tests\Support\ContractTestCase;

final class AdviceTest extends ContractTestCase
{
    private const ADMIN = '/backend/api/admin/advice.php';
    private const PUBLIC = '/backend/api/advice.php';

    public function testAdminRoutesRequireASession(): void
    {
        $guest = $this->client();
        $this->assertSnapshot('advice.admin.unauthorized', $guest->get(self::ADMIN));
        self::assertSame(401, $guest->post(self::ADMIN, ['title' => 'Intrus'])->status);
        self::assertSame(401, $guest->delete(self::ADMIN . '?id=1')->status);
    }

    public function testDraftsStayHiddenUntilPublishedThenKeepTheirDate(): void
    {
        $admin = $this->admin();
        $created = $admin->post(self::ADMIN, [
            'title' => 'Entretenir un plan de travail en chêne',
            'excerpt' => 'Les gestes simples.',
            'category' => 'Entretien',
            'cover_image_url' => '/uploads/catalogue/cover.jpg',
            'cover_image_alt' => 'Plan de travail',
            'content' => [
                ['type' => 'heading', 'level' => 2, 'text' => 'Au quotidien'],
                ['type' => 'paragraph', 'text' => 'Un chiffon doux suffit.'],
                ['type' => 'image', 'url' => '/uploads/catalogue/a.jpg', 'alt' => 'Chiffon', 'caption' => 'Sans eau stagnante'],
            ],
        ]);
        $this->assertSnapshot('advice.admin.create', $created);
        $id = (int) $created->data()['id'];
        $slug = (string) $created->data()['slug'];
        self::assertSame('entretenir-un-plan-de-travail-en-chene', $slug);

        $this->assertSnapshot('advice.public.draft.missing', $this->client()->get(self::PUBLIC . '?slug=' . $slug));
        self::assertSame([], array_column($this->client()->get(self::PUBLIC)->data()['articles'], 'slug'));

        $draft = $admin->get(self::ADMIN . '?id=' . $id);
        $this->assertSnapshot('advice.admin.get', $draft);
        self::assertNull($draft->data()['article']['published_at']);
        self::assertCount(3, $draft->data()['article']['content']);

        $this->assertSnapshot('advice.admin.publish', $admin->put(self::ADMIN, ['id' => $id, 'status' => 'published']));
        $published = $this->client()->get(self::PUBLIC . '?slug=' . $slug);
        $this->assertSnapshot('advice.public.article', $published);
        $publishedAt = $published->data()['article']['published_at'];
        self::assertNotNull($publishedAt);
        $list = $this->client()->get(self::PUBLIC);
        $this->assertSnapshot('advice.public.list', $list);
        self::assertSame([$slug], array_column($list->data()['articles'], 'slug'));
        self::assertArrayNotHasKey('content', $list->data()['articles'][0]);

        $admin->put(self::ADMIN, ['id' => $id, 'status' => 'draft']);
        self::assertSame(404, $this->client()->get(self::PUBLIC . '?slug=' . $slug)->status);
        $admin->put(self::ADMIN, ['id' => $id, 'status' => 'published', 'title' => 'Titre revu']);
        $again = $this->client()->get(self::PUBLIC . '?slug=' . $slug)->data()['article'];
        self::assertSame($publishedAt, $again['published_at']);
        self::assertSame('Titre revu', $again['title']);

        $this->assertSnapshot('advice.admin.delete', $admin->delete(self::ADMIN . '?id=' . $id));
        $this->assertSnapshot('advice.admin.delete.missing', $admin->delete(self::ADMIN . '?id=' . $id));
    }

    public function testRefusesInvalidInput(): void
    {
        $admin = $this->admin();
        $this->assertSnapshot('advice.admin.create.no-title', $admin->post(self::ADMIN, ['excerpt' => 'sans titre']));
        $this->assertSnapshot('advice.admin.create.bad-block', $admin->post(self::ADMIN, ['title' => 'Bloc piégé', 'content' => [['type' => 'script', 'text' => 'x']]]));
        self::assertSame(400, $admin->post(self::ADMIN, ['title' => 'Image piégée', 'cover_image_url' => 'javascript:alert(1)'])->status);
        self::assertSame(400, $admin->post(self::ADMIN, ['title' => 'Statut piégé', 'status' => 'archived'])->status);
        $this->assertSnapshot('advice.admin.update.missing', $admin->put(self::ADMIN, ['id' => 999999, 'title' => 'Fantôme']));
    }

    public function testTwoArticlesWithTheSameTitleGetDistinctAddresses(): void
    {
        $admin = $this->admin();
        $first = $admin->post(self::ADMIN, ['title' => 'Choisir son bois'])->data();
        $second = $admin->post(self::ADMIN, ['title' => 'Choisir son bois'])->data();
        self::assertSame('choisir-son-bois', $first['slug']);
        self::assertSame('choisir-son-bois-2', $second['slug']);
        $admin->delete(self::ADMIN . '?id=' . $first['id']);
        $admin->delete(self::ADMIN . '?id=' . $second['id']);
    }
}

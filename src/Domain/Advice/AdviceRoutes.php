<?php

declare(strict_types=1);

namespace App\Domain\Advice;

use App\Domain\Shared\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;

final class AdviceRoutes
{
    public function __construct(private readonly AdviceRepository $articles) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('advice')->get(null, function (Request $r): Response {
            $slug = $r->queryString('slug');
            if ($slug === null) {
                return Response::json(['success' => true, 'articles' => array_map(AdvicePresenter::summary(...), $this->articles->summaries(true))]);
            }
            $article = $this->articles->findPublishedBySlug($slug);
            if ($article === null) {
                throw new NotFoundException('Conseil introuvable');
            }
            return Response::json(['success' => true, 'article' => AdvicePresenter::full($article)]);
        });
    }
}

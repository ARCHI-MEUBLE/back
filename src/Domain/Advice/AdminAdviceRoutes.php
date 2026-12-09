<?php

declare(strict_types=1);

namespace App\Domain\Advice;

use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Http\ErrorStyle;
use App\Http\Guard\AdminGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;

final class AdminAdviceRoutes
{
    public function __construct(private readonly AdviceRepository $articles) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('admin/advice', [new AdminGuard('Non autorisé')], ErrorStyle::Message)
            ->get(null, function (Request $r): Response {
                if ($r->queryString('id') === null) {
                    return Response::json(['success' => true, 'articles' => array_map(AdvicePresenter::summary(...), $this->articles->summaries(false))]);
                }
                return Response::json(['success' => true, 'article' => AdvicePresenter::full($this->existing((int) $r->queryString('id')))]);
            })
            ->post(null, function (Request $r): Response {
                $created = $this->articles->create(AdviceInput::forCreate($r->json()));
                return Response::json(['success' => true, 'message' => 'Conseil créé'] + $created, 201);
            })
            ->put(null, function (Request $r): Response {
                $input = $r->json();
                $id = (int) ($input['id'] ?? 0);
                $this->existing($id);
                if (!$this->articles->update($id, AdviceInput::forUpdate($input))) {
                    throw new DomainException('Aucun champ à mettre à jour');
                }
                return Response::json(['success' => true, 'message' => 'Conseil mis à jour']);
            })
            ->delete(null, function (Request $r): Response {
                $this->existing((int) ($r->queryString('id') ?? 0));
                $this->articles->delete((int) $r->queryString('id'));
                return Response::json(['success' => true, 'message' => 'Conseil supprimé']);
            });
    }

    private function existing(int $id): array
    {
        $article = $id > 0 ? $this->articles->findById($id) : null;
        return $article ?? throw new NotFoundException('Conseil introuvable');
    }
}

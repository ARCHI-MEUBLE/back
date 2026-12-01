<?php

declare(strict_types=1);

namespace App\Domain\Email;

use App\Http\Guard\AdminGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\RouteCollection;

final class AdminEmailLogRoutes
{
    public function __construct(private readonly EmailLogRepository $log) {}

    public function register(RouteCollection $routes): void
    {
        $routes->script('admin/email-log', [new AdminGuard()])->get(null, function (Request $r): Response {
            $recipient = trim($r->queryString('recipient') ?? '');
            $limit = max(1, min(200, $r->queryInt('limit') ?? 50));
            $emails = $recipient !== '' ? $this->log->forRecipient($recipient, $limit) : $this->log->recent($limit);
            return Response::json(['success' => true, 'emails' => $emails]);
        });
    }
}

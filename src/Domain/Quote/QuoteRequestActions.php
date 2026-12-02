<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\QuoteRequest\QuoteRequestEventRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Infrastructure\Mail\QuoteMailer;

final class QuoteRequestActions
{
    public const ACTIONS = ['note', 'message', 'refuse', 'close', 'reopen'];

    public function __construct(
        private readonly QuoteRequestRepository $requests,
        private readonly QuoteRequestEventRepository $events,
        private readonly QuoteRepository $quotes,
        private readonly QuoteMailer $mailer,
        private readonly string $filesDir,
    ) {}

    public function apply(int $id, string $action, string $text, string $admin): array
    {
        $request = $this->find($id);
        $text = trim($text);
        if (!in_array($action, self::ACTIONS, true)) {
            throw new DomainException('Action inconnue');
        }
        if (in_array($action, ['note', 'message'], true) && (mb_strlen($text) < 2 || mb_strlen($text) > 5000)) {
            throw new DomainException($action === 'note' ? 'La note est vide.' : 'Le message est vide.');
        }
        if (in_array($action, ['refuse', 'close', 'reopen'], true) && $request['order_id'] !== null) {
            throw new DomainException('Le devis a été accepté et la commande est en cours : gérez-la depuis Commandes.');
        }
        $sent = null;
        if ($action === 'message' || $action === 'refuse') {
            $sent = $action === 'message' ? $this->mailer->sendMessage($request, $text) : $this->mailer->sendRefusal($request, $text);
        }
        if ($action === 'refuse' || $action === 'close') {
            $this->quotes->withdrawPending($id);
            $this->requests->setStatus($id, $action === 'refuse' ? 'refused' : 'closed');
        }
        if ($action === 'reopen') {
            $this->requests->setStatus($id, 'new');
        }
        $kind = match ($action) {
            'refuse' => 'refused',
            'close' => 'closed',
            'reopen' => 'reopened',
            default => $action,
        };
        $this->events->add($id, $kind, $admin, $text);
        return ['email_sent' => $sent, 'email_to' => $sent !== null ? (string) $request['email'] : null];
    }

    public function delete(int $id): void
    {
        $request = $this->find($id);
        if ($request['order_id'] !== null) {
            throw new DomainException('Cette demande a donné une commande : elle est conservée avec la commande et la facture.');
        }
        foreach ($this->requests->delete($id) as $file) {
            $name = basename($file);
            $path = rtrim($this->filesDir, '/') . '/' . $name;
            if ($name !== '' && $name !== '.' && $name !== '..' && is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function find(int $id): array
    {
        $request = $this->requests->find($id);
        if ($request === null) {
            throw new NotFoundException('Demande introuvable');
        }
        return $request;
    }
}

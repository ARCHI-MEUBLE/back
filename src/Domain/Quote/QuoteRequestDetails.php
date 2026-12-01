<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Db\Connection;
use App\Domain\Cart\CartShipping;
use App\Domain\Invoice\InvoiceLines;
use App\Domain\Order\OrderLines;
use App\Domain\Payment\PaymentStrategyRepository;
use App\Domain\QuoteRequest\QuoteRequestEventRepository;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\NotFoundException;
use App\Lib\Clock;
use Throwable;

final class QuoteRequestDetails
{
    public function __construct(
        private readonly Connection $db,
        private readonly QuoteRequestRepository $requests,
        private readonly QuoteRequestEventRepository $events,
        private readonly QuoteRepository $quotes,
        private readonly PaymentStrategyRepository $strategies,
        private readonly CartShipping $shipping,
        private readonly Clock $clock,
    ) {}

    public function list(?string $status, int $limit): array
    {
        $today = QuoteState::today($this->clock);
        $rows = array_map(static function (array $row) use ($today): array {
            $row['quote_state'] = $row['quote_status'] !== null ? QuoteState::of(['status' => $row['quote_status'], 'valid_until' => $row['quote_valid_until']], $today) : null;
            return $row;
        }, $this->requests->list($status, $limit));
        return ['requests' => $rows, 'counts' => $this->requests->counts()];
    }

    public function detail(int $id): array
    {
        $request = $this->requests->find($id);
        if ($request === null) {
            throw new NotFoundException('Demande introuvable');
        }
        $today = QuoteState::today($this->clock);
        $furniture = $this->furniture($request);
        return [
            'request' => array_diff_key($request, array_flip(['share_config', 'share_prompt'])),
            'files' => array_map(static fn(array $file): array => [
                'name' => $file['file_name'], 'type' => $file['file_type'], 'size' => (int) $file['file_size'], 'url' => '/uploads/quote-requests/' . $file['file_path'],
            ], $this->requests->filesFor([$id])[$id] ?? []),
            'furniture' => $furniture,
            'events' => $this->events->forRequest($id),
            'quotes' => array_map(static fn(array $quote): array => ['state' => QuoteState::of($quote, $today), 'public_path' => '/devis/' . $quote['token']] + $quote, $this->quotes->forRequest($id)),
            'order' => $request['order_id'] !== null ? $this->db->queryOne(
                'SELECT id, order_number, status, payment_status, payment_strategy, deposit_payment_status, balance_payment_status, total_amount FROM orders WHERE id = ?',
                [(int) $request['order_id']],
            ) : null,
            'defaults' => [
                'furniture_name' => $furniture['name'] ?? '',
                'price' => is_numeric($request['estimated_price']) ? (float) $request['estimated_price'] : null,
                'shipping_amount' => $furniture['shipping'] ?? 0.0,
                'deposit_percentage' => $this->strategies->defaultDepositPercent(),
                'valid_days' => QuoteInput::DEFAULT_VALID_DAYS,
            ],
        ];
    }

    private function furniture(array $request): ?array
    {
        if ($request['share_code'] === null || $request['configurator_id'] === null) {
            return null;
        }
        $config = json_decode((string) $request['share_config'], true);
        $config = is_array($config) ? $config : [];
        $configuratorId = (string) $request['configurator_id'];
        $name = ctype_digit($configuratorId) ? $this->db->scalar('SELECT name FROM models WHERE id = ?', [(int) $configuratorId]) : null;
        $name = is_string($name) && trim($name) !== '' ? trim($name) : 'Meuble sur mesure';
        try {
            $shipping = $this->shipping->furniture($config);
        } catch (Throwable) {
            $shipping = 0.0;
        }
        return [
            'code' => $request['share_code'],
            'configurator_id' => $configuratorId,
            'path' => '/configurator/' . rawurlencode($configuratorId) . '?partage=' . rawurlencode((string) $request['share_code']),
            'name' => $name,
            'designation' => InvoiceLines::furniture(['name' => $name] + $config),
            'installation' => OrderLines::installationSuffix($config) !== '',
            'shipping' => $shipping,
            'prompt' => $request['share_prompt'],
            'config_data' => $config,
        ];
    }
}

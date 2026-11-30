<?php

declare(strict_types=1);

namespace App\Domain\Quote;

use App\Domain\Configuration\ConfigurationShareRepository;
use App\Domain\Configuration\ShareCode;
use App\Domain\Invoice\InvoiceLines;
use App\Domain\Invoice\InvoiceSettingsRepository;
use App\Domain\Order\OrderFromShareService;
use App\Domain\Order\OrderLines;
use App\Domain\QuoteRequest\QuoteRequestRepository;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\NotFoundException;
use App\Lib\Clock;

final class QuoteDraft
{
    public function __construct(
        private readonly QuoteRequestRepository $requests,
        private readonly ConfigurationShareRepository $shares,
        private readonly InvoiceSettingsRepository $settings,
        private readonly QuoteRenderer $renderer,
        private readonly Clock $clock,
    ) {}

    public function prepare(array $input): array
    {
        $data = QuoteInput::validate($input);
        $request = $this->requests->find($data['request_id']);
        if ($request === null) {
            throw new NotFoundException('Demande introuvable');
        }
        if ($request['order_id'] !== null) {
            throw new DomainException('Cette demande a déjà un devis accepté : la commande est en cours.');
        }
        if (filter_var((string) $request['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException("Cette demande n'a pas d'e-mail valide : le devis ne peut pas être envoyé.");
        }
        $share = $this->share($data['share'], $request);
        $config = ['name' => $data['furniture_name']] + ($share['config_data'] ?? []);
        $now = QuoteState::now($this->clock);
        $validUntil = $now->modify('+' . $data['valid_days'] . ' days');
        $draft = [
            'designation' => $data['designation'] ?? ($share !== null ? InvoiceLines::furniture($config) : $data['furniture_name'] . ' — meuble sur mesure'),
            'installation' => OrderLines::installationSuffix($config) !== '',
            'share' => $share,
            'config' => $config,
            'valid_until' => $validUntil->format('Y-m-d'),
        ] + $data;
        $draft['document'] = QuoteDocumentBuilder::build($request, $draft, $this->settings->get(), $now, $validUntil);
        return ['request' => $request, 'draft' => $draft];
    }

    public function previewPdf(array $input): string
    {
        $draft = $this->prepare($input)['draft'];
        $document = $draft['document'];
        $document['number'] = 'APERÇU (non envoyé)';
        return $this->renderer->render($document);
    }

    public function render(array $document): string
    {
        return $this->renderer->render($document);
    }

    private function share(?string $override, array $request): ?array
    {
        if ($override !== null) {
            $code = OrderFromShareService::code($override);
            $share = ShareCode::isValid($code) ? $this->shares->open($code) : null;
            if ($share === null) {
                throw new NotFoundException('Lien du meuble introuvable : collez le lien obtenu avec « Partager » dans le configurateur (…?partage=XXXXXXXX).');
            }
            return $share;
        }
        if ($request['share_code'] === null || $request['configurator_id'] === null) {
            return null;
        }
        $config = json_decode((string) $request['share_config'], true);
        return [
            'code' => (string) $request['share_code'],
            'configurator_id' => (string) $request['configurator_id'],
            'prompt' => (string) $request['share_prompt'],
            'config_data' => is_array($config) ? $config : [],
        ];
    }
}

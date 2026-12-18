<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\UneAnicka;

use HiEvents\Services\Infrastructure\UneAnicka\DTO\UneAnickaDecisionDTO;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks the single decision point of Anicka (une_anicka, behind the central SMS queue) whether an automatic reply may
 * be written to a person: no two systems answer the same person, nobody answers over a human. The question is asked
 * before anything is recorded or mirrored. When the router is off, cannot be reached or answers badly, an automatic
 * reply is refused (and logged): nothing automatic reaches a person without the moderator. A human reply is only
 * reported to the router, so it is never held.
 */
class UneAnickaClient
{
    public const KIND_AUTO = 'auto';

    public const KIND_REPLY = 'reponse';

    public const KIND_HUMAN = 'humain';

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('services.une_anicka.enabled', false) && $this->url() !== '' && $this->key() !== '';
    }

    public function decide(string $system, string $contact, string $channel, string $text = '', ?int $organizerId = null, string $kind = self::KIND_AUTO): UneAnickaDecisionDTO
    {
        if (! $this->isEnabled()) {
            return $this->fallback($kind, 'router disabled', $system);
        }

        if (trim($contact) === '') {
            return $this->fallback($kind, 'no contact', $system);
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['x-file-key' => $this->key()])
                ->connectTimeout(1)
                ->timeout(max(1, (int) $this->config->get('services.une_anicka.timeout_seconds', 4)))
                ->post($this->url().'/v1/une-anicka/decider', [
                    'systeme' => $system,
                    'contact' => $contact,
                    'canal' => $channel,
                    'genre' => $kind,
                    'texte' => mb_substr($text, 0, 1000),
                    'organisateur' => $organizerId,
                ]);
        } catch (Throwable $exception) {
            $this->logger->warning('Une Anicka router unreachable', ['system' => $system, 'error' => $exception->getMessage()]);

            return $this->fallback($kind, 'router unreachable', $system);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            $this->logger->warning('Une Anicka router answered badly', ['system' => $system, 'status' => $response->status()]);

            return $this->fallback($kind, 'router error', $system);
        }

        $decision = new UneAnickaDecisionDTO(
            allowed: $response->json('ok', $kind === self::KIND_HUMAN) === true,
            rule: (string) $response->json('regle', ''),
            reason: (string) $response->json('raison', ''),
        );

        if (! $decision->allowed) {
            $this->logger->info('Une Anicka router held an automatic reply', [
                'system' => $system,
                'channel' => $channel,
                'rule' => $decision->rule,
                'reason' => $decision->reason,
            ]);
        }

        return $decision;
    }

    private function fallback(string $kind, string $reason, string $system): UneAnickaDecisionDTO
    {
        if ($kind === self::KIND_HUMAN) {
            return UneAnickaDecisionDTO::allowedByDefault($reason);
        }

        $this->logger->warning('Une Anicka router could not decide, automatic reply refused', ['system' => $system, 'reason' => $reason]);

        return UneAnickaDecisionDTO::refusedByDefault($reason);
    }

    private function url(): string
    {
        return rtrim((string) $this->config->get('services.une_anicka.url', ''), '/');
    }

    private function key(): string
    {
        return (string) $this->config->get('services.une_anicka.key', '');
    }
}

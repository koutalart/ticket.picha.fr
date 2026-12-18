<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Moderation;

use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Has a text written by the assistant read by the moderator of picha-vps (moderation_vps.relire, behind a small local
 * HTTP point) before a person gets it. The context (ModerationContextBuilder) tells the moderator what was asked, so it
 * never has to look the contact up elsewhere. Not configured: nothing changes. Configured but silent, in error or unclear:
 * the text is refused.
 */
class ContentModerationClient
{
    public function __construct(
        private readonly ConfigRepository $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('services.moderation.enabled', false) && $this->url() !== '' && $this->key() !== '';
    }

    public function review(string $source, string $channel, string $contact, string $text, ?string $conversation = null, string $context = ''): ModerationDecisionDTO
    {
        if (! $this->isEnabled()) {
            return new ModerationDecisionDTO(allowed: true, reason: 'moderation not configured');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['x-moderation-key' => $this->key()])
                ->connectTimeout(2)
                ->timeout(max(1, (int) $this->config->get('services.moderation.timeout_seconds', 20)))
                ->post($this->url().'/v1/relire', [
                    'source' => $source,
                    'canal' => $channel,
                    'contact' => $contact,
                    'texte' => mb_substr($text, 0, 4000),
                    'conversation' => $conversation,
                    'contexte' => $context,
                ]);
        } catch (Throwable $exception) {
            return $this->refused($source, 'moderator unreachable', $exception->getMessage());
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return $this->refused($source, 'moderator error', 'HTTP '.$response->status());
        }

        if ($response->json('ok') !== true) {
            return $this->refused($source, (string) ($response->json('raison') ?: 'refused by the moderator'));
        }

        return new ModerationDecisionDTO(allowed: true, reason: (string) $response->json('raison', ''));
    }

    private function refused(string $source, string $reason, ?string $error = null): ModerationDecisionDTO
    {
        $this->logger->warning('Text written by the assistant held by the moderation', array_filter([
            'source' => $source,
            'reason' => $reason,
            'error' => $error,
        ]));

        return new ModerationDecisionDTO(allowed: false, reason: $reason);
    }

    private function url(): string
    {
        return rtrim((string) $this->config->get('services.moderation.url', ''), '/');
    }

    private function key(): string
    {
        return (string) $this->config->get('services.moderation.key', '');
    }
}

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
 * HTTP point) before a person gets it. Not configured: nothing changes, except for reviewRequired (SMS), which then
 * refuses. Configured but silent, in error or unclear: the text is refused. Allowed: text is the version the moderator
 * wants sent (it may have corrected it), null when it gave none.
 */
class ContentModerationClient
{
    public function __construct(
        private readonly ConfigRepository $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('services.moderation.enabled', false) && $this->isConfigured();
    }

    public function isConfigured(): bool
    {
        return $this->url() !== '' && $this->key() !== '';
    }

    public function review(string $source, string $channel, string $contact, string $text, ?string $conversation = null, ?string $context = null): ModerationDecisionDTO
    {
        if (! $this->isEnabled()) {
            return new ModerationDecisionDTO(allowed: true, reason: 'moderation not configured');
        }

        return $this->reviewRequired($source, $channel, $contact, $text, $conversation, $context);
    }

    /**
     * Same reading, but a moderator that is not configured refuses too.
     */
    public function reviewRequired(string $source, string $channel, string $contact, string $text, ?string $conversation = null, ?string $context = null): ModerationDecisionDTO
    {
        if (! $this->isConfigured()) {
            return $this->refused($source, 'moderator not configured', unavailable: true);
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
                    ...($context !== null && $context !== '' ? ['contexte' => mb_substr($context, 0, 6000)] : []),
                ]);
        } catch (Throwable $exception) {
            return $this->refused($source, 'moderator unreachable', $exception->getMessage(), unavailable: true);
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return $this->refused($source, 'moderator error', 'HTTP '.$response->status(), unavailable: true);
        }

        if ($response->json('ok') !== true) {
            return $this->refused($source, (string) ($response->json('raison') ?: 'refused by the moderator'));
        }

        $corrected = $response->json('texte');

        return new ModerationDecisionDTO(
            allowed: true,
            reason: (string) $response->json('raison', ''),
            text: is_string($corrected) && trim($corrected) !== '' ? trim($corrected) : null,
        );
    }

    private function refused(string $source, string $reason, ?string $error = null, bool $unavailable = false): ModerationDecisionDTO
    {
        $this->logger->warning('Text written by the assistant held by the moderation', array_filter([
            'source' => $source,
            'reason' => $reason,
            'error' => $error,
        ]));

        return new ModerationDecisionDTO(allowed: false, reason: $reason, unavailable: $unavailable);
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

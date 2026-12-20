<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Moderation;

use HiEvents\Events\SmsModerationRefusedEvent;
use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use HiEvents\Services\Infrastructure\Moderation\DTO\SmsModerationContextDTO;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

/**
 * Every SMS of the ticketing is read by the moderator of picha-vps before it leaves: the central SMS queue and the
 * PICHA SMS gateway both ask this gate, so no sender can go around it.
 *
 * A text sent to many people is read once: the template when the sender gives one (first names, links and numbers
 * replaced by markers), the text itself otherwise, and the approval is kept by fingerprint. A conversation reply is
 * only kept for its own contact, for a short time (retries). Refused, in error, silent or not configured: nothing
 * leaves, and the supervision is told (SmsModerationRefusedEvent).
 */
class SmsModerationGate
{
    public const CHANNEL = 'sms';

    public const TEMPLATE_CONTACT = 'modele';

    private const MARKERS = [
        'prenom' => '[^\n]{0,60}',
        'lien' => '\S{1,400}',
        'numero' => '\+?[0-9][0-9 .]{0,24}',
    ];

    private const UNAVAILABLE_KEY = 'sms-moderation:unavailable';

    private const TEMPLATE_NOTE = 'Modèle envoyé à plusieurs personnes : {prenom}, {lien}, {numero} et {email} sont remplacés pour chaque destinataire. Juge le modèle, pas ces valeurs.';

    public function __construct(
        private readonly ContentModerationClient $client,
        private readonly ConfigRepository $config,
        private readonly CacheRepository $cache,
        private readonly Dispatcher $events,
        private readonly LoggerInterface $logger,
    ) {}

    public function isActive(): bool
    {
        return (bool) $this->config->get('services.moderation.sms_enabled', false);
    }

    public function review(string $to, string $text, ?SmsModerationContextDTO $context = null): ModerationDecisionDTO
    {
        return $this->reviewMany([[$to, $text, $context]])[0];
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: SmsModerationContextDTO|null}>  $messages  to, text, context
     * @return array<int, ModerationDecisionDTO> in the order of the messages
     */
    public function reviewMany(array $messages): array
    {
        if (! $this->isActive()) {
            return array_map(fn () => new ModerationDecisionDTO(allowed: true, reason: 'SMS moderation off'), array_values($messages));
        }

        /** @var array<string, ModerationDecisionDTO> $decided */
        $decided = [];
        /** @var array<string, array{0: SmsModerationContextDTO, 1: string, 2: int}> $refused */
        $refused = [];
        $decisions = [];

        foreach (array_values($messages) as [$to, $text, $context]) {
            $context ??= new SmsModerationContextDTO;

            if ($context->exemption !== null) {
                $decisions[] = new ModerationDecisionDTO(allowed: true, reason: 'exempt: '.$context->exemption->value);

                continue;
            }

            $template = $this->matchingTemplate($text, $context->template);
            $shared = $context->shared || $template !== null;
            $reviewed = $template !== null ? self::mask($template) : $text;
            $key = hash('sha256', $shared ? 'shared|'.self::mask($reviewed) : $to.'|'.$text);

            $decision = $decided[$key] ??= $this->decide($key, $to, $reviewed, $context, $template !== null, $shared);
            $decisions[] = $decision;

            if (! $decision->allowed) {
                $refused[$key] ??= [$context, $reviewed, 0];
                $refused[$key][2]++;
            }
        }

        foreach ($refused as $key => [$context, $reviewed, $count]) {
            $decision = $decided[$key];
            $this->events->dispatch(new SmsModerationRefusedEvent(
                organizerId: $context->organizerId,
                source: $context->source,
                reason: $decision->reason,
                unavailable: $decision->unavailable,
                fingerprint: substr($key, 0, 16),
                excerpt: mb_substr($reviewed, 0, 160),
                count: $count,
            ));
        }

        return $decisions;
    }

    /**
     * Links, e-mail addresses and phone or order numbers replaced by markers: what the fingerprint of a shared text
     * is made of.
     */
    public static function mask(string $text): string
    {
        $text = preg_replace('~\bhttps?://\S*[^\s.,;:!?)»]~iu', '{lien}', $text) ?? $text;
        $text = preg_replace('~[\w.+-]+@[\w-]+(?:\.[\w-]+)+~u', '{email}', $text) ?? $text;
        $text = preg_replace('~\b(?:[a-z0-9-]+\.)+[a-z]{2,}/(?:\S*[^\s.,;:!?)»])?~iu', '{lien}', $text) ?? $text;
        $text = preg_replace('~\+?\d[\d .]{6,}\d~u', '{numero}', $text) ?? $text;

        return trim(preg_replace('~[ \t]+~u', ' ', $text) ?? $text);
    }

    private function decide(string $key, string $to, string $reviewed, SmsModerationContextDTO $context, bool $isTemplate, bool $shared): ModerationDecisionDTO
    {
        if ($this->cache->get('sms-moderation:ok:'.$key)) {
            return new ModerationDecisionDTO(allowed: true, reason: 'already reviewed');
        }

        $refusal = $this->cache->get('sms-moderation:no:'.$key);
        if (is_string($refusal)) {
            return new ModerationDecisionDTO(allowed: false, reason: $refusal);
        }

        $unavailable = $this->cache->get(self::UNAVAILABLE_KEY);
        if (is_string($unavailable)) {
            return new ModerationDecisionDTO(allowed: false, reason: $unavailable, unavailable: true);
        }

        $decision = $this->client->reviewRequired(
            source: $context->source,
            channel: self::CHANNEL,
            contact: $isTemplate ? self::TEMPLATE_CONTACT : $to,
            text: $reviewed,
            context: $this->contextFor($context, $isTemplate),
        );

        if ($decision->allowed) {
            $this->cache->put('sms-moderation:ok:'.$key, true, $this->minutes($shared ? 'sms_approval_ttl_minutes' : 'sms_conversation_ttl_minutes', $shared ? 1440 : 15) * 60);
        } elseif ($decision->unavailable) {
            $this->cache->put(self::UNAVAILABLE_KEY, $decision->reason, max(1, (int) $this->config->get('services.moderation.sms_unavailable_pause_seconds', 60)));
        } else {
            $this->cache->put('sms-moderation:no:'.$key, $decision->reason, $this->minutes('sms_refusal_ttl_minutes', 10) * 60);
        }

        $this->logger->info('SMS read by the moderator', [
            'source' => $context->source,
            'organizer_id' => $context->organizerId,
            'template' => $isTemplate,
            'allowed' => $decision->allowed,
            'reason' => $decision->reason,
        ]);

        return $decision;
    }

    /**
     * The template counts only when the SMS really is an instance of it: a template that does not match is ignored
     * and the SMS itself is read.
     */
    private function matchingTemplate(string $text, ?string $template): ?string
    {
        if ($template === null || trim($template) === '') {
            return null;
        }

        $parts = preg_split('~\{(prenom|lien|numero)\}~u', $template, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return null;
        }

        $pattern = '';
        foreach ($parts as $index => $part) {
            $pattern .= $index % 2 === 1 ? '(?:'.self::MARKERS[$part].')' : preg_quote($part, '~');
        }

        return preg_match('~^'.$pattern.'$~u', $text) === 1 ? $template : null;
    }

    private function contextFor(SmsModerationContextDTO $context, bool $isTemplate): ?string
    {
        $parts = array_filter([$context->context, $isTemplate ? self::TEMPLATE_NOTE : null]);

        return $parts === [] ? null : implode("\n", $parts);
    }

    private function minutes(string $key, int $default): int
    {
        return max(1, (int) $this->config->get('services.moderation.'.$key, $default));
    }
}

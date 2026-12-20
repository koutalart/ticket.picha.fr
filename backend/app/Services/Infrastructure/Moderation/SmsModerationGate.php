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

        /** @var array<string, array{0: ModerationDecisionDTO, 1: string}> $decided decision, text that was read */
        $decided = [];
        /** @var array<string, array{0: SmsModerationContextDTO, 1: string, 2: int, 3: ModerationDecisionDTO}> $refused */
        $refused = [];
        $decisions = [];

        foreach (array_values($messages) as [$to, $text, $context]) {
            $context ??= new SmsModerationContextDTO;

            if ($context->exemption !== null) {
                $decisions[] = new ModerationDecisionDTO(allowed: true, reason: 'exempt: '.$context->exemption->value, text: $text);

                continue;
            }

            $values = $this->templateValues($text, $context->template);
            $isTemplate = $values !== null;
            $shared = $context->shared || $isTemplate;
            $reviewed = $isTemplate ? (string) $context->template : $text;
            $key = hash('sha256', $shared ? 'shared|'.self::mask($reviewed) : $to.'|'.$text);

            [$decision, $read] = $decided[$key] ??= $this->decide($key, $to, $reviewed, $context, $isTemplate, $shared);

            if ($decision->allowed && $decision->text !== null && $decision->text !== $read && ! $isTemplate && $read !== $text) {
                $key = hash('sha256', $to.'|'.$text);
                [$decision, $read] = $decided[$key] ??= $this->decide($key, $to, $text, $context, false, false);
            }

            $decision = $this->forThisSms($decision, $read, $text, $values);
            $decisions[] = $decision;

            if (! $decision->allowed) {
                $refused[$key] ??= [$context, $reviewed, 0, $decision];
                $refused[$key][2]++;
            }
        }

        foreach ($refused as $key => [$context, $reviewed, $count, $decision]) {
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

    /**
     * @return array{0: ModerationDecisionDTO, 1: string} the decision (text: the version to send), the text that was read
     */
    private function decide(string $key, string $to, string $reviewed, SmsModerationContextDTO $context, bool $isTemplate, bool $shared): array
    {
        $approved = $this->cache->get('sms-moderation:ok:'.$key);
        if (is_array($approved) && is_string($approved['of'] ?? null)) {
            return [new ModerationDecisionDTO(allowed: true, reason: 'already reviewed', text: is_string($approved['text'] ?? null) ? $approved['text'] : null), $approved['of']];
        }

        $refusal = $this->cache->get('sms-moderation:no:'.$key);
        if (is_string($refusal)) {
            return [new ModerationDecisionDTO(allowed: false, reason: $refusal), $reviewed];
        }

        $unavailable = $this->cache->get(self::UNAVAILABLE_KEY);
        if (is_string($unavailable)) {
            return [new ModerationDecisionDTO(allowed: false, reason: $unavailable, unavailable: true), $reviewed];
        }

        $decision = $this->client->reviewRequired(
            source: $context->source,
            channel: self::CHANNEL,
            contact: $isTemplate ? self::TEMPLATE_CONTACT : $to,
            text: $reviewed,
            context: $this->contextFor($context, $isTemplate),
        );

        if ($decision->allowed) {
            $this->cache->put(
                'sms-moderation:ok:'.$key,
                ['text' => $decision->text, 'of' => $reviewed],
                $this->minutes($shared ? 'sms_approval_ttl_minutes' : 'sms_conversation_ttl_minutes', $shared ? 1440 : 15) * 60,
            );
            if (! $isTemplate && $decision->text !== null && $decision->text !== $reviewed) {
                $this->cache->put(
                    'sms-moderation:ok:'.hash('sha256', $shared ? 'shared|'.self::mask($decision->text) : $to.'|'.$decision->text),
                    ['text' => $decision->text, 'of' => $decision->text],
                    $this->minutes('sms_conversation_ttl_minutes', 15) * 60,
                );
            }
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
            'corrected' => $decision->allowed && $decision->text !== null && $decision->text !== $reviewed,
            'reason' => $decision->reason,
        ]);

        return [$decision, $reviewed];
    }

    /**
     * The decision for one SMS, its text being the exact version to send: the SMS itself, or the version the moderator
     * corrected. A corrected template gets the values of this recipient back; a correction that needs a value this
     * SMS does not have is not sent.
     *
     * @param  array<string, string>|null  $values
     */
    private function forThisSms(ModerationDecisionDTO $decision, string $read, string $text, ?array $values): ModerationDecisionDTO
    {
        if (! $decision->allowed) {
            return $decision;
        }

        $corrected = $decision->text;
        if ($corrected === null || $corrected === $read) {
            return new ModerationDecisionDTO(allowed: true, reason: $decision->reason, text: $text);
        }

        if ($values === null) {
            return new ModerationDecisionDTO(allowed: true, reason: $decision->reason, text: $corrected);
        }

        $missing = false;
        $filled = preg_replace_callback('~\{(prenom|lien|numero)\}~u', function (array $match) use ($values, &$missing) {
            if (! array_key_exists($match[1], $values)) {
                $missing = true;

                return $match[0];
            }

            return $values[$match[1]];
        }, $corrected) ?? $corrected;

        if ($missing) {
            return new ModerationDecisionDTO(allowed: false, reason: 'correction du modèle inapplicable : '.mb_substr($corrected, 0, 200));
        }

        return new ModerationDecisionDTO(allowed: true, reason: $decision->reason, text: $filled);
    }

    /**
     * The template counts only when the SMS really is an instance of it: a template that does not match is ignored
     * and the SMS itself is read.
     *
     * @return array<string, string>|null the value of each marker in this SMS, null when it is not an instance
     */
    private function templateValues(string $text, ?string $template): ?array
    {
        if ($template === null || trim($template) === '') {
            return null;
        }

        $parts = preg_split('~\{(prenom|lien|numero)\}~u', $template, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return null;
        }

        $pattern = '';
        $names = [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $names[] = $part;
                $pattern .= '('.self::MARKERS[$part].')';
            } else {
                $pattern .= preg_quote($part, '~');
            }
        }

        if (preg_match('~^'.$pattern.'$~u', $text, $matches) !== 1) {
            return null;
        }

        $values = [];
        foreach ($names as $position => $name) {
            $values[$name] ??= $matches[$position + 1];
        }

        return $values;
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

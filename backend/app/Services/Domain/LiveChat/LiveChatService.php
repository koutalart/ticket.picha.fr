<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\LiveChat;

use HiEvents\DomainObjects\Enums\CustomerAddressForm;
use HiEvents\DomainObjects\Enums\ImageType;
use HiEvents\DomainObjects\Enums\LiveChatAuthorType;
use HiEvents\DomainObjects\Enums\LiveChatStyle;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\Generated\EventDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\ImageDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\LiveChatMessageDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\LiveChatSessionDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\OrganizerSmsSettingDomainObjectAbstract;
use HiEvents\DomainObjects\ImageDomainObject;
use HiEvents\DomainObjects\LiveChatMessageDomainObject;
use HiEvents\DomainObjects\LiveChatQuestionDomainObject;
use HiEvents\DomainObjects\LiveChatSessionDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSmsSettingDomainObject;
use HiEvents\DomainObjects\Status\LiveChatQuestionStatus;
use HiEvents\DomainObjects\Status\LiveChatSessionStatus;
use HiEvents\Exceptions\LiveChatInvalidContactException;
use HiEvents\Exceptions\LiveChatLimitReachedException;
use HiEvents\Exceptions\LiveChatUnavailableException;
use HiEvents\Exceptions\SmsAssistantFailedException;
use HiEvents\Exceptions\SmsAssistantLimitReachedException;
use HiEvents\Exceptions\SmsAssistantUnavailableException;
use HiEvents\Helper\CustomerLocale;
use HiEvents\Helper\SmsPhoneNormalizer;
use HiEvents\Helper\SmsSensitiveTopicDetector;
use HiEvents\Helper\Url;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\ImageRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatSessionRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSmsSettingRepositoryInterface;
use HiEvents\Services\Domain\Customer\CustomerLocaleResolver;
use HiEvents\Services\Domain\LiveChat\DTO\LiveChatConfigDTO;
use HiEvents\Services\Domain\LiveChat\DTO\LiveChatReplyDTO;
use HiEvents\Services\Domain\LiveChat\DTO\LiveChatRequestDTO;
use HiEvents\Services\Domain\LiveChat\DTO\LiveChatTurnDTO;
use HiEvents\Services\Domain\LiveChat\Knowledge\EventAssistantKnowledgeService;
use HiEvents\Services\Domain\LiveChat\Question\LiveChatQuestionService;
use HiEvents\Services\Domain\LiveChat\Refund\LiveChatRefundProtectionService;
use HiEvents\Services\Domain\LiveChat\TicketResend\DTO\LiveChatTicketResendReplyDTO;
use HiEvents\Services\Domain\LiveChat\TicketResend\LiveChatTicketResendService;
use HiEvents\Services\Domain\Sms\DTO\SmsAssistantEventInfoDTO;
use HiEvents\Services\Domain\Sms\SmsAssistantEventCatalogService;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use HiEvents\Services\Infrastructure\UneAnicka\DTO\UneAnickaDecisionDTO;
use HiEvents\Services\Infrastructure\UneAnicka\UneAnickaClient;
use Illuminate\Cache\RateLimiter;
use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Throwable;

class LiveChatService
{
    public const MAX_MESSAGE_LENGTH = 800;

    private const MAX_GREETING_VENUE_LENGTH = 30;

    public const DEFAULT_RELAY_LABEL = "l'organisateur";

    private const THREAD_LENGTH = 40;

    private const TRANSCRIPT_LENGTH = 80;

    private const RATE_WINDOW_SECONDS = 3600;

    public const CONTACT_FROM_MESSAGE = 3;

    private const HOLDING_REPLIES_VOUS = [
        'Je vérifie ça et je reviens vers vous.',
        'Bonne question, je vérifie pour être sûre de bien vous répondre.',
        "Je préfère vérifier avant de vous répondre là-dessus, je m'en occupe.",
    ];

    private const HOLDING_REPLIES_TU = [
        'Je vérifie ça et je reviens vers toi.',
        'Bonne question, je vérifie pour être sûre de bien te répondre.',
        "Je préfère vérifier avant de te répondre là-dessus, je m'en occupe.",
    ];

    private const CONTACT_FOR_QUESTION_VOUS = [
        'Je vérifie. Vous me laissez votre numéro ou votre e-mail pour que je puisse vous répondre ?',
        'Je me renseigne. Laissez-moi un numéro ou un e-mail pour que ma réponse vous arrive.',
        'Je vérifie. Pour vous répondre, il me faut votre numéro de téléphone ou votre e-mail.',
    ];

    private const CONTACT_FOR_QUESTION_TU = [
        'Je vérifie. Tu me laisses ton numéro ou ton e-mail pour que je puisse te répondre ?',
        "Je me renseigne. Laisse-moi un numéro ou un e-mail pour que ma réponse t'arrive.",
        'Je vérifie. Pour te répondre, il me faut ton numéro de téléphone ou ton e-mail.',
    ];

    private const CONTACT_FOR_FOLLOW_UP_VOUS = [
        'Vous me laissez votre numéro ou votre e-mail pour que je puisse vous répondre ?',
        'Laissez-moi un numéro ou un e-mail, c\'est pour pouvoir revenir vers vous.',
    ];

    private const CONTACT_FOR_FOLLOW_UP_TU = [
        'Tu me laisses ton numéro ou ton e-mail pour que je puisse te répondre ?',
        'Laisse-moi un numéro ou un e-mail, c\'est pour pouvoir revenir vers toi.',
    ];

    /**
     * Sensitive topics on which a general question (minimum age, access for a wheelchair) still goes to the organizer
     * as a question: the organizer answers it himself, nothing is answered automatically.
     */
    private const TOPICS_ASKED_AS_QUESTION = ['minor', 'accessibility'];

    private const CONTACT_AGAIN_VOUS = [
        'Juste un numéro ou un e-mail dans le petit formulaire en dessous, et ma réponse vous arrive directement.',
        'Vous pouvez me laisser un numéro ou un e-mail juste en dessous ? C\'est pour que je puisse vous répondre.',
    ];

    private const CONTACT_AGAIN_TU = [
        'Juste un numéro ou un e-mail dans le petit formulaire en dessous, et ma réponse t\'arrive directement.',
        'Tu peux me laisser un numéro ou un e-mail juste en dessous ? C\'est pour que je puisse te répondre.',
    ];

    private const WITHOUT_CONTACT_VOUS = [
        'Pas de souci, je vérifie quand même. Sans numéro ni e-mail, je ne pourrai pas vous prévenir : ma réponse s\'affichera ici, si vous revenez sur cette page depuis le même appareil.',
        'D\'accord, je vérifie. Comme je n\'ai pas de quoi vous joindre, ma réponse s\'affichera ici quand vous reviendrez sur cette page, depuis le même appareil.',
    ];

    private const WITHOUT_CONTACT_TU = [
        'Pas de souci, je vérifie quand même. Sans numéro ni e-mail, je ne pourrai pas te prévenir : ma réponse s\'affichera ici, si tu reviens sur cette page depuis le même appareil.',
        'D\'accord, je vérifie. Comme je n\'ai pas de quoi te joindre, ma réponse s\'affichera ici quand tu reviendras sur cette page, depuis le même appareil.',
    ];

    public function __construct(
        private readonly LiveChatReplyGenerator $generator,
        private readonly LiveChatHandoffService $handoffService,
        private readonly LiveChatRefundProtectionService $refundProtectionService,
        private readonly SmsAssistantEventCatalogService $catalogService,
        private readonly LiveChatSessionRepositoryInterface $sessionRepository,
        private readonly LiveChatMessageRepositoryInterface $messageRepository,
        private readonly OrganizerSmsSettingRepositoryInterface $settingsRepository,
        private readonly OrganizerRepositoryInterface $organizerRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly CustomerLocaleResolver $customerLocaleResolver,
        private readonly RateLimiter $rateLimiter,
        private readonly Repository $config,
        private readonly DatabaseManager $databaseManager,
        private readonly LiveChatQuestionService $questionService,
        private readonly EventAssistantKnowledgeService $knowledgeService,
        private readonly ImageRepositoryInterface $imageRepository,
        private readonly LiveChatTicketResendService $ticketResendService,
        private readonly LiveChatPromoContextBuilder $promoContextBuilder,
        private readonly ?UneAnickaClient $router = null,
        private readonly ?ContentModerationClient $moderation = null,
    ) {}

    public function getConfig(int $organizerId, ?int $eventId = null): LiveChatConfigDTO
    {
        $settings = $this->findEnabledSettings($organizerId);
        $organizer = $settings !== null ? $this->organizerRepository->findFirstWhere(['id' => $organizerId]) : null;

        if ($settings === null || $organizer === null) {
            return new LiveChatConfigDTO(enabled: false);
        }

        return new LiveChatConfigDTO(
            enabled: true,
            organizerName: $organizer->getName(),
            relayLine: self::relayLine($settings->getLiveChatRelayLabel()),
            maxMessageLength: self::MAX_MESSAGE_LENGTH,
            style: LiveChatStyle::tryFrom((string) $settings->getLiveChatStyle()) ?? LiveChatStyle::MESSAGING,
            avatarUrl: $this->avatarUrl($organizerId),
            greeting: $this->greetingFor($organizerId, $this->eventOfOrganizer($organizerId, $eventId)),
        );
    }

    private function avatarUrl(int $organizerId): ?string
    {
        /** @var ImageDomainObject|null $avatar */
        $avatar = $this->imageRepository->findFirstWhere([
            ImageDomainObjectAbstract::ENTITY_ID => $organizerId,
            ImageDomainObjectAbstract::ENTITY_TYPE => OrganizerDomainObject::class,
            ImageDomainObjectAbstract::TYPE => ImageType::ORGANIZER_CHAT_AVATAR->name,
        ]);

        return Url::getCdnUrl($avatar !== null && ! empty($avatar->getPath()) ? $avatar->getPath() : self::DEFAULT_AVATAR_PATH);
    }

    public static function relayLine(?string $label): string
    {
        $label = LiveChatReplyGenerator::cleanText(trim((string) $label));

        return sprintf('Réponse immédiate, %s peut prendre le relais', $label !== '' ? $label : self::DEFAULT_RELAY_LABEL);
    }

    /**
     * @throws LiveChatUnavailableException
     * @throws LiveChatLimitReachedException
     */
    public function start(int $organizerId, ?int $eventId, string $ip): LiveChatTurnDTO
    {
        $settings = $this->findEnabledSettings($organizerId);
        if ($settings === null) {
            throw new LiveChatUnavailableException(__('The chat is not available.'));
        }

        $ipHash = $this->ipHash($ip);
        $this->hit(
            'live-chat-sessions:'.$ipHash,
            (int) $this->config->get('services.live_chat.max_sessions_per_ip_per_hour', 5),
            LiveChatLimitReachedException::NEW_SESSIONS,
        );

        $event = $this->eventOfOrganizer($organizerId, $eventId);

        /** @var LiveChatSessionDomainObject $session */
        $session = $this->sessionRepository->create([
            LiveChatSessionDomainObjectAbstract::PUBLIC_ID => Str::random(48),
            LiveChatSessionDomainObjectAbstract::ACCOUNT_ID => $settings->getAccountId(),
            LiveChatSessionDomainObjectAbstract::ORGANIZER_ID => $organizerId,
            LiveChatSessionDomainObjectAbstract::EVENT_ID => $event?->getId(),
            LiveChatSessionDomainObjectAbstract::STATUS => LiveChatSessionStatus::OPEN->name,
            LiveChatSessionDomainObjectAbstract::IP_HASH => $ipHash,
        ]);

        return new LiveChatTurnDTO(
            session: $session,
            messages: collect(),
            greeting: $this->greetingFor($organizerId, $event),
        );
    }

    /**
     * Welcome line of the chat: about the event of the page when there is one, about the organizer's events otherwise.
     */
    public const DEFAULT_AVATAR_PATH = 'organizer_chat_avatar/anicka-Q5Bgg.webp';

    public static function greeting(bool $tutoiement, ?string $eventTitle = null, ?string $venueName = null): string
    {
        $eventTitle = self::label($eventTitle);
        if ($eventTitle === '') {
            return $tutoiement
                ? 'Bonjour ! Pose-moi ta question sur nos événements, je te réponds tout de suite.'
                : 'Bonjour ! Posez-moi votre question sur nos événements, je vous réponds tout de suite.';
        }

        $locale = $tutoiement ? CustomerLocale::FRENCH_TUTOIEMENT : 'fr';
        $venueName = self::shortVenueName($venueName);
        if ($venueName !== '' && mb_stripos($eventTitle, $venueName) !== false) {
            $eventTitle = trim((string) preg_replace('/\s*[:|@-]\s*'.preg_quote($venueName, '/').'\s*$/iu', '', $eventTitle)) ?: $eventTitle;
            $venueName = '';
        }
        if ($venueName !== '' && str_starts_with($locale, 'fr')) {
            $venueName = self::frenchPlace($venueName);
        }

        return $venueName !== ''
            ? __('Hello! A question about :event at :venue? I will answer right away.', ['event' => $eventTitle, 'venue' => $venueName], $locale)
            : __('Hello! A question about :event? I will answer right away.', ['event' => $eventTitle], $locale);
    }

    /**
     * « Le 5/5 - Bar / Restaurant / Live » → « Le 5/5 »; empty when the short name is still too long for a greeting.
     */
    public static function shortVenueName(?string $venueName): string
    {
        $parts = preg_split('/\s+-\s*|\s*[|,(]/u', self::label($venueName), 2);
        $short = trim((string) ($parts[0] ?? ''));

        return mb_strlen($short) > self::MAX_GREETING_VENUE_LENGTH ? '' : $short;
    }

    /**
     * French preposition contracted with the article of the place: « au 5/5 », « à la Plage », « aux Arènes »,
     * « à l'Escale », « à Mamoudzou ».
     */
    public static function frenchPlace(string $venueName): string
    {
        if (preg_match('/^l[\'’]\s*(.+)$/iu', $venueName, $matches)) {
            return "à l'".$matches[1];
        }

        if (preg_match('/^(les|le|la)\s+(.+)$/iu', $venueName, $matches)) {
            return match (mb_strtolower($matches[1])) {
                'le' => 'au '.$matches[2],
                'la' => 'à la '.$matches[2],
                default => 'aux '.$matches[2],
            };
        }

        return 'à '.$venueName;
    }

    private static function label(?string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', LiveChatReplyGenerator::cleanText((string) $text)) ?? '');
    }

    private function greetingFor(int $organizerId, ?EventDomainObject $event): string
    {
        return self::greeting(
            $this->isTutoiement($organizerId),
            $event?->getTitle(),
            $event !== null ? self::venueName($event) : null,
        );
    }

    public static function venueName(EventDomainObject $event): ?string
    {
        $settings = $event->getEventSettings();
        if ($settings?->getIsOnlineEvent()) {
            return null;
        }

        foreach ([$event->getLocationDetails(), $settings?->getLocationDetails()] as $details) {
            if (is_string($details)) {
                $details = json_decode($details, true);
            }
            $venue = is_array($details) ? trim((string) ($details['venue_name'] ?? '')) : '';
            if ($venue !== '') {
                return $venue;
            }
        }

        return null;
    }

    /**
     * @throws LiveChatUnavailableException
     */
    public function findSession(string $publicId): LiveChatSessionDomainObject
    {
        $session = $publicId !== '' ? $this->sessionRepository->findFirstWhere([
            LiveChatSessionDomainObjectAbstract::PUBLIC_ID => $publicId,
        ]) : null;

        if ($session === null || $this->findEnabledSettings($session->getOrganizerId()) === null) {
            throw new LiveChatUnavailableException(__('The chat is not available.'));
        }

        return $session;
    }

    /**
     * @throws LiveChatUnavailableException
     */
    public function messages(string $publicId): LiveChatTurnDTO
    {
        $session = $this->findSession($publicId);

        return new LiveChatTurnDTO(
            session: $session,
            messages: $this->messageRepository->findLatestForSession($session->getId(), self::TRANSCRIPT_LENGTH),
            askContact: $this->contactFormShown($session),
            pendingQuestion: $this->questionService->openForSession($session->getId())->isNotEmpty(),
        );
    }

    /**
     * Contact details are asked from the third message of the visitor, unless they offer them or ask to be called
     * back; never after a refusal. Once asked, the small form stays until given or refused.
     */
    public static function contactAllowed(int $visitorMessageCount, string $lastVisitorMessage, bool $contactKnown, bool $declined): bool
    {
        if ($contactKnown || $declined) {
            return false;
        }

        return $visitorMessageCount >= self::CONTACT_FROM_MESSAGE || self::offersContact($lastVisitorMessage);
    }

    /**
     * The model may ask for contact details only for something the organizer has to answer, or when the visitor
     * asks to be called back: never for a price or a schedule it answered itself.
     */
    public static function modelMayAskContact(LiveChatReplyDTO $reply, string $lastVisitorMessage): bool
    {
        return $reply->askContact
            && ($reply->needsFollowUp || $reply->questionForOrganizer !== null || self::offersContact($lastVisitorMessage));
    }

    public static function offersContact(string $message): bool
    {
        return preg_match('/(\+?\d[\d\s.\-]{7,}\d)|([^\s@]+@[^\s@]+\.[^\s@]+)|\b(rappel|rappeler|rappelle|recontact|appelle[rz]?|appel|joindre|mon num|mon numéro|mon tel|mon tél|mon mail|mon e-?mail)/iu', $message) === 1;
    }

    public static function refusesContact(string $message): bool
    {
        return preg_match('/^\s*(non|nan|nope|no|pas besoin|non merci|ça ira|ca ira|sans façon|je (ne )?pr[ée]f[èe]re pas|pas maintenant|pas la peine|pas de num[ée]ro|je (ne )?veux pas)\b/iu', $message) === 1;
    }

    private function contactFormShown(LiveChatSessionDomainObject $session): bool
    {
        return $session->getContactAskedAt() !== null
            && $session->getContactDeclinedAt() === null
            && ! $this->contactKnown($session);
    }

    private function contactPolicy(LiveChatSessionDomainObject $session, string $lastVisitorMessage, bool $contactKnown): string
    {
        return match (true) {
            $contactKnown => 'inutile, elles sont déjà connues',
            $session->getContactDeclinedAt() !== null => 'refusée par le visiteur, ne la refais jamais',
            $session->getContactAskedAt() !== null => 'déjà faite, le formulaire reste affiché, ne la refais pas dans le texte',
            ! self::contactAllowed($session->getVisitorMessageCount(), $lastVisitorMessage, false, false) => sprintf(
                'pas encore (avant le %de message du visiteur), sauf s\'il propose lui-même son numéro, demande à être rappelé, ou si tu transmets sa demande ou une question à l\'organisateur',
                self::CONTACT_FROM_MESSAGE,
            ),
            default => 'permise seulement si tu transmets une demande ou une question à l\'organisateur, ou si le visiteur demande à être recontacté ; jamais pour une question de prix, d\'horaire ou de billets à laquelle tu réponds',
        };
    }

    /**
     * @throws LiveChatUnavailableException
     * @throws LiveChatLimitReachedException
     * @throws Throwable
     */
    public function post(string $publicId, string $content, string $ip, bool $bookingButtonShown = false, bool $bookingFormOnPage = false): LiveChatTurnDTO
    {
        $session = $this->findSession($publicId);
        $settings = $this->findEnabledSettings($session->getOrganizerId());
        $content = mb_substr(trim(strip_tags($content)), 0, self::MAX_MESSAGE_LENGTH);

        if ($session->getVisitorMessageCount() >= (int) $this->config->get('services.live_chat.max_messages_per_session', 20)) {
            throw new LiveChatLimitReachedException(
                __('This conversation has reached its message limit. Leave your contact details and the organizer will get back to you.'),
                LiveChatLimitReachedException::SESSION,
            );
        }

        $this->hit(
            'live-chat-messages:'.$session->getIpHash(),
            (int) $this->config->get('services.live_chat.max_messages_per_ip_per_hour', 60),
            LiveChatLimitReachedException::IP,
        );

        $visitorMessage = $this->addMessage($session, LiveChatAuthorType::VISITOR, $content, [
            LiveChatSessionDomainObjectAbstract::VISITOR_MESSAGE_COUNT => $session->getVisitorMessageCount() + 1,
        ]);
        $session = $this->sessionRepository->findById($session->getId());
        $contactKnown = $this->contactKnown($session);
        $sensitiveTopic = SmsSensitiveTopicDetector::detect($content);
        $sensitive = $sensitiveTopic !== null;

        if (! $contactKnown && $session->getContactAskedAt() !== null && $session->getContactDeclinedAt() === null
            && self::refusesContact($content)) {
            $session = $this->sessionRepository->updateFromArray($session->getId(), [
                LiveChatSessionDomainObjectAbstract::CONTACT_DECLINED_AT => now()->toDateTimeString(),
            ]);
        }

        if ($session->getSmsConversationId() !== null) {
            $this->handoffService->appendToConversation($settings, $session, $visitorMessage, $sensitive);
        }

        $resendCode = LiveChatTicketResendService::extractCode($content);
        if ($resendCode !== null && $this->ticketResendService->hasPendingCode($session)) {
            return $this->ticketResendTurn(
                $session,
                $settings,
                $visitorMessage,
                $this->ticketResendService->verifyCode($session, $resendCode, $ip),
                $contactKnown,
            );
        }

        $held = $contactKnown ? collect() : $this->questionService->heldForSession($session->getId());
        $typedContact = $held->isNotEmpty() ? self::extractContact($content) : null;
        if ($typedContact !== null) {
            return $this->forwardWithTypedContact($session, $settings, $visitorMessage, $typedContact['phone'], $typedContact['email']);
        }

        $forwardedWithoutContact = false;
        $contactAgain = false;
        if ($held->isNotEmpty()) {
            $requests = (int) $held->max(fn (LiveChatQuestionDomainObject $question) => $question->getContactRequests());
            if ($session->getContactDeclinedAt() !== null || $requests >= LiveChatQuestionService::MAX_CONTACT_REQUESTS) {
                $this->questionService->releaseHeld($session->getId());
                $session = $this->sessionRepository->findById($session->getId());
                $forwardedWithoutContact = true;
            } else {
                $contactAgain = true;
            }
        }

        $routing = $this->routerDecision($session, $content);
        $moderatorUnavailable = ! $routing->allowed && $routing->rule === '-';
        if (! $routing->allowed && ! $moderatorUnavailable) {
            return new LiveChatTurnDTO(session: $session, messages: collect([$visitorMessage]));
        }

        if (! $moderatorUnavailable && ! $this->generator->isUnderDailyLimit($session->getOrganizerId())) {
            if (! $contactKnown) {
                return new LiveChatTurnDTO(session: $session, messages: collect([$visitorMessage]), contactFormFallback: true);
            }

            $holding = $this->addMessage($session, LiveChatAuthorType::AGENT, $this->isTutoiement($session->getOrganizerId())
                ? "C'est noté, j'ai tes coordonnées et je te réponds dès que possible."
                : "C'est noté, j'ai vos coordonnées et je vous réponds dès que possible.");
            if ($session->getSmsConversationId() !== null) {
                $this->handoffService->appendToConversation($settings, $session, $holding, true);
            }

            return new LiveChatTurnDTO(session: $session, messages: collect([$visitorMessage, $holding]));
        }

        $reply = $moderatorUnavailable ? $this->heldReply($session, $content) : $this->reply($session, $settings, $contactKnown, $content, match (true) {
            $contactAgain => 'Ta question à l\'organisateur attend encore son numéro ou son e-mail : redemande-les une seule fois, poliment et autrement que la première fois, en une phrase (le petit formulaire est affiché sous ta réponse).',
            $forwardedWithoutContact => 'Sa question vient de partir chez l\'organisateur sans coordonnées. Une phrase l\'explique automatiquement après ta réponse : ne parle ni de coordonnées ni de transmission.',
            default => null,
        }, $bookingButtonShown, $bookingFormOnPage);
        $resend = match (true) {
            $reply->ticketResend && $reply->ticketResendFirstName !== null && $reply->ticketResendPhone !== null => $this->ticketResendService->requestCode(
                $session,
                $reply->ticketResendFirstName,
                $reply->ticketResendPhone,
                $this->visitorTexts($session),
                $ip,
            ),
            $reply->ticketResend && $reply->ticketResendEmail !== null => $this->ticketResendService->resendByEmail(
                $session,
                $reply->ticketResendEmail,
                $this->visitorTexts($session),
                $ip,
            ),
            default => null,
        };
        if ($resend !== null) {
            $session = $this->keepResendContact($session, $reply);
            $reply = new LiveChatReplyDTO(
                messages: $resend->messages,
                needsFollowUp: $resend->needsFollowUp,
                askContact: false,
                reason: $resend->reason,
                ticketResend: true,
            );
        }
        $askedAsQuestion = $reply->questionForOrganizer !== null && in_array($sensitiveTopic, self::TOPICS_ASKED_AS_QUESTION, true);
        if ($sensitive && ! $askedAsQuestion && ! $reply->needsFollowUp && ! $reply->refundRequest && ! $reply->ticketResend) {
            $reply = new LiveChatReplyDTO(
                messages: $reply->messages,
                needsFollowUp: true,
                askContact: ! $contactKnown,
                reason: $reply->reason,
            );
        }

        if (! $moderatorUnavailable && $resend === null && ! $this->replyAllowed($session, $reply)) {
            $reply = $this->heldReply($session, $content);
        }

        $declined = $session->getContactDeclinedAt() !== null;
        $contactForQuestion = false;
        if ($reply->questionForOrganizer !== null && ! $reply->needsFollowUp && ! $reply->refundRequest) {
            $openIds = $this->questionService->openForSession($session->getId())
                ->map(fn (LiveChatQuestionDomainObject $question) => $question->getId())
                ->all();
            $asked = $this->questionService->ask($session, $reply->questionForOrganizer, $content, holdForContact: ! $contactKnown && ! $declined);

            if ($asked === null) {
                $reply = new LiveChatReplyDTO(
                    messages: $reply->messages,
                    needsFollowUp: true,
                    askContact: ! $contactKnown,
                    reason: mb_substr(__('question to check: :question', ['question' => $reply->questionForOrganizer]), 0, 255),
                );
            } elseif (! in_array($asked->getId(), $openIds, true)) {
                $contactForQuestion = $asked->getStatus() === LiveChatQuestionStatus::AWAITING_CONTACT->name;
                $forwardedWithoutContact = $forwardedWithoutContact || (! $contactKnown && ! $contactForQuestion);
            }
        }

        $tutoiement = $this->isTutoiement($session->getOrganizerId());
        $variant = $session->getModelCallCount();
        $bubbles = $reply->messages;
        if ($contactForQuestion && ! $contactAgain) {
            $bubbles = self::withContactRequest($bubbles, self::pick($tutoiement ? self::CONTACT_FOR_QUESTION_TU : self::CONTACT_FOR_QUESTION_VOUS, $variant));
        } elseif ($contactAgain) {
            $bubbles = self::withContactRequest($bubbles, self::pick($tutoiement ? self::CONTACT_AGAIN_TU : self::CONTACT_AGAIN_VOUS, $variant));
            $this->questionService->markContactRequested($session->getId());
        }
        $contactForFollowUp = $reply->needsFollowUp && ! $reply->refundRequest && ! $contactKnown && ! $declined
            && ! $contactForQuestion && ! $contactAgain && $session->getContactAskedAt() === null;
        if ($contactForFollowUp) {
            $bubbles = self::withContactRequest($bubbles, self::pick($tutoiement ? self::CONTACT_FOR_FOLLOW_UP_TU : self::CONTACT_FOR_FOLLOW_UP_VOUS, $variant));
        }
        if ($forwardedWithoutContact) {
            $bubbles = self::withExtraBubble($bubbles, self::pick($tutoiement ? self::WITHOUT_CONTACT_TU : self::WITHOUT_CONTACT_VOUS, $variant));
        }

        $askContact = ! $reply->refundRequest
            && ! $contactKnown
            && ! $declined
            && ($contactForQuestion || $contactAgain || $contactForFollowUp || $session->getContactAskedAt() !== null || (
                self::contactAllowed($session->getVisitorMessageCount(), $content, $contactKnown, $declined)
                && self::modelMayAskContact($reply, $content)
            ));

        $agentMessages = collect();
        foreach ($bubbles as $index => $bubble) {
            $agentMessages->push($this->addMessage($session, LiveChatAuthorType::AGENT, $bubble, $index === 0 ? [
                LiveChatSessionDomainObjectAbstract::NEEDS_FOLLOW_UP => $session->getNeedsFollowUp() || $reply->needsFollowUp,
                LiveChatSessionDomainObjectAbstract::FOLLOW_UP_REASON => $reply->reason ?? $session->getFollowUpReason(),
                LiveChatSessionDomainObjectAbstract::CONTACT_ASKED_AT => $session->getContactAskedAt()
                    ?? ($askContact ? now()->toDateTimeString() : null),
            ] : [], countModelCall: $index === 0));
        }
        $session = $this->sessionRepository->findById($session->getId());

        if ($session->getSmsConversationId() !== null) {
            foreach ($agentMessages as $agentMessage) {
                $this->handoffService->appendToConversation($settings, $session, $agentMessage, $reply->needsFollowUp);
            }
        }

        return new LiveChatTurnDTO(
            session: $session,
            messages: collect([$visitorMessage, ...$agentMessages]),
            askContact: $askContact,
            refundForm: $reply->refundRequest,
            pendingQuestion: $this->questionService->openForSession($session->getId())->isNotEmpty(),
        );
    }

    /**
     * A step of the ticket resend (code checked, too many codes) answered without the model.
     */
    private function ticketResendTurn(
        LiveChatSessionDomainObject $session,
        OrganizerSmsSettingDomainObject $settings,
        LiveChatMessageDomainObject $visitorMessage,
        LiveChatTicketResendReplyDTO $resend,
        bool $contactKnown,
    ): LiveChatTurnDTO {
        $askContact = $resend->needsFollowUp && ! $contactKnown && $session->getContactDeclinedAt() === null;
        $agentMessages = collect();
        foreach ($resend->messages as $index => $bubble) {
            $agentMessages->push($this->addMessage($session, LiveChatAuthorType::AGENT, $bubble, $index === 0 ? [
                LiveChatSessionDomainObjectAbstract::NEEDS_FOLLOW_UP => $session->getNeedsFollowUp() || $resend->needsFollowUp,
                LiveChatSessionDomainObjectAbstract::FOLLOW_UP_REASON => $resend->reason ?? $session->getFollowUpReason(),
                LiveChatSessionDomainObjectAbstract::CONTACT_ASKED_AT => $session->getContactAskedAt()
                    ?? ($askContact ? now()->toDateTimeString() : null),
            ] : []));
        }
        $session = $this->sessionRepository->findById($session->getId());

        if ($session->getSmsConversationId() !== null) {
            foreach ($agentMessages as $agentMessage) {
                $this->handoffService->appendToConversation($settings, $session, $agentMessage, $resend->needsFollowUp);
            }
        }

        return new LiveChatTurnDTO(
            session: $session,
            messages: collect([$visitorMessage, ...$agentMessages]),
            askContact: $askContact,
            pendingQuestion: $this->questionService->openForSession($session->getId())->isNotEmpty(),
        );
    }

    /**
     * @return list<string>
     */
    private function visitorTexts(LiveChatSessionDomainObject $session): array
    {
        return $this->messageRepository->findLatestForSession($session->getId(), self::THREAD_LENGTH)
            ->filter(fn (LiveChatMessageDomainObject $message) => $message->getAuthorType() === LiveChatAuthorType::VISITOR->name)
            ->map(fn (LiveChatMessageDomainObject $message) => (string) $message->getContent())
            ->values()
            ->all();
    }

    /**
     * A phone number or an e-mail written in the message itself, valid as in the contact form.
     *
     * @return array{phone: ?string, email: ?string}|null
     */
    public static function extractContact(string $message): ?array
    {
        $email = preg_match('/[^\s@<>()"\',;:]+@[^\s@<>()"\',;:]+\.[a-z]{2,}/iu', $message, $match) === 1
            ? Str::lower(rtrim($match[0], '.'))
            : null;

        $phone = null;
        if (preg_match('/\+?\d[\d\s.\-]{7,}\d/u', $message, $match) === 1) {
            $phone = SmsPhoneNormalizer::normalize($match[0]);
            if ($phone !== null && preg_match('/^\+[1-9]\d{7,14}$/', $phone) !== 1) {
                $phone = null;
            }
        }

        return $phone === null && $email === null ? null : ['phone' => $phone, 'email' => $email];
    }

    public static function asksForContact(string $text): bool
    {
        return preg_match('/num[ée]ro|t[ée]l[ée]phone|\bt[ée]l\b|e-?mail|\bmail\b|coordonn[ée]es/iu', $text) === 1;
    }

    /**
     * Makes sure the reply asks for a phone number or an e-mail: the line is added only when no bubble does.
     *
     * @param  list<string>  $bubbles
     * @return list<string>
     */
    public static function withContactRequest(array $bubbles, string $line): array
    {
        foreach ($bubbles as $bubble) {
            if (self::asksForContact($bubble)) {
                return $bubbles;
            }
        }

        return self::withExtraBubble($bubbles, $line);
    }

    /**
     * @param  list<string>  $bubbles
     * @return list<string>
     */
    public static function withExtraBubble(array $bubbles, string $line): array
    {
        if (count($bubbles) < LiveChatReplyGenerator::MAX_BUBBLES) {
            return [...$bubbles, $line];
        }

        $last = count($bubbles) - 1;
        $bubbles[$last] .= ' '.$line;

        return $bubbles;
    }

    /**
     * @param  list<string>  $lines
     */
    private static function pick(array $lines, int $variant): string
    {
        return $lines[abs($variant) % count($lines)];
    }

    /**
     * The visitor wrote their number or e-mail in the chat after being asked for it about a question: they are kept
     * as the contact details of the chat and the held questions leave for the organizer at once.
     *
     * @throws Throwable
     */
    private function forwardWithTypedContact(
        LiveChatSessionDomainObject $session,
        OrganizerSmsSettingDomainObject $settings,
        LiveChatMessageDomainObject $visitorMessage,
        ?string $phone,
        ?string $email,
    ): LiveChatTurnDTO {
        $session = $this->sessionRepository->updateFromArray($session->getId(), [
            LiveChatSessionDomainObjectAbstract::VISITOR_PHONE => $phone ?? $session->getVisitorPhone(),
            LiveChatSessionDomainObjectAbstract::VISITOR_EMAIL => $email ?? $session->getVisitorEmail(),
            LiveChatSessionDomainObjectAbstract::CONTACT_GIVEN_AT => now()->toDateTimeString(),
        ]);

        $held = $this->questionService->heldForSession($session->getId())->count();
        $sent = $this->questionService->releaseHeld($session->getId());

        $agentMessage = $this->addMessage(
            $session,
            LiveChatAuthorType::AGENT,
            self::forwardConfirmation($this->isTutoiement($session->getOrganizerId()), $phone, $email),
        );
        $session = $this->sessionRepository->findById($session->getId());

        if ($session->getSmsConversationId() !== null) {
            $this->handoffService->appendToConversation($settings, $session, $agentMessage, $sent < $held);
        } elseif ($sent < $held) {
            $session = $this->handOffKnownContact($session);
        }

        return new LiveChatTurnDTO(
            session: $session,
            messages: collect([$visitorMessage, $agentMessage]),
            pendingQuestion: $this->questionService->openForSession($session->getId())->isNotEmpty(),
        );
    }

    public static function forwardConfirmation(bool $tutoiement, ?string $phone, ?string $email): string
    {
        return match (true) {
            $phone !== null && $tutoiement => "Merci, je vérifie et je te réponds au {$phone}.",
            $phone !== null => "Merci, je vérifie et je vous réponds au {$phone}.",
            $tutoiement => "Merci, je vérifie et je te réponds par e-mail à {$email}.",
            default => "Merci, je vérifie et je vous réponds par e-mail à {$email}.",
        };
    }

    /**
     * @throws LiveChatUnavailableException
     * @throws LiveChatInvalidContactException
     * @throws Throwable
     */
    public function submitContact(string $publicId, ?string $phone, ?string $email): LiveChatTurnDTO
    {
        $session = $this->findSession($publicId);
        $settings = $this->findEnabledSettings($session->getOrganizerId());

        $normalizedPhone = null;
        if ($phone !== null && trim($phone) !== '') {
            $normalizedPhone = SmsPhoneNormalizer::normalize($phone);
            if ($normalizedPhone === null || preg_match('/^\+[1-9]\d{7,14}$/', $normalizedPhone) !== 1) {
                throw new LiveChatInvalidContactException(__('Invalid phone number'), 'phone');
            }
        }

        $email = $email !== null && trim($email) !== '' ? Str::lower(trim($email)) : null;
        if ($normalizedPhone === null && $email === null) {
            throw new LiveChatInvalidContactException(__('Enter a phone number or an e-mail address.'), 'phone');
        }

        $tutoiement = $this->isTutoiement($session->getOrganizerId());
        $bySms = $normalizedPhone !== null && $this->handoffService->canRelayBySms($settings);
        $hasHeldQuestion = $this->questionService->heldForSession($session->getId())->isNotEmpty();
        $confirmation = match (true) {
            $hasHeldQuestion => self::forwardConfirmation($tutoiement, $normalizedPhone, $email),
            $bySms && $tutoiement => "Merci, c'est noté. Je te réponds par SMS au {$normalizedPhone}.",
            $bySms => "Merci, c'est noté. Je vous réponds par SMS au {$normalizedPhone}.",
            $normalizedPhone !== null && $tutoiement => "Merci, c'est noté. Je te recontacte au {$normalizedPhone}.",
            $normalizedPhone !== null => "Merci, c'est noté. Je vous recontacte au {$normalizedPhone}.",
            $tutoiement => "Merci, c'est noté. Je te réponds par e-mail à {$email}.",
            default => "Merci, c'est noté. Je vous réponds par e-mail à {$email}.",
        };

        $turn = $this->databaseManager->transaction(function () use ($session, $settings, $normalizedPhone, $email, $confirmation, $bySms) {
            $this->sessionRepository->updateFromArray($session->getId(), [
                LiveChatSessionDomainObjectAbstract::VISITOR_PHONE => $normalizedPhone ?? $session->getVisitorPhone(),
                LiveChatSessionDomainObjectAbstract::VISITOR_EMAIL => $email ?? $session->getVisitorEmail(),
                LiveChatSessionDomainObjectAbstract::STATUS => LiveChatSessionStatus::HANDED_OFF->name,
                LiveChatSessionDomainObjectAbstract::CONTACT_GIVEN_AT => now()->toDateTimeString(),
            ]);

            $agentMessage = $this->addMessage($session, LiveChatAuthorType::AGENT, $confirmation);
            $session = $this->sessionRepository->findById($session->getId());
            $transcript = $this->messageRepository->findLatestForSession($session->getId(), self::TRANSCRIPT_LENGTH);

            if ($bySms && $session->getSmsConversationId() === null) {
                $conversation = $this->handoffService->handOffToSms($settings, $session, $normalizedPhone, $transcript);
                $session = $this->sessionRepository->updateFromArray($session->getId(), [
                    LiveChatSessionDomainObjectAbstract::SMS_CONVERSATION_ID => $conversation->getId(),
                ]);
            } elseif ($session->getSmsConversationId() !== null) {
                $this->handoffService->appendToConversation($settings, $session, $agentMessage, true);
            } else {
                $this->handoffService->handOffByEmail(
                    $this->organizerRepository->findById($session->getOrganizerId()),
                    $settings,
                    $session,
                    $transcript,
                );
            }

            return new LiveChatTurnDTO(session: $session, messages: collect([$agentMessage]));
        });

        if (! $hasHeldQuestion) {
            return $turn;
        }

        $this->questionService->releaseHeld($session->getId());

        return new LiveChatTurnDTO(
            session: $this->sessionRepository->findById($session->getId()),
            messages: $turn->messages,
            pendingQuestion: $this->questionService->openForSession($session->getId())->isNotEmpty(),
        );
    }

    /**
     * Adds a message written outside the model (refund steps) and mirrors it to the SMS conversation of the chat, if any.
     *
     * @param  array<string, mixed>  $sessionAttributes
     */
    public function record(
        LiveChatSessionDomainObject $session,
        LiveChatAuthorType $author,
        string $content,
        array $sessionAttributes = [],
        bool $needsFollowUp = false,
    ): LiveChatMessageDomainObject {
        $session = $this->sessionRepository->findById($session->getId());
        $message = $this->addMessage($session, $author, $content, [
            ...$sessionAttributes,
            ...($author === LiveChatAuthorType::VISITOR ? [
                LiveChatSessionDomainObjectAbstract::VISITOR_MESSAGE_COUNT => $session->getVisitorMessageCount() + 1,
            ] : []),
        ]);

        if ($session->getSmsConversationId() !== null) {
            $settings = $this->findEnabledSettings($session->getOrganizerId());
            if ($settings !== null) {
                $this->handoffService->appendToConversation(
                    $settings,
                    $this->sessionRepository->findById($session->getId()),
                    $message,
                    $needsFollowUp,
                );
            }
        }

        return $message;
    }

    /**
     * Hands the chat over to the organizer when the contact details of the visitor are already known
     * (for instance the e-mail of an order checked during a refund request), with the transcript.
     *
     * @throws Throwable
     */
    public function handOffKnownContact(LiveChatSessionDomainObject $session): LiveChatSessionDomainObject
    {
        $session = $this->sessionRepository->findById($session->getId());
        $settings = $this->findEnabledSettings($session->getOrganizerId());
        if ($settings === null || ! $this->contactKnown($session)) {
            return $session;
        }

        return $this->databaseManager->transaction(function () use ($session, $settings) {
            $session = $this->sessionRepository->updateFromArray($session->getId(), [
                LiveChatSessionDomainObjectAbstract::STATUS => LiveChatSessionStatus::HANDED_OFF->name,
                LiveChatSessionDomainObjectAbstract::CONTACT_GIVEN_AT => $session->getContactGivenAt() ?? now()->toDateTimeString(),
            ]);

            if ($session->getSmsConversationId() !== null) {
                return $session;
            }

            $transcript = $this->messageRepository->findLatestForSession($session->getId(), self::TRANSCRIPT_LENGTH);
            if ($session->getVisitorPhone() !== null && $this->handoffService->canRelayBySms($settings)) {
                $conversation = $this->handoffService->handOffToSms($settings, $session, $session->getVisitorPhone(), $transcript);

                return $this->sessionRepository->updateFromArray($session->getId(), [
                    LiveChatSessionDomainObjectAbstract::SMS_CONVERSATION_ID => $conversation->getId(),
                ]);
            }

            $this->handoffService->handOffByEmail(
                $this->organizerRepository->findById($session->getOrganizerId()),
                $settings,
                $session,
                $transcript,
            );

            return $session;
        });
    }

    private function reply(
        LiveChatSessionDomainObject $session,
        OrganizerSmsSettingDomainObject $settings,
        bool $contactKnown,
        string $content,
        ?string $questionContactNote = null,
        bool $bookingButtonShown = false,
        bool $bookingFormOnPage = false,
    ): LiveChatReplyDTO {
        /** @var OrganizerDomainObject $organizer */
        $organizer = $this->organizerRepository->findById($session->getOrganizerId());
        $tutoiement = $this->isTutoiement($session->getOrganizerId());
        $events = $this->catalogService->getUpcomingEvents($session->getOrganizerId(), withDetails: true);

        try {
            return $this->generator->generate(new LiveChatRequestDTO(
                organizerId: $session->getOrganizerId(),
                sessionId: $session->getId(),
                smsConversationId: $session->getSmsConversationId(),
                organizerName: $organizer->getName(),
                timezone: $organizer->getTimezone() ?: 'UTC',
                instructions: null,
                tutoiement: $tutoiement,
                contactKnown: $contactKnown,
                currentEventId: $session->getEventId(),
                thread: $this->messageRepository->findLatestForSession($session->getId(), self::THREAD_LENGTH),
                events: $events,
                refundAvailable: $session->getRefundedAt() === null
                    && $this->refundProtectionService->isAvailableForOrganizer($session->getOrganizerId()),
                greeting: $this->greetingFor($session->getOrganizerId(), $this->eventOfOrganizer($session->getOrganizerId(), $session->getEventId())),
                handedOff: $session->getNeedsFollowUp()
                    || $session->getStatus() === LiveChatSessionStatus::HANDED_OFF->name
                    || $session->getSmsConversationId() !== null,
                visitorMessageNumber: $session->getVisitorMessageCount(),
                contactPolicy: $this->contactPolicy($session, $content, $contactKnown),
                pendingQuestions: $this->questionService->openForSession($session->getId())
                    ->map(fn ($question) => $question->getQuestion())
                    ->values()
                    ->all(),
                knowledge: $this->knowledgeService->forEvents(
                    $session->getOrganizerId(),
                    $events->map(fn (SmsAssistantEventInfoDTO $event) => $event->id)->filter()->values()->all(),
                ),
                publications: $this->knowledgeService->publications($session->getOrganizerId()),
                questionContactNote: $questionContactNote,
                ticketResendAvailable: $this->handoffService->canRelayBySms($settings),
                promoCodes: $this->promoContextBuilder->forEvents(
                    $events->map(fn (SmsAssistantEventInfoDTO $event) => $event->id)->filter()->values()->all(),
                ),
                bookingButtonShown: $bookingButtonShown,
                bookingFormOnPage: $bookingFormOnPage,
            ));
        } catch (SmsAssistantUnavailableException|SmsAssistantFailedException|SmsAssistantLimitReachedException) {
            $replies = $tutoiement ? self::HOLDING_REPLIES_TU : self::HOLDING_REPLIES_VOUS;

            return new LiveChatReplyDTO(
                messages: [$replies[$session->getVisitorMessageCount() % count($replies)]],
                needsFollowUp: true,
                askContact: ! $contactKnown,
                reason: __('the assistant could not answer'),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $sessionAttributes
     */
    private function addMessage(
        LiveChatSessionDomainObject $session,
        LiveChatAuthorType $author,
        string $content,
        array $sessionAttributes = [],
        bool $countModelCall = false,
    ): LiveChatMessageDomainObject {
        /** @var LiveChatMessageDomainObject $message */
        $message = $this->messageRepository->create([
            LiveChatMessageDomainObjectAbstract::LIVE_CHAT_SESSION_ID => $session->getId(),
            LiveChatMessageDomainObjectAbstract::AUTHOR_TYPE => $author->name,
            LiveChatMessageDomainObjectAbstract::CONTENT => $content,
        ]);

        $this->sessionRepository->updateFromArray($session->getId(), [
            ...$sessionAttributes,
            LiveChatSessionDomainObjectAbstract::LAST_MESSAGE_AT => now()->toDateTimeString(),
            ...($countModelCall ? [
                LiveChatSessionDomainObjectAbstract::MODEL_CALL_COUNT => $session->getModelCallCount() + 1,
            ] : []),
        ]);

        return $message;
    }

    /**
     * The single router of Anicka decides whether the assistant may answer: Jo or another channel may already be
     * talking to this visitor. Held by a rule: nothing automatic is written, the router leaves a note and a task for a
     * human. Refused because the router could not decide (rule « - »): the visitor gets the fixed waiting message.
     */
    private function routerDecision(LiveChatSessionDomainObject $session, string $content): UneAnickaDecisionDTO
    {
        if ($this->router === null) {
            return UneAnickaDecisionDTO::allowedByDefault('no router');
        }

        return $this->router->decide('billetterie-chat', $this->routerContact($session), 'chat', $content, $session->getOrganizerId());
    }

    /**
     * The reply written by the model is read by the moderator before the visitor sees it.
     */
    private function replyAllowed(LiveChatSessionDomainObject $session, LiveChatReplyDTO $reply): bool
    {
        if ($this->moderation === null) {
            return true;
        }

        return $this->moderation->review(
            'billetterie-chat',
            'chat',
            $this->routerContact($session),
            $reply->text(),
            'chat:'.$session->getPublicId(),
        )->allowed;
    }

    private function routerContact(LiveChatSessionDomainObject $session): string
    {
        return $session->getVisitorPhone() ?? $session->getVisitorEmail() ?? 'chat:'.$session->getPublicId();
    }

    /**
     * Fixed waiting message, and the question of the visitor goes to the organizer.
     */
    private function heldReply(LiveChatSessionDomainObject $session, string $content): LiveChatReplyDTO
    {
        $replies = $this->isTutoiement($session->getOrganizerId()) ? self::HOLDING_REPLIES_TU : self::HOLDING_REPLIES_VOUS;

        return new LiveChatReplyDTO(
            messages: [$replies[$session->getVisitorMessageCount() % count($replies)]],
            needsFollowUp: false,
            askContact: false,
            reason: __('reply held by the moderator'),
            questionForOrganizer: $content,
        );
    }

    /**
     * The number or e-mail given to find the tickets is kept as the contact of the chat: never asked again, and the
     * chat joins the same person on the other channels.
     */
    private function keepResendContact(LiveChatSessionDomainObject $session, LiveChatReplyDTO $reply): LiveChatSessionDomainObject
    {
        $texts = $this->visitorTexts($session);
        $phone = $reply->ticketResendPhone !== null ? LiveChatTicketResendService::normalizePhone($reply->ticketResendPhone) : null;
        $digits = $phone !== null ? substr($phone, -9) : null;
        $phoneWritten = $digits !== null && collect($texts)->contains(
            fn (string $text) => str_contains(preg_replace('/\D+/', '', $text) ?? '', $digits)
        );
        $email = $reply->ticketResendEmail !== null ? Str::lower(trim($reply->ticketResendEmail)) : null;
        $emailWritten = $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && collect($texts)->contains(fn (string $text) => str_contains(Str::lower($text), $email));

        $changes = array_filter([
            LiveChatSessionDomainObjectAbstract::VISITOR_PHONE => $phoneWritten && $session->getVisitorPhone() === null ? $phone : null,
            LiveChatSessionDomainObjectAbstract::VISITOR_EMAIL => $emailWritten && $session->getVisitorEmail() === null ? $email : null,
        ]);

        return $changes !== [] ? $this->sessionRepository->updateFromArray($session->getId(), $changes) : $session;
    }

    private function contactKnown(LiveChatSessionDomainObject $session): bool
    {
        return $session->getVisitorPhone() !== null || $session->getVisitorEmail() !== null;
    }

    /**
     * @throws LiveChatLimitReachedException
     */
    private function hit(string $key, int $max, string $limit): void
    {
        if ($max <= 0) {
            return;
        }

        if ($this->rateLimiter->tooManyAttempts($key, $max)) {
            throw new LiveChatLimitReachedException(
                __('Too many messages for now. Leave your contact details or try again later.'),
                $limit,
            );
        }

        $this->rateLimiter->hit($key, self::RATE_WINDOW_SECONDS);
    }

    private function ipHash(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) $this->config->get('app.key'));
    }

    private function findEnabledSettings(int $organizerId): ?OrganizerSmsSettingDomainObject
    {
        if (! $this->generator->isConfigured()) {
            return null;
        }

        /** @var OrganizerSmsSettingDomainObject|null $settings */
        $settings = $this->settingsRepository->findFirstWhere([
            OrganizerSmsSettingDomainObjectAbstract::ORGANIZER_ID => $organizerId,
        ]);

        if ($settings !== null) {
            return $settings->getLiveChatEnabled() ? $settings : null;
        }

        return $this->defaultSettings($organizerId);
    }

    /**
     * An organizer who never opened the SMS tab has no settings row: the chat is on by default and, without an SMS line,
     * every hand-over goes to the organizer by e-mail. Nothing is written for a public visit.
     */
    private function defaultSettings(int $organizerId): ?OrganizerSmsSettingDomainObject
    {
        /** @var OrganizerDomainObject|null $organizer */
        $organizer = $this->organizerRepository->findFirstWhere(['id' => $organizerId]);
        if ($organizer === null) {
            return null;
        }

        return (new OrganizerSmsSettingDomainObject)
            ->setOrganizerId($organizerId)
            ->setAccountId($organizer->getAccountId())
            ->setLiveChatEnabled(true)
            ->setLiveChatStyle(LiveChatStyle::MESSAGING->value)
            ->setNotifyOnInboundSms(true);
    }

    private function eventOfOrganizer(int $organizerId, ?int $eventId): ?EventDomainObject
    {
        if ($eventId === null) {
            return null;
        }

        return $this->eventRepository->loadRelation(EventSettingDomainObject::class)->findFirstWhere([
            EventDomainObjectAbstract::ID => $eventId,
            EventDomainObjectAbstract::ORGANIZER_ID => $organizerId,
        ]);
    }

    private function isTutoiement(int $organizerId): bool
    {
        return $this->customerLocaleResolver->addressFormForOrganizerId($organizerId) === CustomerAddressForm::TU;
    }
}

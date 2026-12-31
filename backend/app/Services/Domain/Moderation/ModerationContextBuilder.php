<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Moderation;

use HiEvents\DomainObjects\Enums\LiveChatAuthorType;
use HiEvents\DomainObjects\Enums\RefundDecision;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\Generated\EventDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\OrganizerDomainObjectAbstract;
use HiEvents\DomainObjects\LiveChatMessageDomainObject;
use HiEvents\DomainObjects\LiveChatQuestionDomainObject;
use HiEvents\DomainObjects\LiveChatRefundRequestDomainObject;
use HiEvents\DomainObjects\LiveChatSessionDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Helper\Currency;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Event\DailyReport\EventDailyReportService;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The plain text the moderator reads instead of a Chatwoot history: what the person asked and what was already said.
 */
class ModerationContextBuilder
{
    public const CHAT_MESSAGES = 6;

    private const MAX_LINE_LENGTH = 500;

    private const MAX_LENGTH = 4000;

    public function __construct(
        private readonly LiveChatMessageRepositoryInterface $messageRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly OrganizerRepositoryInterface $organizerRepository,
    ) {}

    public function forChat(LiveChatSessionDomainObject $session): string
    {
        $lines = [
            'Type : chat de la page événement',
            ...$this->eventAndOrganizer($session->getEventId(), $session->getOrganizerId()),
            'Conversation ('.self::CHAT_MESSAGES.' derniers messages, du plus ancien au plus récent) :',
        ];

        foreach ($this->messageRepository->findLatestForSession($session->getId(), self::CHAT_MESSAGES) as $message) {
            /** @var LiveChatMessageDomainObject $message */
            $author = $message->getAuthorType() === LiveChatAuthorType::VISITOR->name ? 'Visiteur' : 'Anicka';
            $lines[] = $author.' : '.self::oneLine((string) $message->getContent());
        }

        return self::join($lines);
    }

    public function forRefund(LiveChatRefundRequestDomainObject $request): string
    {
        $timezone = $this->timezone($request->getEventId(), $request->getOrganizerId());
        $decision = match ($request->getDecision()) {
            RefundDecision::APPROVED->name => 'acceptée',
            RefundDecision::REFUSED->name => 'refusée',
            default => null,
        };

        return self::join([
            'Type : demande de remboursement',
            ...$this->eventAndOrganizer($request->getEventId(), $request->getOrganizerId()),
            'Référence : R'.$request->getId(),
            'Demande du client : remboursement de '.$this->amount($request).', motif : '.self::oneLine($request->getReason() ?: 'non précisé'),
            'Demandée le : '.$this->date($request->getCreatedAt(), $timezone),
            'Décision de l\'organisateur : '.($decision === null
                ? 'en attente'
                : $decision.' le '.$this->date($request->getDecidedAt(), $timezone)),
        ]);
    }

    public function forRelay(LiveChatQuestionDomainObject $question): string
    {
        return self::join([
            'Type : réponse de l\'organisateur à une question du chat',
            ...$this->eventAndOrganizer($question->getEventId(), $question->getOrganizerId()),
            'Question du visiteur : '.self::oneLine((string) $question->getQuestion()),
            'Message du visiteur : '.self::oneLine((string) $question->getVisitorMessage()),
            'Réponse de l\'organisateur : '.self::oneLine((string) $question->getAnswer()),
        ]);
    }

    /**
     * @return list<string>
     */
    private function eventAndOrganizer(?int $eventId, int $organizerId): array
    {
        $event = $this->event($eventId);
        /** @var OrganizerDomainObject|null $organizer */
        $organizer = $this->organizerRepository->findFirstWhere([OrganizerDomainObjectAbstract::ID => $organizerId]);
        $timezone = $this->timezone($eventId, $organizerId);

        return [
            'Événement : '.($event === null
                ? 'aucun'
                : self::oneLine((string) $event->getTitle()).', le '.$this->date($event->getStartDate(), $timezone).' ('.$timezone.')'),
            'Organisateur : '.self::oneLine((string) ($organizer?->getName() ?? '')),
        ];
    }

    private function event(?int $eventId): ?EventDomainObject
    {
        return $eventId === null ? null : $this->eventRepository->findFirstWhere([EventDomainObjectAbstract::ID => $eventId]);
    }

    private function timezone(?int $eventId, int $organizerId): string
    {
        $timezone = $this->event($eventId)?->getTimezone();
        if (! $timezone) {
            /** @var OrganizerDomainObject|null $organizer */
            $organizer = $this->organizerRepository->findFirstWhere([OrganizerDomainObjectAbstract::ID => $organizerId]);
            $timezone = $organizer?->getTimezone();
        }

        return $timezone ?: EventDailyReportService::DEFAULT_TIMEZONE;
    }

    private function amount(LiveChatRefundRequestDomainObject $request): string
    {
        return str_replace(["\u{202F}", "\u{00A0}"], ' ', Currency::format((float) $request->getAmount(), $request->getCurrency() ?: 'EUR', 'fr_FR'));
    }

    private function date(?string $utc, string $timezone): string
    {
        if ($utc === null || $utc === '') {
            return 'date inconnue';
        }

        try {
            return Carbon::parse($utc, 'UTC')->setTimezone($timezone)->format('d/m/Y \à H:i');
        } catch (Throwable) {
            return 'date inconnue';
        }
    }

    private static function oneLine(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_LINE_LENGTH);
    }

    /**
     * @param  list<string>  $lines
     */
    private static function join(array $lines): string
    {
        return mb_substr(implode("\n", $lines), 0, self::MAX_LENGTH);
    }
}

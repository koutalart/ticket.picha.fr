<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Event;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Organizer\CustomDomainCurrentEventService;
use HiEvents\Services\Domain\PublicUrl\PublicBaseUrlResolver;
use HiEvents\Services\Domain\Sms\SmsShortLinkService;

/**
 * The link given to people in conversations (chat, SMS, e-mail): the organizer's bare domain when it shows this
 * event at its root, otherwise the event's short link. Never the long /event/ address.
 */
class EventShareUrlService
{
    /** @var array<int, string> */
    private array $cache = [];

    public function __construct(
        private readonly OrganizerRepositoryInterface $organizerRepository,
        private readonly CustomDomainCurrentEventService $currentEventService,
        private readonly SmsShortLinkService $shortLinkService,
    ) {}

    public function forEvent(EventDomainObject $event): string
    {
        $id = (int) $event->getId();

        return $this->cache[$id] ??= $this->resolve($event);
    }

    private function resolve(EventDomainObject $event): string
    {
        $organizer = $event->getOrganizer();
        if ($organizer === null && $event->getOrganizerId() !== null) {
            /** @var OrganizerDomainObject|null $organizer */
            $organizer = $this->organizerRepository->findFirst($event->getOrganizerId());
        }

        $domain = PublicBaseUrlResolver::activeCustomDomain($organizer);
        if ($domain !== null && $this->currentEventService->findEventToRedirectTo($organizer)?->getId() === $event->getId()) {
            return 'https://'.$domain;
        }

        return $this->shortLinkService->shorten($event, $event->getEventUrl());
    }
}

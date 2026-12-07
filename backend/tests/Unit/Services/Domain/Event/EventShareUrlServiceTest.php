<?php

namespace Tests\Unit\Services\Domain\Event;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Event\EventShareUrlService;
use HiEvents\Services\Domain\Organizer\CustomDomainCurrentEventService;
use HiEvents\Services\Domain\Sms\SmsShortLinkService;
use Mockery;
use Tests\TestCase;

class EventShareUrlServiceTest extends TestCase
{
    public function test_current_event_of_a_custom_domain_is_given_as_the_domain(): void
    {
        $organizer = (new OrganizerDomainObject)->setId(4)->setStatus('LIVE')->setCustomDomain('innocent976.yt');
        $current = (new EventDomainObject)->setId(33)->setTitle('Finale')->setOrganizerId(4)->setAccountId(1)->setOrganizer($organizer);
        $other = (new EventDomainObject)->setId(34)->setTitle('Autre')->setOrganizerId(4)->setAccountId(1)->setOrganizer($organizer);

        $currentEvent = Mockery::mock(CustomDomainCurrentEventService::class);
        $currentEvent->shouldReceive('findEventToRedirectTo')->andReturn($current);
        $shortLinks = Mockery::mock(SmsShortLinkService::class);
        $shortLinks->shouldReceive('shorten')->once()->with($other, $other->getEventUrl())->andReturn('https://innocent976.yt/abcdefg');

        $service = new EventShareUrlService(Mockery::mock(OrganizerRepositoryInterface::class), $currentEvent, $shortLinks);

        $this->assertSame('https://innocent976.yt', $service->forEvent($current));
        $this->assertSame('https://innocent976.yt/abcdefg', $service->forEvent($other));
        $this->assertSame('https://innocent976.yt/abcdefg', $service->forEvent($other));
    }

    public function test_without_custom_domain_the_short_link_is_given(): void
    {
        $organizer = (new OrganizerDomainObject)->setId(8)->setStatus('LIVE');
        $event = (new EventDomainObject)->setId(14)->setTitle('Concert')->setOrganizerId(8)->setAccountId(1)->setOrganizer($organizer);

        $currentEvent = Mockery::mock(CustomDomainCurrentEventService::class);
        $currentEvent->shouldNotReceive('findEventToRedirectTo');
        $shortLinks = Mockery::mock(SmsShortLinkService::class);
        $shortLinks->shouldReceive('shorten')->andReturn('https://ticket.picha.fr/q1w2e3r');

        $service = new EventShareUrlService(Mockery::mock(OrganizerRepositoryInterface::class), $currentEvent, $shortLinks);

        $this->assertSame('https://ticket.picha.fr/q1w2e3r', $service->forEvent($event));
    }
}

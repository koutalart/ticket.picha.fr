<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Event;

use HiEvents\DomainObjects\Enums\AttendeeDetailsCollectionMethod;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSettingDomainObject;
use HiEvents\Services\Application\Handlers\EventSettings\DTO\UpdateEventSettingsDTO;
use Tests\TestCase;

class AttendeeDetailsPerTicketDefaultTest extends TestCase
{
    public function test_a_new_event_asks_the_name_of_each_participant(): void
    {
        $this->assertSame('PER_TICKET', (new EventSettingDomainObject)->getAttendeeDetailsCollectionMethod());
        $this->assertSame('PER_TICKET', (new OrganizerSettingDomainObject)->getDefaultAttendeeDetailsCollectionMethod());
        $this->assertSame(
            AttendeeDetailsCollectionMethod::PER_TICKET,
            UpdateEventSettingsDTO::createWithDefaults(1, 1, (new OrganizerDomainObject)->setEmail('a@b.fr')->setName('Org'))->attendee_details_collection_method,
        );
    }
}

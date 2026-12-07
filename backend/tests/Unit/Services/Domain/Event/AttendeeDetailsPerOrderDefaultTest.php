<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Event;

use HiEvents\DomainObjects\Enums\AttendeeDetailsCollectionMethod;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSettingDomainObject;
use HiEvents\Services\Application\Handlers\EventSettings\DTO\UpdateEventSettingsDTO;
use Tests\TestCase;

class AttendeeDetailsPerOrderDefaultTest extends TestCase
{
    public function test_a_new_event_asks_the_details_once_per_order(): void
    {
        $this->assertSame('PER_ORDER', (new EventSettingDomainObject)->getAttendeeDetailsCollectionMethod());
        $this->assertSame('PER_ORDER', (new OrganizerSettingDomainObject)->getDefaultAttendeeDetailsCollectionMethod());
        $this->assertSame(
            AttendeeDetailsCollectionMethod::PER_ORDER,
            UpdateEventSettingsDTO::createWithDefaults(1, 1, (new OrganizerDomainObject)->setEmail('a@b.fr')->setName('Org'))->attendee_details_collection_method,
        );
    }
}

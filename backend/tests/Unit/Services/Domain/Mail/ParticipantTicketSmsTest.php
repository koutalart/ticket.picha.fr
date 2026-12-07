<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Mail;

use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\Helper\KioskSentinelEmail;
use HiEvents\Jobs\Attendee\SendTicketAfterAttendeeContactChangeJob;
use HiEvents\Services\Domain\Mail\SendOrderDetailsService;
use Illuminate\Support\Facades\Bus;
use ReflectionMethod;
use Tests\TestCase;

class ParticipantTicketSmsTest extends TestCase
{
    public function test_only_participants_with_their_own_phone_get_an_sms(): void
    {
        Bus::fake();

        $order = (new OrderDomainObject)->setId(1)->setEventId(33)->setPhone('+262639000001')->setAttendees(collect([
            (new AttendeeDomainObject)->setId(10)->setPhone(null),
            (new AttendeeDomainObject)->setId(11)->setPhone('+262639000001'),
            (new AttendeeDomainObject)->setId(12)->setPhone('+262639000002'),
        ]));

        $method = new ReflectionMethod(SendOrderDetailsService::class, 'sendParticipantTicketSms');
        $method->invoke($this->app->make(SendOrderDetailsService::class), $order);

        Bus::assertDispatchedTimes(SendTicketAfterAttendeeContactChangeJob::class, 1);
        Bus::assertDispatched(SendTicketAfterAttendeeContactChangeJob::class, fn ($job) => $job->attendeeId === 12
            && $job->eventId === 33 && $job->sendEmail === false && $job->sendSms === true);
    }

    public function test_a_buyer_without_email_gets_their_own_tickets_by_sms(): void
    {
        Bus::fake();

        $order = (new OrderDomainObject)->setId(7)->setEventId(33)->setPhone('+262639000001')
            ->setEmail(KioskSentinelEmail::forSmsOnlyOrder(7))
            ->setAttendees(collect([
                (new AttendeeDomainObject)->setId(10)->setPhone('+262639000001'),
                (new AttendeeDomainObject)->setId(11)->setPhone('+262639000001'),
                (new AttendeeDomainObject)->setId(12)->setPhone(null),
            ]));

        $method = new ReflectionMethod(SendOrderDetailsService::class, 'sendParticipantTicketSms');
        $method->invoke($this->app->make(SendOrderDetailsService::class), $order);

        Bus::assertDispatchedTimes(SendTicketAfterAttendeeContactChangeJob::class, 2);
    }

    public function test_box_office_orders_keep_their_own_sms(): void
    {
        Bus::fake();

        $order = (new OrderDomainObject)->setId(8)->setEventId(33)->setPhone('+262639000001')
            ->setEmail(KioskSentinelEmail::forBoxOfficeSale(3))
            ->setAttendees(collect([
                (new AttendeeDomainObject)->setId(10)->setPhone('+262639000001'),
            ]));

        $method = new ReflectionMethod(SendOrderDetailsService::class, 'sendParticipantTicketSms');
        $method->invoke($this->app->make(SendOrderDetailsService::class), $order);

        Bus::assertNotDispatched(SendTicketAfterAttendeeContactChangeJob::class);
    }
}

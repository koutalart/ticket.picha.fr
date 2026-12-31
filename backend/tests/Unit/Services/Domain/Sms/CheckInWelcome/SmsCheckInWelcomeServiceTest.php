<?php

namespace Tests\Unit\Services\Domain\Sms\CheckInWelcome;

use HiEvents\DomainObjects\Enums\SmsMessageAuthorType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\OrganizerSmsSettingDomainObject;
use HiEvents\DomainObjects\SmsCheckinWelcomeDomainObject;
use HiEvents\DomainObjects\SmsMessageDomainObject;
use HiEvents\Exceptions\SmsGatewayException;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSmsSettingRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCheckinWelcomeRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCustomerDirectoryRepositoryInterface;
use HiEvents\Services\Domain\Sms\CheckInWelcome\SmsCheckInWelcomeMessageGenerator;
use HiEvents\Services\Domain\Sms\CheckInWelcome\SmsCheckInWelcomeService;
use HiEvents\Services\Domain\Sms\DTO\SendSmsDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsCheckInWelcomeMessageDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsReminderAttendeeDTO;
use HiEvents\Services\Domain\Sms\SmsSendService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\TestCase;

class SmsCheckInWelcomeServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const ORGANIZER_ID = 4;

    private const EVENT_ID = 7;

    private const ATTENDEE_ID = 120;

    private OrganizerSmsSettingRepositoryInterface|MockInterface $settingsRepository;

    private SmsCustomerDirectoryRepositoryInterface|MockInterface $directoryRepository;

    private SmsCheckinWelcomeRepositoryInterface|MockInterface $welcomeRepository;

    private SmsCheckInWelcomeMessageGenerator|MockInterface $generator;

    private SmsSendService|MockInterface $sendService;

    private SmsCheckInWelcomeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-02 21:00:00');

        $eventRepository = Mockery::mock(EventRepositoryInterface::class);
        $eventRepository->shouldReceive('findFirstWhere')->with(['id' => self::EVENT_ID])->andReturn(
            (new EventDomainObject)->setId(self::EVENT_ID)->setOrganizerId(self::ORGANIZER_ID)->setTitle('Halloween')
                ->setStatus('LIVE')->setTimezone('Indian/Mayotte')
                ->setStartDate('2027-01-02 20:00:00')->setEndDate('2027-01-03 04:00:00')
        );
        $this->settingsRepository = Mockery::mock(OrganizerSmsSettingRepositoryInterface::class);
        $this->settingsRepository->shouldReceive('findFirstWhere')->andReturn(
            (new OrganizerSmsSettingDomainObject)->setOrganizerId(self::ORGANIZER_ID)->setCheckinWelcomeSmsEnabled(true)
        )->byDefault();
        $this->directoryRepository = Mockery::mock(SmsCustomerDirectoryRepositoryInterface::class);
        $this->directoryRepository->shouldReceive('findAttendeesWithPhone')->andReturn(collect([
            new SmsReminderAttendeeDTO(attendeeId: self::ATTENDEE_ID, phone: '0639 25 02 06', firstName: 'Nadia', lastName: 'M'),
        ]))->byDefault();
        $this->welcomeRepository = Mockery::mock(SmsCheckinWelcomeRepositoryInterface::class);
        $this->welcomeRepository->shouldReceive('findFirstWhere')->andReturnNull()->byDefault();
        $this->welcomeRepository->shouldReceive('create')->andReturn((new SmsCheckinWelcomeDomainObject)->setId(1))->byDefault();
        $this->welcomeRepository->shouldReceive('updateFromArray')->andReturnUsing(
            fn (int $id, array $attributes) => (new SmsCheckinWelcomeDomainObject)->setId($id)->setStatus($attributes['status'])
        )->byDefault();
        $this->generator = Mockery::mock(SmsCheckInWelcomeMessageGenerator::class);
        $this->generator->shouldReceive('generate')->andReturn(
            new SmsCheckInWelcomeMessageDTO(content: 'Nadia, bienvenue à Halloween !', source: SmsCheckInWelcomeMessageGenerator::SOURCE_MODEL)
        )->byDefault();
        $this->sendService = Mockery::mock(SmsSendService::class);

        $this->service = new SmsCheckInWelcomeService(
            $eventRepository,
            $this->settingsRepository,
            $this->directoryRepository,
            $this->welcomeRepository,
            $this->generator,
            $this->sendService,
            new NullLogger,
        );
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[DataProvider('momentsOutsideTheEvent')]
    public function test_never_welcomes_a_ticket_scanned_outside_the_event(string $now): void
    {
        Carbon::setTestNow($now);
        $this->welcomeRepository->shouldNotReceive('create');
        $this->generator->shouldNotReceive('generate');
        $this->sendService->shouldNotReceive('send');

        $this->assertNull($this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID));
    }

    public static function momentsOutsideTheEvent(): array
    {
        return [
            'another date of the tour, a week earlier' => ['2026-12-27 00:39:39'],
            'the night before' => ['2027-01-01 22:00:00'],
            'just before the window' => ['2027-01-02 13:59:59'],
            'just after the window' => ['2027-01-03 07:00:01'],
        ];
    }

    #[DataProvider('momentsDuringTheEvent')]
    public function test_welcomes_from_the_doors_to_the_end(string $now): void
    {
        Carbon::setTestNow($now);
        $this->sendService->shouldReceive('send')->once()->andReturn((new SmsMessageDomainObject)->setId(57));

        $this->assertSame('SENT', $this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID)?->getStatus());
    }

    public static function momentsDuringTheEvent(): array
    {
        return [
            'early doors' => ['2027-01-02 14:00:00'],
            'after midnight' => ['2027-01-03 01:30:00'],
            'party running late' => ['2027-01-03 06:30:00'],
        ];
    }

    public function test_sends_one_welcome_on_first_check_in(): void
    {
        $this->welcomeRepository->shouldReceive('create')->once()->with(Mockery::on(
            fn (array $attributes) => $attributes['event_id'] === self::EVENT_ID
                && $attributes['phone'] === '+262639250206'
                && $attributes['status'] === 'SENDING'
        ))->andReturn((new SmsCheckinWelcomeDomainObject)->setId(1));
        $this->sendService->shouldReceive('send')->once()->with(Mockery::on(
            fn (SendSmsDTO $sms) => $sms->organizerId === self::ORGANIZER_ID
                && $sms->phone === '+262639250206'
                && $sms->content === 'Nadia, bienvenue à Halloween !'
                && $sms->authorType === SmsMessageAuthorType::AUTOMATIC
        ))->andReturn((new SmsMessageDomainObject)->setId(55));

        $result = $this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID);

        $this->assertSame('SENT', $result?->getStatus());
    }

    public function test_does_nothing_when_setting_is_disabled(): void
    {
        $this->settingsRepository->shouldReceive('findFirstWhere')->andReturn(
            (new OrganizerSmsSettingDomainObject)->setOrganizerId(self::ORGANIZER_ID)->setCheckinWelcomeSmsEnabled(false)
        );
        $this->directoryRepository->shouldNotReceive('findAttendeesWithPhone');
        $this->welcomeRepository->shouldNotReceive('create');
        $this->sendService->shouldNotReceive('send');

        $this->assertNull($this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID));
    }

    public function test_skips_attendee_without_phone_silently(): void
    {
        $this->directoryRepository->shouldReceive('findAttendeesWithPhone')->andReturn(collect([
            new SmsReminderAttendeeDTO(attendeeId: self::ATTENDEE_ID, phone: null, firstName: 'Sur place', lastName: 'N°012'),
        ]));
        $this->welcomeRepository->shouldNotReceive('create');
        $this->generator->shouldNotReceive('generate');
        $this->sendService->shouldNotReceive('send');

        $this->assertNull($this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID));
    }

    public function test_never_sends_twice_to_the_same_phone_for_the_event(): void
    {
        $this->welcomeRepository->shouldReceive('findFirstWhere')->with([
            'event_id' => self::EVENT_ID,
            'phone' => '+262639250206',
        ])->andReturn((new SmsCheckinWelcomeDomainObject)->setId(1)->setStatus('SENT'));
        $this->welcomeRepository->shouldNotReceive('create');
        $this->sendService->shouldNotReceive('send');

        $this->assertNull($this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID + 1));
    }

    public function test_concurrent_scan_of_the_same_phone_loses_the_claim(): void
    {
        $this->welcomeRepository->shouldReceive('create')->andThrow(Mockery::mock(UniqueConstraintViolationException::class));
        $this->sendService->shouldNotReceive('send');

        $this->assertNull($this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID));
    }

    public function test_passes_the_organizer_tone_and_templates_to_the_generator(): void
    {
        $this->settingsRepository->shouldReceive('findFirstWhere')->andReturn(
            (new OrganizerSmsSettingDomainObject)
                ->setOrganizerId(self::ORGANIZER_ID)
                ->setCheckinWelcomeSmsEnabled(true)
                ->setCheckinWelcomeSmsPrompt('Tu es Innocent.')
                ->setCheckinWelcomeSmsTemplates("Karibu {prenom} ! 🎃\n\nBienvenue {prenom} 👻")
        );
        $this->generator->shouldReceive('generate')->once()->with(
            'Nadia',
            'Halloween',
            'Tu es Innocent.',
            ['Karibu {prenom} ! 🎃', 'Bienvenue {prenom} 👻'],
        )->andReturn(new SmsCheckInWelcomeMessageDTO(content: 'Karibu Nadia ! 🎃', source: SmsCheckInWelcomeMessageGenerator::SOURCE_TEMPLATE));
        $this->sendService->shouldReceive('send')->once()->andReturn((new SmsMessageDomainObject)->setId(56));

        $this->assertSame('SENT', $this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID)?->getStatus());
    }

    public function test_failed_send_is_recorded_and_not_thrown(): void
    {
        $this->sendService->shouldReceive('send')->andThrow(new SmsGatewayException('down'));

        $result = $this->service->sendForAttendee(self::EVENT_ID, self::ATTENDEE_ID);

        $this->assertSame('FAILED', $result?->getStatus());
    }
}

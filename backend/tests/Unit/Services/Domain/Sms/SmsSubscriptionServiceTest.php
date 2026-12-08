<?php

namespace Tests\Unit\Services\Domain\Sms;

use HiEvents\DomainObjects\SmsOptOutDomainObject;
use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\Exceptions\InvalidSmsPhoneNumberException;
use HiEvents\Repository\Interfaces\SmsOptOutRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsSubscriptionRepositoryInterface;
use HiEvents\Services\Domain\Sms\DTO\SmsCampaignImportRecipientDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionRequestDTO;
use HiEvents\Services\Domain\Sms\SmsSubscriptionService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SmsSubscriptionServiceTest extends TestCase
{
    private SmsSubscriptionRepositoryInterface|MockInterface $subscriptionRepository;

    private SmsOptOutRepositoryInterface|MockInterface $optOutRepository;

    private SmsSubscriptionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 10:00:00');

        $this->subscriptionRepository = Mockery::mock(SmsSubscriptionRepositoryInterface::class);
        $this->optOutRepository = Mockery::mock(SmsOptOutRepositoryInterface::class);
        $this->service = new SmsSubscriptionService($this->subscriptionRepository, $this->optOutRepository);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public static function phones(): array
    {
        return [
            'local Mayotte mobile' => ['0639 12 34 56', '+262639123456'],
            'local Mayotte mobile with dots' => ['06.39.12.34.56', '+262639123456'],
            'local Mayotte landline' => ['0269 61 00 00', '+262269610000'],
            'local La Réunion mobile' => ['0692123456', '+262692123456'],
            'already E.164' => ['+262 639 12 34 56', '+262639123456'],
            'international prefix 00' => ['00262639123456', '+262639123456'],
            'Mayotte number written with +33' => ['+33639123456', '+262639123456'],
            'local metropolitan mobile' => ['06 12 34 56 78', '+33612345678'],
            'nine digits Mayotte mobile' => ['639123456', '+262639123456'],
        ];
    }

    #[DataProvider('phones')]
    public function test_phone_is_normalized_to_e164(string $input, string $expected): void
    {
        $this->assertSame($expected, SmsSubscriptionService::normalizePhone($input));
    }

    public static function invalidPhones(): array
    {
        return [
            'letters' => ['abc'],
            'too short' => ['12345'],
            'too short with plus' => ['+1234567'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function test_invalid_phone_is_rejected(string $input): void
    {
        $this->assertNull(SmsSubscriptionService::normalizePhone($input));

        $this->subscriptionRepository->shouldNotReceive('create');
        $this->expectException(InvalidSmsPhoneNumberException::class);

        $this->service->subscribe(new SmsSubscriptionRequestDTO(organizerId: 9, firstName: 'Mina', phone: $input));
    }

    public function test_new_number_is_subscribed_with_its_normalized_phone(): void
    {
        $this->subscriptionRepository->shouldReceive('findFirstWhere')
            ->once()
            ->with(['organizer_id' => 9, 'phone' => '+262639123456'])
            ->andReturnNull();
        $this->subscriptionRepository->shouldReceive('create')
            ->once()
            ->withArgs(fn (array $attributes) => $attributes['organizer_id'] === 9
                && $attributes['phone'] === '+262639123456'
                && $attributes['first_name'] === 'Mina'
                && $attributes['source'] === 'wawasalegy.com'
                && $attributes['unsubscribed_at'] === null
                && $attributes['consented_at'] === '2026-12-08 10:00:00')
            ->andReturn((new SmsSubscriptionDomainObject)->setId(1));

        $subscription = $this->service->subscribe(new SmsSubscriptionRequestDTO(
            organizerId: 9,
            firstName: 'Mina',
            phone: '0639 12 34 56',
            source: 'wawasalegy.com',
        ));

        $this->assertSame(1, $subscription->getId());
    }

    public function test_duplicate_silently_refreshes_first_name_source_and_consent(): void
    {
        $existing = (new SmsSubscriptionDomainObject)->setId(5)->setPhone('+262639123456')->setSource('old');
        $this->subscriptionRepository->shouldReceive('findFirstWhere')
            ->with(['organizer_id' => 9, 'phone' => '+262639123456'])
            ->andReturn($existing);
        $this->subscriptionRepository->shouldNotReceive('create');
        $this->subscriptionRepository->shouldReceive('updateFromArray')
            ->once()
            ->withArgs(fn (int $id, array $attributes) => $id === 5
                && $attributes['first_name'] === 'Amina'
                && $attributes['source'] === 'instagram'
                && $attributes['unsubscribed_at'] === null
                && $attributes['consented_at'] === '2026-12-08 10:00:00')
            ->andReturn($existing);

        $this->service->subscribe(new SmsSubscriptionRequestDTO(organizerId: 9, firstName: 'Amina', phone: '+262639123456', source: 'instagram'));
    }

    public function test_duplicate_of_an_unsubscribed_person_subscribes_them_again_and_keeps_the_source(): void
    {
        $existing = (new SmsSubscriptionDomainObject)->setId(6)->setPhone('+262639123456')
            ->setSource('wawasalegy.com')->setUnsubscribedAt('2026-11-01 08:00:00');
        $this->subscriptionRepository->shouldReceive('findFirstWhere')->andReturn($existing);
        $this->subscriptionRepository->shouldReceive('updateFromArray')
            ->once()
            ->withArgs(fn (int $id, array $attributes) => $id === 6
                && $attributes['unsubscribed_at'] === null
                && $attributes['source'] === 'wawasalegy.com')
            ->andReturn($existing);

        $this->service->subscribe(new SmsSubscriptionRequestDTO(organizerId: 9, firstName: 'Mina', phone: '0639123456'));
    }

    public function test_concurrent_duplicate_falls_back_to_an_update(): void
    {
        $existing = (new SmsSubscriptionDomainObject)->setId(7)->setPhone('+262639123456');
        $this->subscriptionRepository->shouldReceive('findFirstWhere')->twice()->andReturn(null, $existing);
        $this->subscriptionRepository->shouldReceive('create')->once()->andThrow(Mockery::mock(UniqueConstraintViolationException::class));
        $this->subscriptionRepository->shouldReceive('updateFromArray')->once()->with(7, Mockery::type('array'))->andReturn($existing);

        $this->assertSame($existing, $this->service->subscribe(new SmsSubscriptionRequestDTO(organizerId: 9, firstName: 'Mina', phone: '0639123456')));
    }

    public function test_unsubscribe_closes_the_active_subscriptions_of_the_number_and_its_plus_33_spelling(): void
    {
        $this->subscriptionRepository->shouldReceive('updateWhere')
            ->once()
            ->withArgs(fn (array $attributes, array $where) => $attributes['unsubscribed_at'] === '2026-12-08 10:00:00'
                && $where === [
                    'organizer_id' => 9,
                    ['phone', 'in', ['+262639123456', '+33639123456']],
                    ['unsubscribed_at', 'null', null],
                ])
            ->andReturn(1);

        $this->assertSame(1, $this->service->unsubscribe(9, '+262639123456'));
    }

    public function test_resume_reopens_only_unsubscribed_rows(): void
    {
        $this->subscriptionRepository->shouldReceive('updateWhere')
            ->once()
            ->with(['unsubscribed_at' => null], [
                'organizer_id' => 9,
                ['phone', 'in', ['+262639123456', '+33639123456']],
                ['unsubscribed_at', 'not null', null],
            ])
            ->andReturn(1);

        $this->assertSame(1, $this->service->resume(9, '0639123456'));
    }

    public function test_unsubscribe_ignores_an_invalid_number(): void
    {
        $this->subscriptionRepository->shouldNotReceive('updateWhere');

        $this->assertSame(0, $this->service->unsubscribe(9, 'abc'));
    }

    public function test_campaign_recipients_are_the_active_subscribers_not_on_the_stop_list(): void
    {
        $this->optOutRepository->shouldReceive('findWhere')
            ->once()
            ->with(['organizer_id' => 9])
            ->andReturn(collect([
                (new SmsOptOutDomainObject)->setPhone('+262639000002'),
                (new SmsOptOutDomainObject)->setPhone('+33639000003'),
            ]));
        $this->subscriptionRepository->shouldReceive('findWhere')
            ->once()
            ->with(['organizer_id' => 9, ['unsubscribed_at', 'null', null]])
            ->andReturn(collect([
                (new SmsSubscriptionDomainObject)->setId(4)->setPhone('+262639000004')->setFirstName('Zaya'),
                (new SmsSubscriptionDomainObject)->setId(1)->setPhone('+262639000001')->setFirstName('Mina'),
                (new SmsSubscriptionDomainObject)->setId(2)->setPhone('+262639000002')->setFirstName('Said'),
                (new SmsSubscriptionDomainObject)->setId(3)->setPhone('+262639000003')->setFirstName('Ali'),
            ]));

        $recipients = $this->service->campaignRecipients(9);

        $this->assertEquals([
            new SmsCampaignImportRecipientDTO(phone: '+262639000001', contactName: 'Mina'),
            new SmsCampaignImportRecipientDTO(phone: '+262639000004', contactName: 'Zaya'),
        ], $recipients);
    }
}

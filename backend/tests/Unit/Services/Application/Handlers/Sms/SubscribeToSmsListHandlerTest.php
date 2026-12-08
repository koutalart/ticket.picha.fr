<?php

namespace Tests\Unit\Services\Application\Handlers\Sms;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Sms\DTO\SubscribeToSmsListDTO;
use HiEvents\Services\Application\Handlers\Sms\SubscribeToSmsListHandler;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionRequestDTO;
use HiEvents\Services\Domain\Sms\SmsSubscriptionService;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class SubscribeToSmsListHandlerTest extends TestCase
{
    private OrganizerRepositoryInterface|MockInterface $organizerRepository;

    private SmsSubscriptionService|MockInterface $subscriptionService;

    private SubscribeToSmsListHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizerRepository = Mockery::mock(OrganizerRepositoryInterface::class);
        $this->subscriptionService = Mockery::mock(SmsSubscriptionService::class);
        $purifier = Mockery::mock(HtmlPurifierService::class);
        $purifier->shouldReceive('purify')->andReturnUsing(fn (?string $value) => $value);

        $this->handler = new SubscribeToSmsListHandler($this->organizerRepository, $this->subscriptionService, $purifier);
    }

    public function test_filled_honeypot_stores_nothing(): void
    {
        $this->organizerRepository->shouldNotReceive('findFirstWhere');
        $this->subscriptionService->shouldNotReceive('subscribe');

        $this->assertFalse($this->handler->handle($this->dto(website: 'http://spam.example')));
    }

    public function test_subscription_is_forwarded_with_a_cleaned_first_name_and_source(): void
    {
        $this->organizerRepository->shouldReceive('findFirstWhere')
            ->with(['id' => 9])
            ->andReturn((new OrganizerDomainObject)->setId(9)->setStatus(OrganizerStatus::LIVE->name));
        $this->subscriptionService->shouldReceive('subscribe')
            ->once()
            ->withArgs(fn (SmsSubscriptionRequestDTO $dto) => $dto->organizerId === 9
                && $dto->firstName === 'Mina'
                && $dto->phone === '0639 12 34 56'
                && $dto->source === 'wawasalegy.com')
            ->andReturn((new SmsSubscriptionDomainObject)->setId(1));

        $this->assertTrue($this->handler->handle($this->dto(firstName: '  <b>Mina</b> ', source: ' wawasalegy.com ')));
    }

    public function test_empty_source_is_stored_as_null(): void
    {
        $this->organizerRepository->shouldReceive('findFirstWhere')->andReturn((new OrganizerDomainObject)->setId(9)->setStatus(OrganizerStatus::LIVE->name));
        $this->subscriptionService->shouldReceive('subscribe')
            ->once()
            ->withArgs(fn (SmsSubscriptionRequestDTO $dto) => $dto->source === null)
            ->andReturn((new SmsSubscriptionDomainObject)->setId(1));

        $this->assertTrue($this->handler->handle($this->dto(source: '   ')));
    }

    public function test_unknown_organizer_is_rejected(): void
    {
        $this->organizerRepository->shouldReceive('findFirstWhere')->andReturnNull();
        $this->subscriptionService->shouldNotReceive('subscribe');

        $this->expectException(ResourceNotFoundException::class);

        $this->handler->handle($this->dto());
    }

    public function test_archived_organizer_is_rejected(): void
    {
        $this->organizerRepository->shouldReceive('findFirstWhere')
            ->andReturn((new OrganizerDomainObject)->setId(9)->setStatus(OrganizerStatus::ARCHIVED->name));
        $this->subscriptionService->shouldNotReceive('subscribe');

        $this->expectException(ResourceNotFoundException::class);

        $this->handler->handle($this->dto());
    }

    private function dto(string $firstName = 'Mina', ?string $source = null, ?string $website = null): SubscribeToSmsListDTO
    {
        return new SubscribeToSmsListDTO(
            organizer_id: 9,
            first_name: $firstName,
            phone: '0639 12 34 56',
            source: $source,
            website: $website,
        );
    }
}

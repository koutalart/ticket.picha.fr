<?php

namespace Tests\Unit\Jobs\Message;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\MessageDomainObject;
use HiEvents\DomainObjects\Status\MessageStatus;
use HiEvents\Jobs\Event\SendMessagesJob;
use HiEvents\Jobs\Message\SendScheduledMessagesJob;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Services\Domain\Message\MessageDispatchService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Mockery as m;
use RuntimeException;
use Tests\TestCase;

class SendScheduledMessagesJobTest extends TestCase
{
    private MessageRepositoryInterface $messageRepository;
    private MessageDispatchService $messageDispatchService;
    private EventRepositoryInterface $eventRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->messageRepository = m::mock(MessageRepositoryInterface::class);
        $this->messageDispatchService = m::mock(MessageDispatchService::class);
        $this->eventRepository = m::mock(EventRepositoryInterface::class);
        $this->eventRepository->shouldReceive('findFirstWhere')->andReturnNull()->byDefault();
    }

    public function testPicksUpScheduledMessagesWithPastScheduledAt(): void
    {
        $message = m::mock(MessageDomainObject::class);
        $message->shouldReceive('getEventId')->andReturn(1);

        $this->messageRepository->shouldReceive('findWhere')
            ->once()
            ->withArgs(function ($where) {
                return $where['status'] === MessageStatus::SCHEDULED->name
                    && $where[0][0] === 'scheduled_at'
                    && $where[0][1] === '<=';
            })
            ->andReturn(new Collection([$message]));

        $this->messageDispatchService->shouldReceive('dispatchMessage')
            ->once()
            ->with($message);

        $job = new SendScheduledMessagesJob();
        $job->handle($this->messageRepository, $this->messageDispatchService, $this->eventRepository);
    }

    public function testDoesNotPickUpFutureScheduledMessages(): void
    {
        $this->messageRepository->shouldReceive('findWhere')
            ->once()
            ->andReturn(new Collection([]));

        $this->messageDispatchService->shouldNotReceive('dispatchMessage');

        $job = new SendScheduledMessagesJob();
        $job->handle($this->messageRepository, $this->messageDispatchService, $this->eventRepository);
    }

    public function testDoesNotPickUpCancelledMessages(): void
    {
        $this->messageRepository->shouldReceive('findWhere')
            ->once()
            ->withArgs(function ($where) {
                return $where['status'] === MessageStatus::SCHEDULED->name;
            })
            ->andReturn(new Collection([]));

        $this->messageDispatchService->shouldNotReceive('dispatchMessage');

        $job = new SendScheduledMessagesJob();
        $job->handle($this->messageRepository, $this->messageDispatchService, $this->eventRepository);
    }

    public function testContinuesProcessingWhenOneMessageFails(): void
    {
        $message1 = m::mock(MessageDomainObject::class);
        $message1->shouldReceive('getId')->andReturn(1);
        $message1->shouldReceive('getEventId')->andReturn(1);
        $message2 = m::mock(MessageDomainObject::class);
        $message2->shouldReceive('getId')->andReturn(2);
        $message2->shouldReceive('getEventId')->andReturn(1);

        $this->messageRepository->shouldReceive('findWhere')
            ->once()
            ->andReturn(new Collection([$message1, $message2]));

        $this->messageDispatchService->shouldReceive('dispatchMessage')
            ->once()
            ->with($message1)
            ->andThrow(new RuntimeException('Queue down'));

        $this->messageDispatchService->shouldReceive('dispatchMessage')
            ->once()
            ->with($message2);

        $job = new SendScheduledMessagesJob();
        $job->handle($this->messageRepository, $this->messageDispatchService, $this->eventRepository);
    }

    public function testCancelsMessagesOfAnArchivedEvent(): void
    {
        $message = m::mock(MessageDomainObject::class);
        $message->shouldReceive('getId')->andReturn(5);
        $message->shouldReceive('getEventId')->andReturn(9);

        $this->messageRepository->shouldReceive('findWhere')->once()->andReturn(new Collection([$message]));
        $this->eventRepository->shouldReceive('findFirstWhere')->with(['id' => 9])
            ->andReturn((new EventDomainObject)->setId(9)->setStatus('ARCHIVED'));
        $this->messageRepository->shouldReceive('updateWhere')->once()->with(
            ['status' => MessageStatus::CANCELLED->name],
            ['id' => 5, 'status' => MessageStatus::SCHEDULED->name],
        )->andReturn(1);
        $this->messageDispatchService->shouldNotReceive('dispatchMessage');

        (new SendScheduledMessagesJob())->handle($this->messageRepository, $this->messageDispatchService, $this->eventRepository);
    }
}

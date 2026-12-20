<?php

declare(strict_types=1);

namespace HiEvents\Jobs\Message;

use Carbon\Carbon;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\DomainObjects\Status\MessageStatus;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Services\Domain\Message\MessageDispatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendScheduledMessagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const DAYS_AFTER_END = 7;

    public function handle(
        MessageRepositoryInterface $messageRepository,
        MessageDispatchService     $messageDispatchService,
        EventRepositoryInterface   $eventRepository,
    ): void
    {
        $messages = $messageRepository->findWhere([
            'status' => MessageStatus::SCHEDULED->name,
            ['scheduled_at', '<=', Carbon::now()->toDateTimeString()],
        ]);

        foreach ($messages as $message) {
            /** @var EventDomainObject|null $event */
            $event = $eventRepository->findFirstWhere(['id' => $message->getEventId()]);
            if ($event !== null && self::isStale($event)) {
                $messageRepository->updateWhere(
                    attributes: ['status' => MessageStatus::CANCELLED->name],
                    where: ['id' => $message->getId(), 'status' => MessageStatus::SCHEDULED->name],
                );
                Log::info('Scheduled message cancelled: the event is no longer live or ended long ago', [
                    'message_id' => $message->getId(),
                ]);

                continue;
            }

            try {
                $messageDispatchService->dispatchMessage($message);
            } catch (Throwable $e) {
                Log::error('Failed to dispatch scheduled message', [
                    'message_id' => $message->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * A scheduled e-mail still leaves after the event (a thank-you note), but not for an archived or draft event,
     * nor more than a week after its end.
     */
    private static function isStale(EventDomainObject $event): bool
    {
        if ($event->getStatus() !== EventStatus::LIVE->name) {
            return true;
        }

        $end = $event->getEffectiveEndDate();

        return $end !== null && $end->copy()->addDays(self::DAYS_AFTER_END)->isPast();
    }
}

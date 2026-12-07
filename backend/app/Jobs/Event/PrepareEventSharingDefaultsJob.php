<?php

declare(strict_types=1);

namespace HiEvents\Jobs\Event;

use HiEvents\Services\Domain\Event\Sharing\EventSharingDefaultsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PrepareEventSharingDefaultsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public readonly int $eventId) {}

    public function handle(EventSharingDefaultsService $service): void
    {
        $service->prepare($this->eventId);
    }
}

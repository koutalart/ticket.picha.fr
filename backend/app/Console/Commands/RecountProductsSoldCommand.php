<?php

declare(strict_types=1);

namespace HiEvents\Console\Commands;

use HiEvents\Repository\Interfaces\EventStatisticRepositoryInterface;
use Illuminate\Console\Command;

class RecountProductsSoldCommand extends Command
{
    protected $signature = 'event-statistics:recount-products-sold {event_ids* : Event ids}';

    protected $description = 'Recount products sold from orders, without the cancellation protection lines';

    public function handle(EventStatisticRepositoryInterface $eventStatisticRepository): int
    {
        foreach ($this->argument('event_ids') as $eventId) {
            $total = $eventStatisticRepository->recountProductsSold((int) $eventId);
            $this->info(sprintf('Event %d: %d products sold.', (int) $eventId, $total));
        }

        return self::SUCCESS;
    }
}

<?php

namespace HiEvents\Repository\Interfaces;

use HiEvents\DomainObjects\EventStatisticDomainObject;

/**
 * @extends RepositoryInterface<EventStatisticDomainObject>
 */
interface EventStatisticRepositoryInterface extends RepositoryInterface
{
    public function recountProductsSold(int $eventId): int;
}

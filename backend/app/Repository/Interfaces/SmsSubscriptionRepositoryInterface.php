<?php

declare(strict_types=1);

namespace HiEvents\Repository\Interfaces;

use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionSearchDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @extends RepositoryInterface<SmsSubscriptionDomainObject>
 */
interface SmsSubscriptionRepositoryInterface extends RepositoryInterface
{
    /**
     * Every subscription of the organizer, newest first, each flagged when its number is on the STOP list (sms_opt_outs).
     */
    public function searchForOrganizer(int $organizerId, SmsSubscriptionSearchDTO $search): LengthAwarePaginator;
}

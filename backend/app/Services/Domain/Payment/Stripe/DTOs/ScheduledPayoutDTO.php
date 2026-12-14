<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Payment\Stripe\DTOs;

use HiEvents\DataTransferObjects\BaseDataObject;

class ScheduledPayoutDTO extends BaseDataObject
{
    public function __construct(
        public readonly string $date,
        public readonly float $amount,
    ) {}
}

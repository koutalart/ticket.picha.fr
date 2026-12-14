<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Payment\Stripe\DTOs;

use HiEvents\DataTransferObjects\BaseDataObject;

class UpcomingPayoutDTO extends BaseDataObject
{
    public function __construct(
        public readonly float $amount,
        public readonly ?string $arrival_date,
        public readonly string $status,
    ) {}
}

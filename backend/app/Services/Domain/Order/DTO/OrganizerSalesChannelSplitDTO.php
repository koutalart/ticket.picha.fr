<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Order\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class OrganizerSalesChannelSplitDTO extends BaseDataObject
{
    public function __construct(
        public readonly float $onlineSales,
        public readonly float $onsiteSales,
        public readonly int $onlineOrders,
        public readonly int $onsiteOrders,
    ) {}
}

<?php

declare(strict_types=1);

namespace HiEvents\Repository\DTO\Order;

use HiEvents\DataTransferObjects\BaseDataObject;

class OrderSalesChannelRowDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $orderId,
        public readonly float $totalGross,
        public readonly float $totalFee,
        public readonly float $totalRefunded,
        public readonly float $refundProtection,
        public readonly bool $hasStripePayment,
        public readonly string $paymentStatus,
    ) {}
}

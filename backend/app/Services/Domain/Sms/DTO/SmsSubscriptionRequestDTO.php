<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Sms\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class SmsSubscriptionRequestDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $organizerId,
        public readonly string $firstName,
        public readonly string $phone,
        public readonly ?string $source = null,
    ) {}
}

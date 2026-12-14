<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Organizer\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class GetOrganizerPayoutsSummaryDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $organizerId,
        public readonly int $accountId,
        public readonly ?string $currencyCode = null,
    ) {}
}

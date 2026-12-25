<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Moderation\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class ModerationDecisionDTO extends BaseDataObject
{
    public function __construct(
        public readonly bool $allowed,
        public readonly string $reason,
        public readonly bool $unavailable = false,
        public readonly ?string $text = null,
    ) {}
}

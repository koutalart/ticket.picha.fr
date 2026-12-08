<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Sms\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class SubscribeToSmsListDTO extends BaseDataObject
{
    public function __construct(
        public int $organizer_id,
        public string $first_name,
        public string $phone,
        public ?string $source = null,
        public ?string $website = null,
    ) {}
}

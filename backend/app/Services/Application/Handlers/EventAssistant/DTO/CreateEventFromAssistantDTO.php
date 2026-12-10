<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventAssistant\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class CreateEventFromAssistantDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $account_id,
        public readonly int $user_id,
        public readonly int $organizer_id,
        public readonly string $title,
        public readonly string $start_date,
        public readonly ?string $end_date,
        public readonly ?string $venue,
        public readonly ?string $description,
        public readonly float $price,
        public readonly ?int $online_quantity,
        public readonly ?int $box_office_quantity,
        public readonly ?string $category = null,
        /** @var array<int, array{title: string, price: float, quantity: ?int}> Several prices (presale, door, VIP), each its own ticket */
        public readonly array $tickets = [],
        /** Put the event on sale right away instead of keeping it as a draft */
        public readonly bool $publish = false,
    ) {}
}

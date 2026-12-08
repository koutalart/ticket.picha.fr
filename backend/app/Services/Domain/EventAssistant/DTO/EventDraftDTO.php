<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\EventAssistant\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

/**
 * What the assistant read on a poster. Dates are local to the organizer's timezone ("Y-m-d\TH:i").
 */
class EventDraftDTO extends BaseDataObject
{
    public function __construct(
        public readonly ?string $title = null,
        public readonly ?string $start_date = null,
        public readonly ?string $end_date = null,
        public readonly ?string $venue = null,
        public readonly ?string $description = null,
        public readonly ?float $price = null,
        public readonly ?string $category = null,
        public readonly ?int $quantity = null,
        /** Everything else written on the poster (artists, programme, organisers), used to research the description */
        public readonly ?string $facts = null,
        /** @var array<int, array{start_date: string, end_date: ?string, venue: ?string, tickets: array<int, array{title: string, price: float}>}> One entry per date of a tour poster, each with its own prices */
        public readonly array $occurrences = [],
        /** @var array<int, array{title: string, price: float}> Every price written on the poster (presale, door, VIP) */
        public readonly array $tickets = [],
    ) {}
}

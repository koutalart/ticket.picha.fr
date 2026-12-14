<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Event\CampaignReport\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class EventCampaignReportDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $eventId,
        public readonly string $eventTitle,
        public readonly string $fromLocal,
        public readonly string $toLocal,
        public readonly int $smsCampaigns,
        public readonly int $smsSent,
        public readonly int $smsDelivered,
        public readonly int $smsFailed,
        public readonly int $smsClickers,
        public readonly int $smsRegistrations,
        public readonly int $emailsSent,
        public readonly int $emailOpeners,
        public readonly int $emailRegistrations,
        public readonly int $registrations,
        public readonly int $questionsReceived,
        public readonly int $confirmationsSent,
        public readonly string $text,
    ) {}
}

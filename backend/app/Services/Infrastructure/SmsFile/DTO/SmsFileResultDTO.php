<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\SmsFile\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;
use HiEvents\DomainObjects\Enums\SmsFileState;

class SmsFileResultDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $id,
        public readonly SmsFileState $state,
        public readonly ?string $providerMessageId = null,
        public readonly ?string $ref = null,
        public readonly ?string $reason = null,
        public readonly bool $duplicate = false,
        public readonly ?int $organizerId = null,
        public readonly bool $heldByModeration = false,
        public readonly ?string $correctedText = null,
    ) {}

    /**
     * The same result, for an SMS the moderator corrected: the text that really left.
     */
    public function withCorrectedText(string $text): self
    {
        return new self(
            id: $this->id,
            state: $this->state,
            providerMessageId: $this->providerMessageId,
            ref: $this->ref,
            reason: $this->reason,
            duplicate: $this->duplicate,
            organizerId: $this->organizerId,
            heldByModeration: $this->heldByModeration,
            correctedText: $text,
        );
    }

    /**
     * An SMS the moderator refused: it never reached the queue (no queue id).
     */
    public static function heldByModeration(string $ref, string $reason): self
    {
        return new self(
            id: 0,
            state: SmsFileState::FAILED,
            ref: $ref,
            reason: mb_substr(__('Not sent, held by the moderator: :reason', ['reason' => $reason]), 0, 500),
            heldByModeration: true,
        );
    }

    public static function fromResponse(array $row): ?self
    {
        $state = SmsFileState::tryFrom((string) ($row['etat'] ?? ''));
        if (! is_numeric($row['id'] ?? null) || $state === null) {
            return null;
        }

        $providerId = $row['id_sms_picha'] ?? null;

        return new self(
            id: (int) $row['id'],
            state: $state,
            providerMessageId: is_scalar($providerId) && (string) $providerId !== '' ? (string) $providerId : null,
            ref: isset($row['ref']) && is_scalar($row['ref']) ? (string) $row['ref'] : null,
            reason: isset($row['raison']) && is_scalar($row['raison']) ? mb_substr((string) $row['raison'], 0, 500) : null,
            duplicate: (bool) ($row['doublon'] ?? false),
            organizerId: is_numeric($row['organisateur'] ?? null) ? (int) $row['organisateur'] : null,
        );
    }
}

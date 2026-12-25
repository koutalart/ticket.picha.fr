<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Moderation\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;
use HiEvents\DomainObjects\Enums\SmsModerationExemption;

/**
 * What the moderator needs to know about an SMS. shared: the same text, or the same template, goes to many people, so
 * one approval serves them all. template: the text with {prenom}, {lien} or {numero} in place of what changes for each
 * recipient; it is only used when the SMS really is an instance of it.
 */
class SmsModerationContextDTO extends BaseDataObject
{
    public const DEFAULT_SOURCE = 'billetterie-sms';

    public function __construct(
        public readonly string $source = self::DEFAULT_SOURCE,
        public readonly bool $shared = false,
        public readonly ?string $template = null,
        public readonly ?SmsModerationExemption $exemption = null,
        public readonly ?int $organizerId = null,
        public readonly ?string $context = null,
    ) {}
}

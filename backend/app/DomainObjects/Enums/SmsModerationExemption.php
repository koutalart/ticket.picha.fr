<?php

declare(strict_types=1);

namespace HiEvents\DomainObjects\Enums;

/**
 * The only SMS the moderator does not read (rule of Jo, 18/12/2026): tickets and verification codes. Fixed texts that
 * must leave even while the moderator is down.
 */
enum SmsModerationExemption: string
{
    use BaseEnum;

    case TICKET = 'TICKET';
    case VERIFICATION_CODE = 'VERIFICATION_CODE';
}

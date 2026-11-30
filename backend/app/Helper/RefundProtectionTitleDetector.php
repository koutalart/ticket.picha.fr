<?php

declare(strict_types=1);

namespace HiEvents\Helper;

use Illuminate\Support\Str;

final class RefundProtectionTitleDetector
{
    public static function isRefundProtectionTitle(?string $title): bool
    {
        if ($title === null || $title === '') {
            return false;
        }

        return Str::contains(Str::lower(Str::ascii($title)), 'serenite');
    }

    public static function resolve(?string $title, ?bool $isRefundProtection): ?bool
    {
        return self::isRefundProtectionTitle($title) ? true : $isRefundProtection;
    }
}

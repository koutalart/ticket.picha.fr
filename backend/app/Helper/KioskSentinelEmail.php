<?php

declare(strict_types=1);

namespace HiEvents\Helper;

final class KioskSentinelEmail
{
    public const DOMAIN = 'no-mail.picha.invalid';

    private const SMS_ONLY_PREFIX = 'sms.o';

    public static function isKioskSentinelEmail(?string $email): bool
    {
        if ($email === null || $email === '') {
            return true;
        }

        return str_ends_with(strtolower($email), '@'.self::DOMAIN);
    }

    public static function forBoxOfficeSale(int $saleId): string
    {
        return 'kiosk.s'.$saleId.'@'.self::DOMAIN;
    }

    /**
     * Online order completed with a phone number and no e-mail: the tickets go by SMS.
     */
    public static function forSmsOnlyOrder(int $orderId): string
    {
        return self::SMS_ONLY_PREFIX.$orderId.'@'.self::DOMAIN;
    }

    public static function isSmsOnlyOrderEmail(?string $email): bool
    {
        return $email !== null
            && str_starts_with(strtolower($email), self::SMS_ONLY_PREFIX)
            && str_ends_with(strtolower($email), '@'.self::DOMAIN);
    }
}

<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Sms\Reminder;

use Illuminate\Support\Carbon;

/**
 * No reminder reaches a phone between 21:30 and 7:00, local time of the event.
 */
class SmsReminderQuietHours
{
    private const QUIET_FROM_MINUTES = 21 * 60 + 30;

    private const QUIET_UNTIL_MINUTES = 7 * 60;

    private const EVENING_BEFORE_HOUR = 21;

    public static function isQuiet(Carbon $local): bool
    {
        $minutes = $local->hour * 60 + $local->minute;

        return $minutes >= self::QUIET_FROM_MINUTES || $minutes < self::QUIET_UNTIL_MINUTES;
    }

    /**
     * A sending time that falls in the night moves to 7:00 when that is still before the start, otherwise to 21:00 the
     * evening before. Both are in the timezone of $local.
     */
    public static function adjust(Carbon $local, Carbon $start): Carbon
    {
        if (! self::isQuiet($local)) {
            return $local;
        }

        $morning = $local->copy()->setTime(7, 0);
        if ($local->hour * 60 + $local->minute >= self::QUIET_FROM_MINUTES) {
            $morning->addDay();
        }

        if ($morning->lt($start)) {
            return $morning;
        }

        $evening = $start->copy()->setTime(self::EVENING_BEFORE_HOUR, 0);

        return $evening->lt($start) ? $evening : $evening->subDay();
    }
}

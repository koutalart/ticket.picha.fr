<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Payment\Stripe;

use Carbon\CarbonImmutable;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\ScheduledPayoutDTO;
use Stripe\StripeObject;

/**
 * Groups the money held by Stripe into the bank transfers its payout schedule will really make.
 */
class StripePayoutPlanner
{
    private const MAX_DAYS_AHEAD = 62;

    private const BANK_HOLIDAYS = ['01-01', '05-01', '12-25', '12-26'];

    /**
     * @param  array<string, int>  $pendingCentsByDay  net cents keyed by the day (Y-m-d) they become payable
     * @return ScheduledPayoutDTO[]
     */
    public function plan(int $availableCents, array $pendingCentsByDay, ?StripeObject $schedule, CarbonImmutable $firstDay): array
    {
        $centsByPayoutDay = [];
        $amounts = [[$firstDay->format('Y-m-d'), $availableCents]];
        foreach ($pendingCentsByDay as $day => $cents) {
            $amounts[] = [max((string) $day, $firstDay->format('Y-m-d')), $cents];
        }

        foreach ($amounts as [$day, $cents]) {
            if ($cents === 0) {
                continue;
            }

            $payoutDay = $this->payoutDay(CarbonImmutable::parse($day, 'UTC'), $schedule);
            if ($payoutDay === null) {
                return [];
            }
            $centsByPayoutDay[$payoutDay] = ($centsByPayoutDay[$payoutDay] ?? 0) + $cents;
        }

        ksort($centsByPayoutDay);

        $payouts = [];
        $carriedCents = 0;
        foreach ($centsByPayoutDay as $day => $cents) {
            $carriedCents += $cents;
            if ($carriedCents > 0) {
                $payouts[] = new ScheduledPayoutDTO(date: $day, amount: $carriedCents / 100);
                $carriedCents = 0;
            }
        }

        return $payouts;
    }

    private function payoutDay(CarbonImmutable $from, ?StripeObject $schedule): ?string
    {
        for ($offset = 0; $offset <= self::MAX_DAYS_AHEAD; $offset++) {
            $day = $from->addDays($offset);
            if ($this->isPayoutDay($day, $schedule)) {
                return $this->nextBankingDay($day)->format('Y-m-d');
            }
        }

        return null;
    }

    private function isPayoutDay(CarbonImmutable $day, ?StripeObject $schedule): bool
    {
        return match ($schedule->interval ?? null) {
            'daily' => true,
            'weekly' => in_array(
                strtolower($day->englishDayOfWeek),
                $this->anchors($schedule, 'weekly_payout_days', 'weekly_anchor'),
                true,
            ),
            'monthly' => collect($this->anchors($schedule, 'monthly_payout_days', 'monthly_anchor'))
                ->contains(static fn ($anchor) => min((int) $anchor, $day->daysInMonth) === $day->day),
            default => false,
        };
    }

    private function anchors(StripeObject $schedule, string $listField, string $singleField): array
    {
        if (! empty($schedule[$listField])) {
            return array_values((array) $schedule[$listField]);
        }

        return isset($schedule[$singleField]) ? [$schedule[$singleField]] : [];
    }

    private function nextBankingDay(CarbonImmutable $day): CarbonImmutable
    {
        while ($day->isWeekend() || in_array($day->format('m-d'), self::BANK_HOLIDAYS, true)) {
            $day = $day->addDay();
        }

        return $day;
    }
}

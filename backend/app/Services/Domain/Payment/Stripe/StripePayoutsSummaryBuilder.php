<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Payment\Stripe;

use Carbon\CarbonImmutable;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\ScheduledPayoutDTO;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\UpcomingPayoutDTO;
use Stripe\StripeObject;

/**
 * Turns what Stripe holds for a connected account into what the organizer will really receive:
 * balance (pending / available), past payouts, payouts on their way and the days the pending sales become payable.
 * Amounts from Stripe are in cents, net of the Stripe fees and of the PICHA part (application fee).
 */
class StripePayoutsSummaryBuilder
{
    private const PAYMENT_TYPES = ['charge', 'payment'];

    private const UPCOMING_PAYOUT_STATUSES = ['pending', 'in_transit'];

    public function __construct(
        private readonly StripePayoutPlanner $payoutPlanner,
    ) {}

    /**
     * @param  iterable<StripeObject>  $balanceTransactions
     * @param  iterable<StripeObject>  $payouts
     */
    public function build(
        string $currency,
        StripeObject $balance,
        iterable $balanceTransactions,
        iterable $payouts,
        ?StripeObject $payoutSchedule,
    ): StripePayoutsSummaryDTO {
        $currency = strtolower($currency);

        $grossCents = 0;
        $platformFeeCents = 0;
        $stripeFeeCents = 0;
        $paymentsCount = 0;
        $scheduleCents = [];

        foreach ($balanceTransactions as $transaction) {
            if (strtolower((string) $transaction->currency) !== $currency) {
                continue;
            }

            if (in_array($transaction->type, self::PAYMENT_TYPES, true)) {
                $applicationFee = $this->applicationFeeCents($transaction);
                $grossCents += (int) $transaction->amount;
                $platformFeeCents += $applicationFee;
                $stripeFeeCents += (int) $transaction->fee - $applicationFee;
                $paymentsCount++;
            }

            if ($transaction->status === 'pending' && $transaction->type !== 'payout') {
                $date = gmdate('Y-m-d', (int) $transaction->available_on);
                $scheduleCents[$date] = ($scheduleCents[$date] ?? 0) + (int) $transaction->net;
            }
        }

        ksort($scheduleCents);

        $paidOutCents = 0;
        $upcomingPayouts = [];
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $nextPayoutFrom = $today;

        foreach ($payouts as $payout) {
            if (strtolower((string) $payout->currency) !== $currency) {
                continue;
            }

            if (isset($payout->created) && (int) $payout->created >= $today->getTimestamp()) {
                $nextPayoutFrom = $today->addDay();
            }

            if ($payout->status === 'paid') {
                $paidOutCents += (int) $payout->amount;

                continue;
            }

            if (in_array($payout->status, self::UPCOMING_PAYOUT_STATUSES, true)) {
                $upcomingPayouts[] = new UpcomingPayoutDTO(
                    amount: $this->fromCents((int) $payout->amount),
                    arrival_date: isset($payout->arrival_date) ? gmdate('Y-m-d', (int) $payout->arrival_date) : null,
                    status: (string) $payout->status,
                );
            }
        }

        usort($upcomingPayouts, static fn (UpcomingPayoutDTO $a, UpcomingPayoutDTO $b) => strcmp((string) $a->arrival_date, (string) $b->arrival_date));

        $availableCents = $this->balanceCents($balance->available ?? [], $currency);

        return new StripePayoutsSummaryDTO(
            status: StripePayoutsSummaryDTO::STATUS_AVAILABLE,
            currency: strtoupper($currency),
            pending: $this->fromCents($this->balanceCents($balance->pending ?? [], $currency)),
            available: $this->fromCents($availableCents),
            paid_out: $this->fromCents($paidOutCents),
            gross_sales: $this->fromCents($grossCents),
            platform_fees: $this->fromCents($platformFeeCents),
            stripe_fees: $this->fromCents($stripeFeeCents),
            payments_count: $paymentsCount,
            schedule: array_values(array_map(
                fn (string $date, int $cents) => new ScheduledPayoutDTO(date: $date, amount: $this->fromCents($cents)),
                array_keys($scheduleCents),
                $scheduleCents,
            )),
            upcoming_payouts: $upcomingPayouts,
            planned_payouts: $this->payoutPlanner->plan($availableCents, $scheduleCents, $payoutSchedule, $nextPayoutFrom),
            payout_interval: $payoutSchedule->interval ?? null,
            payout_delay_days: isset($payoutSchedule->delay_days) ? (int) $payoutSchedule->delay_days : null,
            payout_weekly_anchor: $payoutSchedule->weekly_anchor ?? null,
            payout_monthly_anchor: isset($payoutSchedule->monthly_anchor) ? (int) $payoutSchedule->monthly_anchor : null,
        );
    }

    private function applicationFeeCents(StripeObject $transaction): int
    {
        $cents = 0;

        foreach ($transaction->fee_details ?? [] as $feeDetail) {
            if ($feeDetail->type === 'application_fee') {
                $cents += (int) $feeDetail->amount;
            }
        }

        return $cents;
    }

    private function balanceCents(iterable $funds, string $currency): int
    {
        $cents = 0;

        foreach ($funds as $fund) {
            if (strtolower((string) $fund->currency) === $currency) {
                $cents += (int) $fund->amount;
            }
        }

        return $cents;
    }

    private function fromCents(int $cents): float
    {
        return $cents / 100;
    }
}

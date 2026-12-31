<?php

namespace Tests\Unit\Services\Domain\Payment\Stripe;

use HiEvents\Services\Domain\Payment\Stripe\DTOs\ScheduledPayoutDTO;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use HiEvents\Services\Domain\Payment\Stripe\StripePayoutPlanner;
use HiEvents\Services\Domain\Payment\Stripe\StripePayoutsSummaryBuilder;
use Illuminate\Support\Carbon;
use Stripe\Balance;
use Stripe\BalanceTransaction;
use Stripe\Payout;
use Stripe\StripeObject;
use Tests\TestCase;

class StripePayoutsSummaryBuilderTest extends TestCase
{
    /**
     * Net amount in cents (and number of payments) becoming payable each day, account acct_1UkHMmROBsKvppIj on 14/12/2026.
     */
    private const ORGANIZER_NINE_SCHEDULE = [
        '2026-12-16' => [17071, 4],
        '2026-12-17' => [99388, 22],
        '2026-12-18' => [214384, 47],
        '2026-12-19' => [197379, 43],
        '2026-12-20' => [22922, 10],
        '2026-12-21' => [6866, 5],
    ];

    private StripePayoutsSummaryBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new StripePayoutsSummaryBuilder(new StripePayoutPlanner);
    }

    public function test_reproduces_the_organizer_nine_account(): void
    {
        $summary = $this->builder->build(
            currency: 'EUR',
            balance: $this->balance(pending: 558010, available: 0),
            balanceTransactions: $this->organizerNineTransactions(),
            payouts: [],
            payoutSchedule: StripeObject::constructFrom(['interval' => 'daily', 'delay_days' => 7]),
        );

        $this->assertSame(StripePayoutsSummaryDTO::STATUS_AVAILABLE, $summary->status);
        $this->assertSame('EUR', $summary->currency);
        $this->assertSame(131, $summary->payments_count);
        $this->assertSame(6020.24, $summary->gross_sales);
        $this->assertSame(315.24, $summary->platform_fees);
        $this->assertSame(124.9, $summary->stripe_fees);
        $this->assertSame(5580.1, $summary->pending);
        $this->assertSame(0.0, $summary->available);
        $this->assertSame(0.0, $summary->paid_out);
        $this->assertSame([], $summary->upcoming_payouts);
        $this->assertSame('daily', $summary->payout_interval);
        $this->assertSame(7, $summary->payout_delay_days);

        $this->assertSame([
            ['date' => '2026-12-16', 'amount' => 170.71],
            ['date' => '2026-12-17', 'amount' => 993.88],
            ['date' => '2026-12-18', 'amount' => 2143.84],
            ['date' => '2026-12-19', 'amount' => 1973.79],
            ['date' => '2026-12-20', 'amount' => 229.22],
            ['date' => '2026-12-21', 'amount' => 68.66],
        ], array_map(static fn (ScheduledPayoutDTO $day) => ['date' => $day->date, 'amount' => $day->amount], $summary->schedule));

        $scheduledTotal = array_sum(array_map(static fn (ScheduledPayoutDTO $day) => (int) round($day->amount * 100), $summary->schedule));
        $this->assertSame(558010, $scheduledTotal);
    }

    public function test_payouts_are_split_between_paid_and_on_their_way(): void
    {
        $summary = $this->builder->build(
            currency: 'eur',
            balance: $this->balance(pending: 0, available: 12000),
            balanceTransactions: [
                $this->transaction(type: 'payout', amount: -50000, fee: 0, applicationFee: 0, status: 'available', availableOn: '2026-12-01'),
            ],
            payouts: [
                Payout::constructFrom(['id' => 'po_1', 'amount' => 50000, 'currency' => 'eur', 'status' => 'paid', 'arrival_date' => strtotime('2026-12-01 00:00:00 UTC')]),
                Payout::constructFrom(['id' => 'po_2', 'amount' => 30000, 'currency' => 'eur', 'status' => 'in_transit', 'arrival_date' => strtotime('2026-12-16 00:00:00 UTC')]),
                Payout::constructFrom(['id' => 'po_3', 'amount' => 10000, 'currency' => 'eur', 'status' => 'pending', 'arrival_date' => strtotime('2026-12-15 00:00:00 UTC')]),
                Payout::constructFrom(['id' => 'po_4', 'amount' => 5000, 'currency' => 'eur', 'status' => 'failed', 'arrival_date' => strtotime('2026-12-10 00:00:00 UTC')]),
                Payout::constructFrom(['id' => 'po_5', 'amount' => 7000, 'currency' => 'usd', 'status' => 'paid', 'arrival_date' => strtotime('2026-12-02 00:00:00 UTC')]),
            ],
            payoutSchedule: null,
        );

        $this->assertSame(500.0, $summary->paid_out);
        $this->assertSame(120.0, $summary->available);
        $this->assertSame([], $summary->schedule);
        $this->assertCount(2, $summary->upcoming_payouts);
        $this->assertSame('2026-12-15', $summary->upcoming_payouts[0]->arrival_date);
        $this->assertSame(100.0, $summary->upcoming_payouts[0]->amount);
        $this->assertSame('pending', $summary->upcoming_payouts[0]->status);
        $this->assertSame('2026-12-16', $summary->upcoming_payouts[1]->arrival_date);
        $this->assertSame('in_transit', $summary->upcoming_payouts[1]->status);
        $this->assertNull($summary->payout_interval);
        $this->assertNull($summary->payout_delay_days);
    }

    public function test_plans_the_real_transfers_of_a_twice_a_month_account(): void
    {
        Carbon::setTestNow('2026-12-31 16:00:00');

        $summary = $this->buildTwiceAMonth([]);

        $this->assertSame([
            ['date' => '2027-01-04', 'amount' => 450.25],
            ['date' => '2027-01-15', 'amount' => 310.5],
        ], $this->planned($summary));
    }

    public function test_money_left_after_todays_payout_waits_for_the_next_one(): void
    {
        Carbon::setTestNow('2027-01-01 10:00:00');

        $summary = $this->buildTwiceAMonth([
            Payout::constructFrom(['id' => 'po_1', 'amount' => 1000, 'currency' => 'eur', 'status' => 'in_transit', 'created' => strtotime('2027-01-01 02:00:00 UTC'), 'arrival_date' => strtotime('2027-01-04 00:00:00 UTC')]),
        ]);

        $this->assertSame([['date' => '2027-01-15', 'amount' => 760.75]], $this->planned($summary));
    }

    public function test_daily_payouts_group_the_weekend_on_monday(): void
    {
        Carbon::setTestNow('2026-12-14 09:00:00');

        $summary = $this->builder->build(
            currency: 'EUR',
            balance: $this->balance(pending: 558010, available: 0),
            balanceTransactions: $this->organizerNineTransactions(),
            payouts: [],
            payoutSchedule: StripeObject::constructFrom(['interval' => 'daily', 'delay_days' => 7]),
        );

        $this->assertSame([
            ['date' => '2026-12-16', 'amount' => 170.71],
            ['date' => '2026-12-17', 'amount' => 993.88],
            ['date' => '2026-12-18', 'amount' => 2143.84],
            ['date' => '2026-12-21', 'amount' => 2271.67],
        ], $this->planned($summary));
    }

    public function test_weekly_end_of_month_and_manual_schedules(): void
    {
        Carbon::setTestNow('2027-02-02 09:00:00');
        $planner = new StripePayoutPlanner;
        $plan = fn (array $schedule, int $available = 1000, array $pending = []) => array_map(
            static fn (ScheduledPayoutDTO $payout) => [$payout->date, $payout->amount],
            $planner->plan($available, $pending, StripeObject::constructFrom($schedule), Carbon::now('UTC')->toImmutable()->startOfDay()),
        );

        $this->assertSame([['2027-02-05', 10.0]], $plan(['interval' => 'weekly', 'weekly_anchor' => 'friday']));
        $this->assertSame([['2027-02-04', 10.0]], $plan(['interval' => 'weekly', 'weekly_payout_days' => ['monday', 'thursday']]));
        $this->assertSame([['2027-03-01', 10.0]], $plan(['interval' => 'monthly', 'monthly_anchor' => 31]));
        $this->assertSame([], $plan(['interval' => 'manual']));
        $this->assertSame([['2027-02-12', 5.0]], $plan(['interval' => 'weekly', 'weekly_anchor' => 'friday'], -1000, ['2027-02-09' => 1500]));
    }

    public function test_other_currencies_and_refunds_are_handled(): void
    {
        $summary = $this->builder->build(
            currency: 'EUR',
            balance: $this->balance(pending: 3900, available: 0),
            balanceTransactions: [
                $this->transaction(type: 'charge', amount: 5000, fee: 400, applicationFee: 250, status: 'pending', availableOn: '2026-12-20'),
                $this->transaction(type: 'refund', amount: -700, fee: 0, applicationFee: 0, status: 'pending', availableOn: '2026-12-20'),
                $this->transaction(type: 'charge', amount: 9900, fee: 300, applicationFee: 0, status: 'pending', availableOn: '2026-12-20', currency: 'usd'),
            ],
            payouts: [],
            payoutSchedule: StripeObject::constructFrom(['interval' => 'weekly', 'delay_days' => 7, 'weekly_anchor' => 'friday']),
        );

        $this->assertSame(1, $summary->payments_count);
        $this->assertSame(50.0, $summary->gross_sales);
        $this->assertSame(2.5, $summary->platform_fees);
        $this->assertSame(1.5, $summary->stripe_fees);
        $this->assertCount(1, $summary->schedule);
        $this->assertSame(39.0, $summary->schedule[0]->amount);
        $this->assertSame('friday', $summary->payout_weekly_anchor);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buildTwiceAMonth(array $payouts): StripePayoutsSummaryDTO
    {
        $pending = [
            '2027-01-01' => 5000, '2027-01-02' => 10000, '2027-01-05' => 20000, '2027-01-07' => 1050,
        ];

        return $this->builder->build(
            currency: 'EUR',
            balance: $this->balance(pending: array_sum($pending), available: 40025),
            balanceTransactions: array_map(
                fn (string $day, int $cents) => $this->transaction(type: 'charge', amount: $cents, fee: 0, applicationFee: 0, status: 'pending', availableOn: $day),
                array_keys($pending),
                $pending,
            ),
            payouts: $payouts,
            payoutSchedule: StripeObject::constructFrom(['interval' => 'monthly', 'delay_days' => 7, 'monthly_payout_days' => [1, 15]]),
        );
    }

    private function planned(StripePayoutsSummaryDTO $summary): array
    {
        return array_map(static fn (ScheduledPayoutDTO $payout) => ['date' => $payout->date, 'amount' => $payout->amount], $summary->planned_payouts);
    }

    /**
     * 131 payments: 6 020,24 € paid, 315,24 € PICHA part (application fee), 124,90 € Stripe fees.
     *
     * @return BalanceTransaction[]
     */
    private function organizerNineTransactions(): array
    {
        $transactions = [];
        $index = 0;

        foreach (self::ORGANIZER_NINE_SCHEDULE as $date => [$netCents, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $applicationFee = 240 + ($index === 0 ? 84 : 0);
                $stripeFee = 95 + ($index === 0 ? 45 : 0);
                $net = intdiv($netCents, $count) + ($i === 0 ? $netCents % $count : 0);

                $transactions[] = $this->transaction(
                    type: $index % 2 === 0 ? 'charge' : 'payment',
                    amount: $net + $applicationFee + $stripeFee,
                    fee: $applicationFee + $stripeFee,
                    applicationFee: $applicationFee,
                    status: 'pending',
                    availableOn: $date,
                );
                $index++;
            }
        }

        return $transactions;
    }

    private function transaction(
        string $type,
        int $amount,
        int $fee,
        int $applicationFee,
        string $status,
        string $availableOn,
        string $currency = 'eur',
    ): BalanceTransaction {
        $feeDetails = [];
        if ($applicationFee > 0) {
            $feeDetails[] = ['amount' => $applicationFee, 'currency' => $currency, 'type' => 'application_fee'];
        }
        if ($fee - $applicationFee > 0) {
            $feeDetails[] = ['amount' => $fee - $applicationFee, 'currency' => $currency, 'type' => 'stripe_fee'];
        }

        return BalanceTransaction::constructFrom([
            'id' => 'txn_'.uniqid(),
            'type' => $type,
            'amount' => $amount,
            'fee' => $fee,
            'net' => $amount - $fee,
            'currency' => $currency,
            'status' => $status,
            'available_on' => strtotime($availableOn.' 00:00:00 UTC'),
            'fee_details' => $feeDetails,
        ]);
    }

    private function balance(int $pending, int $available): Balance
    {
        return Balance::constructFrom([
            'pending' => [['amount' => $pending, 'currency' => 'eur'], ['amount' => 999, 'currency' => 'usd']],
            'available' => [['amount' => $available, 'currency' => 'eur']],
        ]);
    }
}

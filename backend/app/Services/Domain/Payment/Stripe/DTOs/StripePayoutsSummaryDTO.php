<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Payment\Stripe\DTOs;

use HiEvents\DataTransferObjects\BaseDataObject;
use Spatie\LaravelData\Attributes\DataCollectionOf;

class StripePayoutsSummaryDTO extends BaseDataObject
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_NOT_CONNECTED = 'not_connected';

    public const STATUS_UNAVAILABLE = 'unavailable';

    /**
     * @param  ScheduledPayoutDTO[]  $schedule
     * @param  UpcomingPayoutDTO[]  $upcoming_payouts
     * @param  ScheduledPayoutDTO[]  $planned_payouts
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $currency = null,
        public readonly float $pending = 0,
        public readonly float $available = 0,
        public readonly float $paid_out = 0,
        public readonly float $gross_sales = 0,
        public readonly float $platform_fees = 0,
        public readonly float $stripe_fees = 0,
        public readonly int $payments_count = 0,
        #[DataCollectionOf(ScheduledPayoutDTO::class)]
        public readonly array $schedule = [],
        #[DataCollectionOf(UpcomingPayoutDTO::class)]
        public readonly array $upcoming_payouts = [],
        #[DataCollectionOf(ScheduledPayoutDTO::class)]
        public readonly array $planned_payouts = [],
        public readonly ?string $payout_interval = null,
        public readonly ?int $payout_delay_days = null,
        public readonly ?string $payout_weekly_anchor = null,
        public readonly ?int $payout_monthly_anchor = null,
    ) {}

    public static function notConnected(): self
    {
        return new self(status: self::STATUS_NOT_CONNECTED);
    }

    public static function unavailable(): self
    {
        return new self(status: self::STATUS_UNAVAILABLE);
    }
}

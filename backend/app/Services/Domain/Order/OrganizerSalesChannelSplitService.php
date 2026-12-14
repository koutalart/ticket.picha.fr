<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Order;

use HiEvents\DomainObjects\Status\OrderPaymentStatus;
use HiEvents\Repository\DTO\Order\OrderSalesChannelRowDTO;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Services\Domain\Order\DTO\OrganizerSalesChannelSplitDTO;
use Illuminate\Support\Collection;

/**
 * PICHA: splits the organizer sales (sales_total_organizer) in two.
 * - Online: paid through Stripe, Stripe pays it out to the organizer.
 * - On-site: paid without Stripe (cash, card at the door), the organizer already holds the money.
 *
 * The organizer part of an order is computed as in the sales_total_organizer backfill and
 * OrderOrganizerShareService: total paid minus the PICHA service fees, the cancellation protection and the refunds.
 */
class OrganizerSalesChannelSplitService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
    ) {}

    public function getForEvent(int $eventId): OrganizerSalesChannelSplitDTO
    {
        return $this->split($this->orderRepository->findSalesChannelRowsForEvent($eventId));
    }

    public function getForOrganizer(int $organizerId, int $accountId, string $currencyCode): OrganizerSalesChannelSplitDTO
    {
        return $this->split($this->orderRepository->findSalesChannelRowsForOrganizer($organizerId, $accountId, $currencyCode));
    }

    /**
     * @param  Collection<int, OrderSalesChannelRowDTO>  $rows
     */
    public function split(Collection $rows): OrganizerSalesChannelSplitDTO
    {
        $onlineCents = 0;
        $onsiteCents = 0;
        $onlineOrders = 0;
        $onsiteOrders = 0;

        foreach ($rows as $row) {
            if ($row->hasStripePayment) {
                $onlineCents += $this->organizerCents($row);
                $onlineOrders++;

                continue;
            }

            if ($row->paymentStatus === OrderPaymentStatus::PAYMENT_RECEIVED->name) {
                $onsiteCents += $this->organizerCents($row);
                $onsiteOrders++;
            }
        }

        return new OrganizerSalesChannelSplitDTO(
            onlineSales: $onlineCents / 100,
            onsiteSales: $onsiteCents / 100,
            onlineOrders: $onlineOrders,
            onsiteOrders: $onsiteOrders,
        );
    }

    private function organizerCents(OrderSalesChannelRowDTO $row): int
    {
        return max(0, $this->toCents($row->totalGross)
            - $this->toCents($row->totalFee)
            - $this->toCents($row->refundProtection)
            - $this->toCents($row->totalRefunded));
    }

    private function toCents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}

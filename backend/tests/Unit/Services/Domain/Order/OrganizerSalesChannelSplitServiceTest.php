<?php

namespace Tests\Unit\Services\Domain\Order;

use HiEvents\DomainObjects\Status\OrderPaymentStatus;
use HiEvents\Repository\DTO\Order\OrderSalesChannelRowDTO;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Services\Domain\Order\OrganizerSalesChannelSplitService;
use Illuminate\Support\Collection;
use Mockery as m;
use Tests\TestCase;

class OrganizerSalesChannelSplitServiceTest extends TestCase
{
    private OrderRepositoryInterface $orderRepository;

    private OrganizerSalesChannelSplitService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orderRepository = m::mock(OrderRepositoryInterface::class);
        $this->service = new OrganizerSalesChannelSplitService($this->orderRepository);
    }

    public function test_reproduces_the_organizer_nine_split(): void
    {
        $rows = $this->organizerNineRows();

        $this->orderRepository->shouldReceive('findSalesChannelRowsForOrganizer')
            ->once()
            ->with(9, 6, 'EUR')
            ->andReturn($rows);

        $split = $this->service->getForOrganizer(9, 6, 'EUR');

        $this->assertSame(5705.0, $split->onlineSales);
        $this->assertSame(2190.0, $split->onsiteSales);
        $this->assertSame(131, $split->onlineOrders);
        $this->assertSame(37, $split->onsiteOrders);
        $this->assertSame(7895.0, round($split->onlineSales + $split->onsiteSales, 2));
    }

    public function test_online_orders_are_counted_on_paid_amount_minus_picha_part(): void
    {
        $online = $this->organizerNineRows()->filter(fn (OrderSalesChannelRowDTO $row) => $row->hasStripePayment);

        $gross = round($online->sum(fn (OrderSalesChannelRowDTO $row) => $row->totalGross), 2);
        $pichaPart = round($online->sum(fn (OrderSalesChannelRowDTO $row) => $row->totalFee + $row->refundProtection), 2);

        $this->assertSame(6020.24, $gross);
        $this->assertSame(315.24, $pichaPart);
        $this->assertSame(5705.0, $this->service->split($online)->onlineSales);
    }

    public function test_refunds_come_off_and_never_go_below_zero(): void
    {
        $split = $this->service->split(collect([
            $this->row(1, gross: 52.5, fee: 2.5, protection: 0.0, refunded: 20.0, stripe: true),
            $this->row(2, gross: 52.5, fee: 2.5, protection: 0.0, refunded: 52.5, stripe: true),
            $this->row(3, gross: 30.0, fee: 0.0, protection: 0.0, refunded: 10.0, stripe: false),
        ]));

        $this->assertSame(30.0, $split->onlineSales);
        $this->assertSame(20.0, $split->onsiteSales);
    }

    public function test_free_orders_are_neither_online_nor_onsite(): void
    {
        $split = $this->service->split(collect([
            $this->row(1, gross: 0.0, fee: 0.0, protection: 0.0, refunded: 0.0, stripe: false, status: OrderPaymentStatus::NO_PAYMENT_REQUIRED->name),
        ]));

        $this->assertSame(0.0, $split->onlineSales);
        $this->assertSame(0.0, $split->onsiteSales);
        $this->assertSame(0, $split->onsiteOrders);
    }

    public function test_amounts_are_added_in_cents(): void
    {
        $rows = collect(array_map(
            fn (int $id) => $this->row($id, gross: 0.1, fee: 0.0, protection: 0.0, refunded: 0.0, stripe: false),
            range(1, 3),
        ));

        $this->assertSame(0.3, $this->service->split($rows)->onsiteSales);
    }

    /**
     * Organizer 9 on 14/12/2026: 131 Stripe payments (6 020,24 € paid, 315,24 € PICHA part)
     * and 37 orders of event 20 paid on site (2 190 €).
     *
     * @return Collection<int, OrderSalesChannelRowDTO>
     */
    private function organizerNineRows(): Collection
    {
        $rows = [];

        for ($id = 1; $id <= 130; $id++) {
            $rows[] = $this->row($id, gross: 46.0, fee: 2.4, protection: 0.0, refunded: 0.0, stripe: true);
        }
        $rows[] = $this->row(131, gross: 40.24, fee: 2.24, protection: 1.0, refunded: 0.0, stripe: true);

        for ($id = 132; $id <= 167; $id++) {
            $rows[] = $this->row($id, gross: 60.0, fee: 0.0, protection: 0.0, refunded: 0.0, stripe: false);
        }
        $rows[] = $this->row(168, gross: 30.0, fee: 0.0, protection: 0.0, refunded: 0.0, stripe: false);

        return collect($rows);
    }

    private function row(
        int $id,
        float $gross,
        float $fee,
        float $protection,
        float $refunded,
        bool $stripe,
        string $status = 'PAYMENT_RECEIVED',
    ): OrderSalesChannelRowDTO {
        return new OrderSalesChannelRowDTO(
            orderId: $id,
            totalGross: $gross,
            totalFee: $fee,
            totalRefunded: $refunded,
            refundProtection: $protection,
            hasStripePayment: $stripe,
            paymentStatus: $status,
        );
    }
}

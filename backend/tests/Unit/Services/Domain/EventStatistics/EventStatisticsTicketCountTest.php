<?php

namespace Tests\Unit\Services\Domain\EventStatistics;

use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\EventDailyStatisticDomainObject;
use HiEvents\DomainObjects\EventStatisticDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\Repository\Interfaces\EventDailyStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\EventStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Repository\Interfaces\PromoCodeRepositoryInterface;
use HiEvents\Services\Domain\EventStatistics\EventStatisticsIncrementService;
use HiEvents\Services\Domain\EventStatistics\ProductsSoldCounter;
use HiEvents\Services\Domain\Order\DTO\OrderOrganizerShareDTO;
use HiEvents\Services\Domain\Order\OrderOrganizerShareService;
use HiEvents\Services\Infrastructure\Utlitiy\Retry\Retrier;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Mockery;
use Psr\Log\NullLogger;
use Tests\TestCase;

class EventStatisticsTicketCountTest extends TestCase
{
    private array $createdAggregate = [];

    private array $createdDaily = [];

    private function makeItem(int $productId, string $type, int $quantity, float $total): OrderItemDomainObject
    {
        return (new OrderItemDomainObject)
            ->setProductId($productId)
            ->setProductType($type)
            ->setQuantity($quantity)
            ->setTotalBeforeAdditions($total);
    }

    private function runIncrement(Collection $items, float $organizerSales): void
    {
        $order = (new OrderDomainObject)
            ->setId(4648)
            ->setEventId(31)
            ->setCreatedAt('2026-12-01 10:00:00')
            ->setTotalGross(20.49)
            ->setTotalBeforeAdditions(20.49)
            ->setTotalTax(0)
            ->setTotalFee(0)
            ->setOrderItems($items);

        $orderRepository = Mockery::mock(OrderRepositoryInterface::class);
        $orderRepository->shouldReceive('loadRelation')->andReturnSelf();
        $orderRepository->shouldReceive('findById')->andReturn($order);

        $eventStatistics = Mockery::mock(EventStatisticRepositoryInterface::class);
        $eventStatistics->shouldReceive('findFirstWhere')->andReturnNull();
        $eventStatistics->shouldReceive('create')->andReturnUsing(function (array $attributes) {
            $this->createdAggregate = $attributes;

            return new EventStatisticDomainObject;
        });

        $dailyStatistics = Mockery::mock(EventDailyStatisticRepositoryInterface::class);
        $dailyStatistics->shouldReceive('findFirstWhere')->andReturnNull();
        $dailyStatistics->shouldReceive('create')->andReturnUsing(function (array $attributes) {
            $this->createdDaily = $attributes;

            return new EventDailyStatisticDomainObject;
        });

        $productRepository = Mockery::mock(ProductRepositoryInterface::class);
        $productRepository->shouldReceive('increment');
        $productRepository->shouldReceive('findWhereIn')->andReturn(new Collection([
            (new ProductDomainObject)->setId(101)->setIsRefundProtection(false),
            (new ProductDomainObject)->setId(102)->setIsRefundProtection(true),
            (new ProductDomainObject)->setId(103)->setIsRefundProtection(false),
        ]));

        $databaseManager = Mockery::mock(DatabaseManager::class);
        $databaseManager->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());

        $retrier = Mockery::mock(Retrier::class);
        $retrier->shouldReceive('retry')->andReturnUsing(fn ($callableAction) => $callableAction(1));

        $shareService = Mockery::mock(OrderOrganizerShareService::class);
        $shareService->shouldReceive('getShare')->andReturn(new OrderOrganizerShareDTO(
            totalGross: 20.49,
            serviceFees: 0.0,
            refundProtection: 0.49,
            organizerSales: $organizerSales,
            refundableToBuyer: $organizerSales,
        ));

        (new EventStatisticsIncrementService(
            Mockery::mock(PromoCodeRepositoryInterface::class),
            $productRepository,
            $eventStatistics,
            $dailyStatistics,
            $databaseManager,
            $orderRepository,
            new NullLogger,
            $retrier,
            $shareService,
            new ProductsSoldCounter($productRepository),
        ))->incrementForOrder($order);
    }

    public function test_refund_protection_line_is_not_counted_as_ticket(): void
    {
        $this->runIncrement(new Collection([
            $this->makeItem(101, ProductType::TICKET->name, 1, 20.00),
            $this->makeItem(102, ProductType::GENERAL->name, 1, 0.49),
        ]), 20.00);

        $this->assertSame(1, $this->createdAggregate['attendees_registered']);
        $this->assertSame(1, $this->createdDaily['attendees_registered']);
        $this->assertSame(1, $this->createdAggregate['products_sold']);
        $this->assertSame(1, $this->createdDaily['products_sold']);
        $this->assertSame(20.00, $this->createdAggregate['sales_total_organizer']);
    }

    public function test_every_ticket_quantity_is_counted(): void
    {
        $this->runIncrement(new Collection([
            $this->makeItem(101, ProductType::TICKET->name, 3, 60.00),
            $this->makeItem(103, ProductType::TICKET->name, 2, 30.00),
            $this->makeItem(102, ProductType::GENERAL->name, 1, 0.49),
        ]), 90.00);

        $this->assertSame(5, $this->createdAggregate['attendees_registered']);
        $this->assertSame(5, $this->createdDaily['attendees_registered']);
        $this->assertSame(5, $this->createdAggregate['products_sold']);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Order;

use HiEvents\DomainObjects\AccountConfigurationDomainObject;
use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Services\Application\Handlers\Order\DTO\ProductOrderDetailsDTO;
use HiEvents\Services\Domain\Order\OrderItemProcessingService;
use HiEvents\Services\Domain\Order\OrderPlatformFeePassThroughService;
use HiEvents\Services\Domain\Product\DTO\OrderProductPriceDTO;
use HiEvents\Services\Domain\Product\DTO\PriceDTO;
use HiEvents\Services\Domain\Product\ProductPriceService;
use HiEvents\Services\Domain\Tax\DTO\TaxCalculationResponse;
use HiEvents\Services\Domain\Tax\TaxAndFeeCalculationService;
use Illuminate\Support\Collection;
use Mockery as m;
use Tests\TestCase;

class PlatformFeePerPlaceTest extends TestCase
{
    private const EVENT_ID = 33;

    private const TICKET_ID = 5;

    public function test_order_charges_the_rounded_fee_of_one_place_times_the_quantity(): void
    {
        $platformFeeService = m::mock(OrderPlatformFeePassThroughService::class);
        $platformFeeService->shouldReceive('calculatePlatformFee')
            ->andReturnUsing(fn ($account, $settings, float $total, int $quantity) => round($total * 0.0663, 2));

        $ticket = (new ProductDomainObject)
            ->setId(self::TICKET_ID)
            ->setEventId(self::EVENT_ID)
            ->setTitle('Entrée')
            ->setType('PAID')
            ->setProductType('TICKET')
            ->setIsRequired(false)
            ->setProductPrices(new Collection([
                (new ProductPriceDomainObject)->setId(50)->setProductId(self::TICKET_ID)->setPrice(15.00),
            ]));

        $productRepository = m::mock(ProductRepositoryInterface::class);
        $productRepository->shouldReceive('loadRelation')->andReturnSelf();
        $productRepository->shouldReceive('findFirstWhere')->andReturn($ticket);

        $taxService = m::mock(TaxAndFeeCalculationService::class);
        $taxService->shouldReceive('calculateTaxAndFeesForProduct')
            ->andReturn(new TaxCalculationResponse(feeTotal: 0.0, taxTotal: 0.0, rollUp: []));

        $priceService = m::mock(ProductPriceService::class);
        $priceService->shouldReceive('getPrice')->andReturn(new PriceDTO(15.00));

        $addedItem = null;
        $orderRepository = m::mock(OrderRepositoryInterface::class);
        $orderRepository->shouldReceive('addOrderItem')
            ->andReturnUsing(function (array $data) use (&$addedItem) {
                $addedItem = $data;

                return new OrderItemDomainObject;
            });

        $configuration = m::mock(AccountConfigurationDomainObject::class);
        $account = m::mock(AccountDomainObject::class);
        $account->shouldReceive('getConfiguration')->andReturn($configuration);
        $accountRepository = m::mock(AccountRepositoryInterface::class);
        $accountRepository->shouldReceive('loadRelation')->andReturnSelf();
        $accountRepository->shouldReceive('findByEventId')->andReturn($account);

        $event = m::mock(EventDomainObject::class);
        $event->shouldReceive('getEventSettings')->andReturn(new EventSettingDomainObject);
        $eventRepository = m::mock(EventRepositoryInterface::class);
        $eventRepository->shouldReceive('loadRelation')->andReturnSelf();
        $eventRepository->shouldReceive('findById')->andReturn($event);

        (new OrderItemProcessingService(
            $orderRepository,
            $productRepository,
            $taxService,
            $priceService,
            $platformFeeService,
            $accountRepository,
            $eventRepository,
        ))->process(
            order: (new OrderDomainObject)->setId(1),
            productsOrderDetails: new Collection([
                new ProductOrderDetailsDTO(self::TICKET_ID, new Collection([new OrderProductPriceDTO(3, 50)])),
            ]),
            event: (new EventDomainObject)->setId(self::EVENT_ID)->setCurrency('EUR'),
            promoCode: null,
        );

        self::assertEqualsWithDelta(2.97, $addedItem['total_service_fee'], 0.001);
        self::assertEqualsWithDelta(47.97, $addedItem['total_gross'], 0.001);
    }
}

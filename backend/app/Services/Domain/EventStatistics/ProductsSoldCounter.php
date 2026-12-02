<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\EventStatistics;

use HiEvents\DomainObjects\Generated\ProductDomainObjectAbstract;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use Illuminate\Support\Collection;

class ProductsSoldCounter
{
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
    ) {}

    /**
     * @param  Collection<int, OrderItemDomainObject>|null  $orderItems
     */
    public function count(?Collection $orderItems): int
    {
        if ($orderItems === null || $orderItems->isEmpty()) {
            return 0;
        }

        $refundProtectionIds = $this->getRefundProtectionProductIds($orderItems);

        return (int) $orderItems
            ->reject(static fn (OrderItemDomainObject $item) => in_array($item->getProductId(), $refundProtectionIds, true))
            ->sum(static fn (OrderItemDomainObject $item) => $item->getQuantity());
    }

    /**
     * @param  Collection<int, OrderItemDomainObject>  $orderItems
     * @return int[]
     */
    private function getRefundProtectionProductIds(Collection $orderItems): array
    {
        $productIds = $orderItems
            ->map(static fn (OrderItemDomainObject $item) => $item->getProductId())
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($productIds === []) {
            return [];
        }

        return collect($this->productRepository->findWhereIn(ProductDomainObjectAbstract::ID, $productIds))
            ->filter(static fn (ProductDomainObject $product) => $product->getIsRefundProtection() === true)
            ->map(static fn (ProductDomainObject $product) => $product->getId())
            ->values()
            ->all();
    }
}

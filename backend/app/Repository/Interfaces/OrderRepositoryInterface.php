<?php

declare(strict_types=1);

namespace HiEvents\Repository\Interfaces;

use Carbon\CarbonInterface;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\Http\DTO\QueryParamsDTO;
use HiEvents\Repository\DTO\Order\OrderSalesChannelRowDTO;
use HiEvents\Repository\DTO\RecentTicketPurchaseDTO;
use HiEvents\Services\Application\Handlers\BoxOffice\DTO\BoxOfficeOrderFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * @extends RepositoryInterface<OrderDomainObject>
 */
interface OrderRepositoryInterface extends RepositoryInterface
{
    public function findByEventId(int $eventId, QueryParamsDTO $params): LengthAwarePaginator;

    public function findByOrganizerId(int $organizerId, int $accountId, QueryParamsDTO $params): LengthAwarePaginator;

    public function getOrderItems(int $orderId);

    public function getAttendees(int $orderId);

    public function addOrderItem(array $data): OrderItemDomainObject;

    public function findByShortId(string $orderShortId): ?OrderDomainObject;

    public function findOrdersAssociatedWithProducts(int $eventId, array $productIds, array $orderStatuses): Collection;

    public function countOrdersAssociatedWithProducts(int $eventId, array $productIds, array $orderStatuses): int;

    public function countActivePromoCodeUsage(int $promoCodeId): int;

    /**
     * Whether another paid order or open reservation of the event, not fully refunded, belongs to this buyer e-mail or phone (E.164).
     */
    public function hasConfirmedOrderForContact(int $eventId, int $excludedOrderId, ?string $email, ?string $phone): bool;

    public function getAllOrdersForAdmin(
        ?string $search = null,
        int $perPage = 20,
        ?string $sortBy = 'created_at',
        ?string $sortDirection = 'desc'
    ): LengthAwarePaginator;

    public function hasCompletedPaidOrderForAccount(int $accountId): bool;

    /**
     * Latest completed online orders containing tickets, newest first, anonymous (quantity and date only).
     *
     * @return Collection<int, RecentTicketPurchaseDTO>
     */
    public function findRecentOnlineTicketPurchases(int $eventId, CarbonInterface $since, int $limit): Collection;

    /**
     * Completed, awaiting-offline-payment and cancelled orders of one event,
     * online and box office alike, as flat rows for the kiosk.
     */
    public function paginateForBoxOffice(int $eventId, BoxOfficeOrderFilterDTO $filter): LengthAwarePaginator;

    public function findForBoxOffice(int $eventId, string $orderPublicId): ?object;

    /**
     * Orders counted in sales_total_organizer, one row each, with what is needed to tell online from on-site sales.
     *
     * @return Collection<int, OrderSalesChannelRowDTO>
     */
    public function findSalesChannelRowsForEvent(int $eventId): Collection;

    /**
     * @return Collection<int, OrderSalesChannelRowDTO>
     */
    public function findSalesChannelRowsForOrganizer(int $organizerId, int $accountId, string $currencyCode): Collection;
}

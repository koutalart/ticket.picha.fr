<?php

declare(strict_types=1);

namespace HiEvents\Repository\Eloquent;

use Carbon\CarbonInterface;
use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\DomainObjects\Generated\OrderDomainObjectAbstract;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\Status\OrderPaymentStatus;
use HiEvents\DomainObjects\Status\OrderRefundStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Helper\SmsPhoneNormalizer;
use HiEvents\Http\DTO\QueryParamsDTO;
use HiEvents\Models\Order;
use HiEvents\Models\OrderItem;
use HiEvents\Repository\DTO\Order\OrderSalesChannelRowDTO;
use HiEvents\Repository\DTO\RecentTicketPurchaseDTO;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Services\Application\Handlers\BoxOffice\DTO\BoxOfficeOrderFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\AccountDomainObject;

/**
 * @extends BaseRepository<OrderDomainObject>
 */
class OrderRepository extends BaseRepository implements OrderRepositoryInterface
{
    public function findByEventId(int $eventId, QueryParamsDTO $params): LengthAwarePaginator
    {
        $where = [
            [OrderDomainObjectAbstract::EVENT_ID, '=', $eventId],
            [OrderDomainObjectAbstract::STATUS, '!=', OrderStatus::RESERVED->name],
            [OrderDomainObjectAbstract::STATUS, '!=', OrderStatus::ABANDONED->name],
        ];

        if ($params->query) {
            $where[] = static function (Builder $builder) use ($params) {
                $builder
                    ->where(
                        DB::raw(
                            sprintf(
                                "(%s||' '||%s)",
                                OrderDomainObjectAbstract::FIRST_NAME,
                                OrderDomainObjectAbstract::LAST_NAME
                            )
                        ), 'ilike', '%' . $params->query . '%')
                    ->orWhere(OrderDomainObjectAbstract::LAST_NAME, 'ilike', '%' . $params->query . '%')
                    ->orWhere(OrderDomainObjectAbstract::PUBLIC_ID, 'ilike', '%' . $params->query . '%')
                    ->orWhere(OrderDomainObjectAbstract::EMAIL, 'ilike', '%' . $params->query . '%');
            };
        }

        if (!empty($params->filter_fields)) {
            $this->applyFilterFields($params, OrderDomainObject::getAllowedFilterFields());
        }

        $this->model = $this->model->orderBy(
            column: $this->validateSortColumn($params->sort_by, OrderDomainObject::class),
            direction: $this->validateSortDirection($params->sort_direction, OrderDomainObject::class),
        );

        return $this->paginateWhere(
            where: $where,
            limit: $params->per_page,
            page: $params->page,
        );
    }

    public function findByOrganizerId(int $organizerId, int $accountId, QueryParamsDTO $params): LengthAwarePaginator
    {
        $where = [
            ['orders.status', '!=', OrderStatus::RESERVED->name],
            ['orders.status', '!=', OrderStatus::ABANDONED->name],
        ];

        if ($params->query) {
            $where[] = static function (Builder $builder) use ($params) {
                $builder
                    ->where(
                        DB::raw(
                            sprintf(
                                "(%s||' '||%s)",
                                OrderDomainObjectAbstract::FIRST_NAME,
                                OrderDomainObjectAbstract::LAST_NAME
                            )
                        ), 'ilike', '%' . $params->query . '%')
                    ->orWhere(OrderDomainObjectAbstract::LAST_NAME, 'ilike', '%' . $params->query . '%')
                    ->orWhere(OrderDomainObjectAbstract::PUBLIC_ID, 'ilike', '%' . $params->query . '%')
                    ->orWhere(OrderDomainObjectAbstract::EMAIL, 'ilike', '%' . $params->query . '%');
            };
        }

        if (!empty($params->filter_fields)) {
            $this->applyFilterFields($params, OrderDomainObject::getAllowedFilterFields());
        }

        $this->model = $this->model
            ->select('orders.*')
            ->join('events', 'orders.event_id', '=', 'events.id')
            ->where('events.organizer_id', $organizerId)
            ->where('events.account_id', $accountId);

        $sortBy = $this->validateSortColumn($params->sort_by, OrderDomainObject::class);
        $this->model = $this->model->orderBy(
            column: 'orders.' . $sortBy,
            direction: $this->validateSortDirection($params->sort_direction, OrderDomainObject::class),
        );

        return $this->paginateWhere(
            where: $where,
            limit: $params->per_page,
            page: $params->page,
        );
    }

    public function getOrderItems(int $orderId)
    {
        return $this->handleResults(
            $this->model->find($orderId)->orderItems,
            OrderItemDomainObject::class
        );
    }

    public function getAttendees(int $orderId)
    {
        return $this->handleResults(
            $this->model->find($orderId)->attendees,
            AttendeeDomainObject::class
        );
    }

    public function addOrderItem(array $data): OrderItemDomainObject
    {
        $orderItem = $this->initModel(OrderItem::class)->create($data);

        return $this->handleSingleResult($orderItem, OrderItemDomainObject::class);
    }

    /**
     * @param string $orderShortId
     * @return OrderDomainObject|null
     */
    public function findByShortId(string $orderShortId): ?OrderDomainObject
    {
        return $this->findFirstByField('short_id', $orderShortId);
    }

    public function getDomainObject(): string
    {
        return OrderDomainObject::class;
    }

    protected function getModel(): string
    {
        return Order::class;
    }

    public function findOrdersAssociatedWithProducts(int $eventId, array $productIds, array $orderStatuses): Collection
    {
        return $this->handleResults(
            $this->model
                ->whereHas('order_items', static function (Builder $query) use ($productIds) {
                    $query->whereIn('product_id', $productIds);
                })
                ->whereIn('status', $orderStatuses)
                ->where('event_id', $eventId)
                ->get()
        );
    }

    public function countOrdersAssociatedWithProducts(int $eventId, array $productIds, array $orderStatuses): int
    {
        $count = $this->model
            ->whereHas('order_items', static function (Builder $query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            })
            ->whereIn('status', $orderStatuses)
            ->where('event_id', $eventId)
            ->count();

        $this->resetModel();

        return $count;
    }

    public function countActivePromoCodeUsage(int $promoCodeId): int
    {
        $count = $this->model
            ->where('promo_code_id', $promoCodeId)
            ->where(static function (Builder $query) {
                $query->whereIn('status', [
                    OrderStatus::COMPLETED->name,
                    OrderStatus::AWAITING_OFFLINE_PAYMENT->name,
                ])->orWhere(static function (Builder $reserved) {
                    $reserved->where('status', OrderStatus::RESERVED->name)
                        ->where('reserved_until', '>', now());
                });
            })
            ->count();

        $this->resetModel();

        return $count;
    }

    public function hasConfirmedOrderForContact(int $eventId, int $excludedOrderId, ?string $email, ?string $phone): bool
    {
        if ($email === null && $phone === null) {
            return false;
        }

        $phoneSuffix = $phone !== null ? SmsPhoneNormalizer::matchingSuffix($phone) : null;

        return Order::query()
            ->where('orders.event_id', $eventId)
            ->where('orders.id', '!=', $excludedOrderId)
            ->whereIn('orders.status', [
                OrderStatus::COMPLETED->name,
                OrderStatus::AWAITING_OFFLINE_PAYMENT->name,
            ])
            ->where(static function (Builder $query) {
                $query->whereNull('orders.refund_status')
                    ->orWhere('orders.refund_status', '!=', OrderRefundStatus::REFUNDED->name);
            })
            ->where(static function (Builder $query) use ($email, $phone, $phoneSuffix) {
                if ($email !== null) {
                    $query->orWhereRaw('lower(orders.email) = ?', [mb_strtolower($email)]);
                }

                if ($phone !== null) {
                    $query->orWhereIn('orders.phone', SmsPhoneNormalizer::equivalents($phone));
                }

                if ($phoneSuffix !== null) {
                    $query
                        ->orWhereExists(static fn (QueryBuilder $answers) => $answers
                            ->from('question_answers')
                            ->join('questions', 'questions.id', '=', 'question_answers.question_id')
                            ->whereColumn('question_answers.order_id', 'orders.id')
                            ->whereNull('question_answers.attendee_id')
                            ->whereNull('question_answers.deleted_at')
                            ->where('questions.type', QuestionTypeEnum::PHONE->name)
                            ->whereRaw("right(regexp_replace(question_answers.answer::text, '\\D', '', 'g'), 9) = ?", [$phoneSuffix]))
                        ->orWhereExists(static fn (QueryBuilder $sales) => $sales
                            ->from('box_office_sales')
                            ->whereColumn('box_office_sales.order_id', 'orders.id')
                            ->whereRaw("right(regexp_replace(box_office_sales.phone, '\\D', '', 'g'), 9) = ?", [$phoneSuffix]));
                }
            })
            ->exists();
    }

    public function getAllOrdersForAdmin(
        ?string $search = null,
        int $perPage = 20,
        ?string $sortBy = 'created_at',
        ?string $sortDirection = 'desc'
    ): LengthAwarePaginator {
        $this->model = $this->model
            ->select('orders.*')
            ->join('events', 'orders.event_id', '=', 'events.id')
            ->join('accounts', 'events.account_id', '=', 'accounts.id');

        if ($search) {
            $this->model = $this->model->where(function ($q) use ($search) {
                $q->where(OrderDomainObjectAbstract::EMAIL, 'ilike', '%' . $search . '%')
                    ->orWhere(OrderDomainObjectAbstract::FIRST_NAME, 'ilike', '%' . $search . '%')
                    ->orWhere(OrderDomainObjectAbstract::LAST_NAME, 'ilike', '%' . $search . '%')
                    ->orWhere(OrderDomainObjectAbstract::PUBLIC_ID, 'ilike', '%' . $search . '%')
                    ->orWhere(OrderDomainObjectAbstract::SHORT_ID, 'ilike', '%' . $search . '%');
            });
        }

        $this->model = $this->model->where('orders.status', '!=', OrderStatus::RESERVED->name)
            ->where('orders.status', '!=', OrderStatus::ABANDONED->name);

        $allowedSortColumns = ['created_at', 'total_gross', 'email', 'first_name', 'last_name'];
        $sortColumn = in_array($sortBy, $allowedSortColumns, true) ? $sortBy : 'created_at';
        $sortDir = in_array(strtolower($sortDirection), ['asc', 'desc']) ? $sortDirection : 'desc';

        $this->model = $this->model->orderBy('orders.' . $sortColumn, $sortDir);

        $this->loadRelation(new Relationship(EventDomainObject::class, nested: [
            new Relationship(AccountDomainObject::class, name: 'account')
        ], name: 'event'));

        return $this->paginate($perPage);
    }

    public function findRecentOnlineTicketPurchases(int $eventId, CarbonInterface $since, int $limit): Collection
    {
        return Order::query()
            ->toBase()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('box_office_sales', 'box_office_sales.order_id', '=', 'orders.id')
            ->where('orders.event_id', $eventId)
            ->where('orders.status', OrderStatus::COMPLETED->name)
            ->where('orders.is_manually_created', false)
            ->where('orders.created_at', '>=', $since)
            ->whereNull('box_office_sales.id')
            ->whereNull('order_items.deleted_at')
            ->where('order_items.product_type', ProductType::TICKET->name)
            ->where('products.is_refund_protection', false)
            ->groupBy('orders.id', 'orders.created_at')
            ->havingRaw('SUM(order_items.quantity) > 0')
            ->orderByDesc('orders.created_at')
            ->limit($limit)
            ->get(['orders.created_at', DB::raw('SUM(order_items.quantity) as quantity')])
            ->map(static fn(object $row) => new RecentTicketPurchaseDTO(
                quantity: (int)$row->quantity,
                purchasedAt: (string)$row->created_at,
            ))
            ->values();
    }

    public function hasCompletedPaidOrderForAccount(int $accountId): bool
    {
        $exists = $this->model
            ->join('events', 'orders.event_id', '=', 'events.id')
            ->join('stripe_payments', 'orders.id', '=', 'stripe_payments.order_id')
            ->where('events.account_id', $accountId)
            ->where('orders.payment_status', OrderPaymentStatus::PAYMENT_RECEIVED->name)
            ->whereNotNull('stripe_payments.payment_intent_id')
            ->exists();

        $this->resetModel();

        return $exists;
    }

    public function paginateForBoxOffice(int $eventId, BoxOfficeOrderFilterDTO $filter): LengthAwarePaginator
    {
        $query = $this->boxOfficeOrdersQuery($eventId);

        if ($filter->channel === BoxOfficeOrderFilterDTO::CHANNEL_BOX_OFFICE) {
            $query->whereNotNull('box_office_sales.id');
        } elseif ($filter->channel === BoxOfficeOrderFilterDTO::CHANNEL_ONLINE) {
            $query->whereNull('box_office_sales.id')->where('orders.is_manually_created', false);
        } elseif ($filter->channel === BoxOfficeOrderFilterDTO::CHANNEL_MANUAL) {
            $query->whereNull('box_office_sales.id')->where('orders.is_manually_created', true);
        }

        if ($filter->agent_user_id !== null) {
            $query->where('box_office_sales.agent_user_id', $filter->agent_user_id);
        }

        if ($filter->cancelled) {
            $query->where('orders.status', OrderStatus::CANCELLED->name);
        }

        if ($filter->not_checked_in) {
            $query->where('orders.status', '!=', OrderStatus::CANCELLED->name)
                ->whereExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('attendees as pending_attendees')
                        ->whereColumn('pending_attendees.order_id', 'orders.id')
                        ->whereNull('pending_attendees.deleted_at')
                        ->where('pending_attendees.status', '!=', 'CANCELLED')
                        ->whereNotExists(function ($checkIns) {
                            $checkIns->selectRaw('1')
                                ->from('attendee_check_ins')
                                ->whereColumn('attendee_check_ins.attendee_id', 'pending_attendees.id')
                                ->whereNull('attendee_check_ins.deleted_at');
                        });
                });
        }

        $search = trim((string) $filter->query);
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($nested) use ($like) {
                $nested
                    ->where('orders.first_name', 'ilike', $like)
                    ->orWhere('orders.last_name', 'ilike', $like)
                    ->orWhereRaw("(COALESCE(orders.first_name, '') || ' ' || COALESCE(orders.last_name, '')) ilike ?", [$like])
                    ->orWhere('orders.email', 'ilike', $like)
                    ->orWhere('orders.public_id', 'ilike', $like)
                    ->orWhere('box_office_sales.phone', 'ilike', $like)
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->selectRaw('1')
                            ->from('attendees as search_attendees')
                            ->whereColumn('search_attendees.order_id', 'orders.id')
                            ->whereNull('search_attendees.deleted_at')
                            ->where(function ($names) use ($like) {
                                $names
                                    ->where('search_attendees.first_name', 'ilike', $like)
                                    ->orWhere('search_attendees.last_name', 'ilike', $like)
                                    ->orWhereRaw("(COALESCE(search_attendees.first_name, '') || ' ' || COALESCE(search_attendees.last_name, '')) ilike ?", [$like])
                                    ->orWhere('search_attendees.email', 'ilike', $like)
                                    ->orWhere('search_attendees.public_id', 'ilike', $like);
                            });
                    });
            });
        }

        return $query
            ->orderByDesc('orders.id')
            ->paginate(
                perPage: $filter->per_page,
                columns: ['*'],
                pageName: 'page',
                page: max(1, $filter->page),
            );
    }

    public function findForBoxOffice(int $eventId, string $orderPublicId): ?object
    {
        return $this->boxOfficeOrdersQuery($eventId)
            ->where('orders.public_id', $orderPublicId)
            ->first();
    }

    private function boxOfficeOrdersQuery(int $eventId): \Illuminate\Database\Query\Builder
    {
        return Order::query()
            ->where('orders.event_id', $eventId)
            ->whereIn('orders.status', [
                OrderStatus::COMPLETED->name,
                OrderStatus::AWAITING_OFFLINE_PAYMENT->name,
                OrderStatus::CANCELLED->name,
            ])
            ->leftJoin('box_office_sales', function ($join) {
                $join->on('box_office_sales.order_id', '=', 'orders.id')
                    ->where('box_office_sales.status', 'COMPLETED');
            })
            ->leftJoin('users as agents', 'agents.id', '=', 'box_office_sales.agent_user_id')
            ->select([
                'orders.public_id',
                'orders.created_at',
                'orders.first_name',
                'orders.last_name',
                'orders.email',
                'orders.total_gross',
                'orders.currency',
                'orders.status',
                'orders.payment_status',
                'orders.is_manually_created',
                'box_office_sales.id as box_office_sale_id',
                'box_office_sales.phone',
                'box_office_sales.payment_method',
                'agents.first_name as agent_first_name',
                'agents.last_name as agent_last_name',
            ])
            ->selectRaw('(select count(*) from attendees where attendees.order_id = orders.id and attendees.deleted_at is null) as ticket_count')
            ->selectRaw('(select count(distinct attendee_check_ins.attendee_id) from attendee_check_ins where attendee_check_ins.order_id = orders.id and attendee_check_ins.deleted_at is null) as checked_in_count')
            ->toBase();
    }

    public function findSalesChannelRowsForEvent(int $eventId): Collection
    {
        return $this->findSalesChannelRows(
            'o.event_id = :eventId',
            ['eventId' => $eventId],
        );
    }

    public function findSalesChannelRowsForOrganizer(int $organizerId, int $accountId, string $currencyCode): Collection
    {
        return $this->findSalesChannelRows(
            'e.organizer_id = :organizerId AND e.account_id = :accountId AND e.currency = :currencyCode',
            [
                'organizerId' => $organizerId,
                'accountId' => $accountId,
                'currencyCode' => $currencyCode,
            ],
        );
    }

    /**
     * Same orders as the sales_total_organizer backfill: paid or free, COMPLETED or CANCELLED after being paid.
     *
     * @return Collection<int, OrderSalesChannelRowDTO>
     */
    private function findSalesChannelRows(string $scope, array $bindings): Collection
    {
        $rows = $this->db->select(<<<SQL
            SELECT
                o.id,
                o.total_gross,
                o.total_fee,
                o.total_refunded,
                o.payment_status,
                COALESCE(protection.total, 0) AS refund_protection,
                EXISTS (
                    SELECT 1 FROM stripe_payments sp
                    WHERE sp.order_id = o.id
                      AND sp.deleted_at IS NULL
                ) AS has_stripe_payment
            FROM orders o
            INNER JOIN events e ON e.id = o.event_id
            LEFT JOIN (
                SELECT oi.order_id, SUM(oi.total_before_additions + COALESCE(oi.total_tax, 0)) AS total
                FROM order_items oi
                INNER JOIN products p ON p.id = oi.product_id
                WHERE p.is_refund_protection = true
                  AND oi.deleted_at IS NULL
                GROUP BY oi.order_id
            ) protection ON protection.order_id = o.id
            WHERE $scope
              AND o.deleted_at IS NULL
              AND o.status IN ('COMPLETED', 'CANCELLED')
              AND o.payment_status IN ('PAYMENT_RECEIVED', 'NO_PAYMENT_REQUIRED')
        SQL, $bindings);

        return collect($rows)->map(static fn(object $row) => new OrderSalesChannelRowDTO(
            orderId: (int)$row->id,
            totalGross: (float)$row->total_gross,
            totalFee: (float)$row->total_fee,
            totalRefunded: (float)$row->total_refunded,
            refundProtection: (float)$row->refund_protection,
            hasStripePayment: (bool)$row->has_stripe_payment,
            paymentStatus: (string)$row->payment_status,
        ));
    }
}

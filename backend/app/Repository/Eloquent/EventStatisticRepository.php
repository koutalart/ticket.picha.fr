<?php

namespace HiEvents\Repository\Eloquent;

use HiEvents\DomainObjects\EventStatisticDomainObject;
use HiEvents\Models\EventStatistic;
use HiEvents\Repository\Interfaces\EventStatisticRepositoryInterface;

/**
 * @extends BaseRepository<EventStatisticDomainObject>
 */
class EventStatisticRepository extends BaseRepository implements EventStatisticRepositoryInterface
{
    protected function getModel(): string
    {
        return EventStatistic::class;
    }

    public function getDomainObject(): string
    {
        return EventStatisticDomainObject::class;
    }

    public function recountProductsSold(int $eventId): int
    {
        $soldItems = <<<'SQL'
            SELECT o.created_at::date AS date, COALESCE(SUM(oi.quantity), 0) AS quantity
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.id AND oi.deleted_at IS NULL
            JOIN products p ON p.id = oi.product_id
            WHERE o.event_id = :eventId
              AND o.status IN ('COMPLETED', 'AWAITING_OFFLINE_PAYMENT')
              AND o.deleted_at IS NULL
              AND p.is_refund_protection = false
            GROUP BY o.created_at::date
        SQL;

        return $this->db->transaction(function () use ($eventId, $soldItems): int {
            $this->db->update(<<<SQL
                UPDATE event_daily_statistics eds
                SET products_sold = COALESCE(sold.quantity, 0), version = eds.version + 1, updated_at = NOW()
                FROM event_daily_statistics target
                LEFT JOIN ($soldItems) sold ON sold.date = target.date
                WHERE eds.id = target.id
                  AND target.event_id = :eventId
                  AND target.deleted_at IS NULL
            SQL, ['eventId' => $eventId]);

            $this->db->update(<<<SQL
                UPDATE event_statistics
                SET products_sold = (SELECT COALESCE(SUM(quantity), 0) FROM ($soldItems) sold),
                    version = version + 1,
                    updated_at = NOW()
                WHERE event_id = :eventId
                  AND deleted_at IS NULL
            SQL, ['eventId' => $eventId]);

            return (int) $this->db->selectOne(
                'SELECT COALESCE(SUM(products_sold), 0) AS total FROM event_statistics WHERE event_id = :eventId AND deleted_at IS NULL',
                ['eventId' => $eventId],
            )->total;
        });
    }
}

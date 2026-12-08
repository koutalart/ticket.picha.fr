<?php

declare(strict_types=1);

namespace HiEvents\Repository\Eloquent;

use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\Models\SmsSubscription;
use HiEvents\Repository\Interfaces\SmsSubscriptionRepositoryInterface;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionSearchDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @extends BaseRepository<SmsSubscriptionDomainObject>
 */
class SmsSubscriptionRepository extends BaseRepository implements SmsSubscriptionRepositoryInterface
{
    private const OPTED_OUT_SQL = 'EXISTS (
        SELECT 1 FROM sms_opt_outs oo
        WHERE oo.organizer_id = sms_subscriptions.organizer_id
          AND oo.phone = sms_subscriptions.phone
    ) AS opted_out';

    protected function getModel(): string
    {
        return SmsSubscription::class;
    }

    public function getDomainObject(): string
    {
        return SmsSubscriptionDomainObject::class;
    }

    public function searchForOrganizer(int $organizerId, SmsSubscriptionSearchDTO $search): LengthAwarePaginator
    {
        $query = SmsSubscription::query()
            ->select('sms_subscriptions.*')
            ->selectRaw(self::OPTED_OUT_SQL)
            ->where('sms_subscriptions.organizer_id', $organizerId);

        $term = trim((string) $search->query);
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $digits = preg_replace('/\D+/', '', $term) ?? '';

            $query->where(function ($inner) use ($like, $digits) {
                $inner->where('sms_subscriptions.first_name', 'ilike', $like)
                    ->orWhere('sms_subscriptions.source', 'ilike', $like)
                    ->orWhere('sms_subscriptions.phone', 'ilike', $like);

                if (strlen($digits) >= 4) {
                    $inner->orWhere('sms_subscriptions.phone', 'like', '%'.$digits.'%');
                }
            });
        }

        $results = $query
            ->orderByDesc('sms_subscriptions.consented_at')
            ->orderByDesc('sms_subscriptions.id')
            ->paginate(perPage: $search->perPage, page: $search->page);

        return $this->handleResults($results);
    }
}

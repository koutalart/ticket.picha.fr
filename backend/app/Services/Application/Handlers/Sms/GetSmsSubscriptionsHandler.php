<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Sms;

use HiEvents\DomainObjects\Generated\OrganizerDomainObjectAbstract;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsSubscriptionRepositoryInterface;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionSearchDTO;
use HiEvents\Services\Domain\Sms\SmsSubscriptionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class GetSmsSubscriptionsHandler
{
    public function __construct(
        private readonly SmsSubscriptionRepositoryInterface $subscriptionRepository,
        private readonly SmsSubscriptionService $subscriptionService,
        private readonly OrganizerRepositoryInterface $organizerRepository,
    ) {}

    public function handle(int $organizerId, SmsSubscriptionSearchDTO $search): LengthAwarePaginator
    {
        return $this->subscriptionRepository->searchForOrganizer($organizerId, $search);
    }

    public function activeCount(int $organizerId): int
    {
        return $this->subscriptionService->activeRecipients($organizerId)->count();
    }

    /**
     * Active subscribers only (the people who can receive an SMS), UTF-8 with BOM and « ; » for Excel.
     */
    public function exportCsv(int $organizerId): string
    {
        /** @var OrganizerDomainObject|null $organizer */
        $organizer = $this->organizerRepository->findFirstWhere([OrganizerDomainObjectAbstract::ID => $organizerId]);
        $timezone = $organizer?->getTimezone() ?: 'UTC';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [__('First name'), __('Phone'), __('Source'), __('Consent date')], ';');

        foreach ($this->subscriptionService->activeRecipients($organizerId) as $subscription) {
            /** @var SmsSubscriptionDomainObject $subscription */
            fputcsv($handle, [
                $subscription->getFirstName(),
                $subscription->getPhone(),
                $subscription->getSource() ?? '',
                Carbon::parse($subscription->getConsentedAt())->setTimezone($timezone)->format('Y-m-d H:i'),
            ], ';');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}

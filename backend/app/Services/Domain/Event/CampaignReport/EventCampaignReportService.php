<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Event\CampaignReport;

use HiEvents\DomainObjects\Enums\SmsCampaignType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\Generated\EventDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\QrLinkDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\SmsCampaignDomainObjectAbstract;
use HiEvents\DomainObjects\OrganizerTeamContactDomainObject;
use HiEvents\DomainObjects\QrLinkDomainObject;
use HiEvents\DomainObjects\SmsCampaignDomainObject;
use HiEvents\Exceptions\EventCampaignReportException;
use HiEvents\Repository\Interfaces\EventDailyReportRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\QrLinkRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCampaignRepositoryInterface;
use HiEvents\Services\Domain\Event\CampaignReport\DTO\EventCampaignReportDTO;
use HiEvents\Services\Domain\Event\DailyReport\EventDailyReportService;
use HiEvents\Services\Domain\Sms\DTO\SmsCampaignStatsDTO;
use HiEvents\Services\Domain\Sms\Team\OrganizerTeamContactService;
use HiEvents\Services\Domain\Sms\Team\PlatformSupervisorService;
use Illuminate\Support\Carbon;

/**
 * End of campaign report of an event: SMS and e-mails sent, people who opened their link, registrations, and the
 * questions the assistant received over the period. E-mail campaigns are QR campaigns with one link per recipient.
 */
class EventCampaignReportService
{
    public function __construct(
        private readonly EventRepositoryInterface $eventRepository,
        private readonly SmsCampaignRepositoryInterface $smsCampaignRepository,
        private readonly QrLinkRepositoryInterface $qrLinkRepository,
        private readonly EventDailyReportRepositoryInterface $reportRepository,
        private readonly OrganizerTeamContactService $teamContactService,
        private readonly PlatformSupervisorService $supervisorService,
    ) {}

    /**
     * @param  int[]  $emailCampaignIds
     *
     * @throws EventCampaignReportException
     */
    public function build(
        int $eventId,
        Carbon $from,
        Carbon $to,
        array $emailCampaignIds = [],
        string $timezone = EventDailyReportService::DEFAULT_TIMEZONE,
    ): EventCampaignReportDTO {
        if ($to->lessThanOrEqualTo($from)) {
            throw new EventCampaignReportException(__('The end of the period must be after its start'));
        }

        /** @var EventDomainObject|null $event */
        $event = $this->eventRepository->findFirstWhere([EventDomainObjectAbstract::ID => $eventId]);
        if ($event === null) {
            throw new EventCampaignReportException(__('Event not found'));
        }

        $sms = $this->smsTotals($eventId);
        $email = $this->emailTotals($emailCampaignIds, (int) $event->getOrganizerId(), $from);

        $fromUtc = $from->copy()->utc()->toDateTimeString();
        $toUtc = $to->copy()->utc()->toDateTimeString();

        $registrations = $this->reportRepository
            ->findRegistrationStats($eventId, $fromUtc, $toUtc, $toUtc)
            ->totalRegistrations;

        $activity = $this->reportRepository->findActivity(
            $eventId,
            (int) $event->getOrganizerId(),
            $fromUtc,
            $toUtc,
            $this->excludedPhones((int) $event->getOrganizerId()),
        );

        $fromLocal = $from->copy()->setTimezone($timezone);
        $toLocal = $to->copy()->setTimezone($timezone);

        $report = [
            'eventId' => $eventId,
            'eventTitle' => trim($event->getTitle()),
            'fromLocal' => $fromLocal->toDateTimeString(),
            'toLocal' => $toLocal->toDateTimeString(),
            'smsCampaigns' => $sms['campaigns'],
            'smsSent' => $sms['sent'],
            'smsDelivered' => $sms['delivered'],
            'smsFailed' => $sms['failed'],
            'smsClickers' => $sms['clickers'],
            'smsRegistrations' => $sms['orders'],
            'emailsSent' => $email['sent'],
            'emailOpeners' => $email['openers'],
            'emailRegistrations' => $email['orders'],
            'registrations' => $registrations,
            'questionsReceived' => count($activity->exchanges),
            'confirmationsSent' => $activity->confirmationsSent,
        ];

        return new EventCampaignReportDTO(...$report, text: self::text($report, $fromLocal, $toLocal));
    }

    public static function text(array $report, Carbon $fromLocal, Carbon $toLocal): string
    {
        $lines = [
            __(':event, campaign report from :from to :to', [
                'event' => $report['eventTitle'],
                'from' => $fromLocal->format('d/m'),
                'to' => $toLocal->format('d/m'),
            ], 'fr'),
        ];

        if ($report['smsCampaigns'] > 0) {
            $lines[] = __('SMS sent: :sent (:delivered delivered, :failed failed)', [
                'sent' => $report['smsSent'],
                'delivered' => $report['smsDelivered'],
                'failed' => $report['smsFailed'],
            ], 'fr');
            $lines[] = __('Links opened from an SMS: :count people', ['count' => $report['smsClickers']], 'fr');
        }

        if ($report['emailsSent'] > 0) {
            $lines[] = __('E-mails sent: :count', ['count' => $report['emailsSent']], 'fr');
            $lines[] = __('Links opened from an e-mail: :count people', ['count' => $report['emailOpeners']], 'fr');
        }

        $lines[] = __('Registrations: :count', ['count' => $report['registrations']], 'fr');

        $bySource = [];
        if ($report['smsCampaigns'] > 0) {
            $bySource[] = __(':count after an SMS', ['count' => $report['smsRegistrations']], 'fr');
        }
        if ($report['emailsSent'] > 0) {
            $bySource[] = __(':count after an e-mail', ['count' => $report['emailRegistrations']], 'fr');
        }
        if ($bySource !== []) {
            $lines[] = __('Including :sources', ['sources' => implode(', ', $bySource)], 'fr');
        }

        if ($report['questionsReceived'] > 0 || $report['confirmationsSent'] > 0) {
            $lines[] = __('Questions answered by the assistant: :count', ['count' => $report['questionsReceived']], 'fr');
            $lines[] = __('Registration confirmations sent by SMS: :count', ['count' => $report['confirmationsSent']], 'fr');
        }

        $lines[] = EventDailyReportService::SIGNATURE;

        return implode("\n", $lines);
    }

    /**
     * @return array{campaigns: int, sent: int, delivered: int, failed: int, clickers: int, orders: int}
     */
    private function smsTotals(int $eventId): array
    {
        $campaignIds = $this->smsCampaignRepository
            ->findWhere([
                SmsCampaignDomainObjectAbstract::EVENT_ID => $eventId,
                SmsCampaignDomainObjectAbstract::TYPE => SmsCampaignType::IMPORTED->value,
            ])
            ->map(fn (SmsCampaignDomainObject $campaign) => $campaign->getId())
            ->values()
            ->all();

        $totals = ['campaigns' => count($campaignIds), 'sent' => 0, 'delivered' => 0, 'failed' => 0, 'clickers' => 0, 'orders' => 0];

        /** @var SmsCampaignStatsDTO $stats */
        foreach ($this->smsCampaignRepository->getStatsByCampaignIds($campaignIds) as $stats) {
            $totals['sent'] += $stats->sent + $stats->delivered;
            $totals['delivered'] += $stats->delivered;
            $totals['failed'] += $stats->failed;
            $totals['clickers'] += $stats->clickers;
            $totals['orders'] += $stats->orders;
        }

        return $totals;
    }

    /**
     * @param  int[]  $campaignIds
     * @return array{sent: int, openers: int, orders: int}
     *
     * @throws EventCampaignReportException
     */
    private function emailTotals(array $campaignIds, int $organizerId, Carbon $from): array
    {
        if ($campaignIds === []) {
            return ['sent' => 0, 'openers' => 0, 'orders' => 0];
        }

        $links = $this->qrLinkRepository->findWhereIn(QrLinkDomainObjectAbstract::QR_CAMPAIGN_ID, $campaignIds);

        if ($links->contains(fn (QrLinkDomainObject $link) => $link->getOrganizerId() !== $organizerId)) {
            throw new EventCampaignReportException(__('These links belong to another organizer'));
        }

        $orders = $this->qrLinkRepository->getOrderTotalsByQrLinkIds(
            $links->map(fn (QrLinkDomainObject $link) => $link->getId())->values()->all(),
            $from,
        );

        return [
            'sent' => $links->count(),
            'openers' => $links->filter(fn (QrLinkDomainObject $link) => $link->getUniqueScansCount() > 0)->count(),
            'orders' => array_sum(array_column($orders, 'orders_count')),
        ];
    }

    /**
     * @return string[]
     */
    private function excludedPhones(int $organizerId): array
    {
        return array_values(array_unique(array_merge(
            $this->teamContactService->list($organizerId)
                ->map(fn (OrganizerTeamContactDomainObject $contact) => $contact->getPhone())
                ->all(),
            $this->supervisorService->phones(),
        )));
    }
}

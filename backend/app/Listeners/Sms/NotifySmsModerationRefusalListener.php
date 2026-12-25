<?php

declare(strict_types=1);

namespace HiEvents\Listeners\Sms;

use HiEvents\Events\SmsModerationRefusedEvent;
use HiEvents\Services\Domain\Sms\Team\PlatformSupervisionAlertService;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tells the supervision (SMS and e-mail) that SMS were held by the moderator: once per hour per organizer and text,
 * once per hour per organizer while the moderator is down. The alert SMS itself goes through the moderator: when it is
 * held too, the e-mail still leaves and no new alert is started.
 */
class NotifySmsModerationRefusalListener
{
    private static bool $alerting = false;

    public function __construct(
        private readonly PlatformSupervisionAlertService $alertService,
        private readonly CacheRepository $cache,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(SmsModerationRefusedEvent $event): void
    {
        $this->logger->warning('SMS held by the moderation', [
            'organizer_id' => $event->organizerId,
            'source' => $event->source,
            'reason' => $event->reason,
            'unavailable' => $event->unavailable,
            'count' => $event->count,
        ]);

        if (self::$alerting) {
            return;
        }

        $key = 'sms-moderation-alert:'.($event->organizerId ?? 0).':'.($event->unavailable ? 'unavailable' : $event->fingerprint);
        if (! $this->cache->add($key, true, now()->addHour())) {
            return;
        }

        self::$alerting = true;

        try {
            $this->alertService->alert(
                organizerId: $event->organizerId ?? 0,
                sms: $event->unavailable
                    ? __('PICHA alert: the moderator cannot read the SMS (:reason). Nothing leaves until it answers. Organizer :organizer.', [
                        'reason' => mb_substr($event->reason, 0, 80), 'organizer' => $event->organizerId ?? '-',
                    ], 'fr')
                    : __('PICHA alert: :count SMS held by the moderator (organizer :organizer): :reason', [
                        'count' => $event->count, 'organizer' => $event->organizerId ?? '-', 'reason' => mb_substr($event->reason, 0, 100),
                    ], 'fr'),
                subject: __('SMS held by the moderator'),
                intro: $event->unavailable
                    ? __('The moderator could not read these SMS. Nothing was sent: they are marked failed.')
                    : __('The moderator refused these SMS. Nothing was sent: they are marked failed.'),
                details: [
                    __('Organizer') => $event->organizerId !== null ? '#'.$event->organizerId : '-',
                    __('Source') => $event->source,
                    __('SMS') => (string) $event->count,
                    __('Reason') => $event->reason,
                    __('Text') => $event->excerpt,
                ],
                url: null,
            );
        } catch (Throwable $exception) {
            $this->logger->error('Supervision alert about SMS held by the moderator could not be sent', [
                'organizer_id' => $event->organizerId,
                'error' => $exception->getMessage(),
            ]);
        } finally {
            self::$alerting = false;
        }
    }
}

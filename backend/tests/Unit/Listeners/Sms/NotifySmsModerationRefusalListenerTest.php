<?php

namespace Tests\Unit\Listeners\Sms;

use HiEvents\Events\SmsModerationRefusedEvent;
use HiEvents\Listeners\Sms\NotifySmsModerationRefusalListener;
use HiEvents\Services\Domain\Sms\Team\PlatformSupervisionAlertService;
use Mockery;
use Tests\TestCase;

class NotifySmsModerationRefusalListenerTest extends TestCase
{
    private function event(bool $unavailable = false, string $fingerprint = 'abc'): SmsModerationRefusedEvent
    {
        return new SmsModerationRefusedEvent(
            organizerId: 7,
            source: 'billetterie-sms-automatic',
            reason: $unavailable ? 'moderator unreachable' : 'faux prix',
            unavailable: $unavailable,
            fingerprint: $fingerprint,
            excerpt: 'Entrée gratuite',
            count: 3,
        );
    }

    public function test_the_supervision_is_told_once_per_hour_and_text(): void
    {
        $alerts = Mockery::mock(PlatformSupervisionAlertService::class);
        $alerts->shouldReceive('alert')->twice()->withArgs(fn (...$args) => $args[0] === 7);
        $this->app->instance(PlatformSupervisionAlertService::class, $alerts);
        $listener = app(NotifySmsModerationRefusalListener::class);

        $listener->handle($this->event());
        $listener->handle($this->event());
        $listener->handle($this->event(fingerprint: 'def'));
    }

    public function test_an_alert_held_by_a_moderator_down_does_not_start_another_one(): void
    {
        $alerts = Mockery::mock(PlatformSupervisionAlertService::class);
        $alerts->shouldReceive('alert')->once()->andReturnUsing(function () {
            app(NotifySmsModerationRefusalListener::class)->handle($this->event(unavailable: false, fingerprint: 'alert-sms'));
        });
        $this->app->instance(PlatformSupervisionAlertService::class, $alerts);

        app(NotifySmsModerationRefusalListener::class)->handle($this->event(unavailable: true));
    }
}

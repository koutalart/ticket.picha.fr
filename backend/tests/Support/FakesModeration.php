<?php

declare(strict_types=1);

namespace Tests\Support;

use HiEvents\DomainObjects\Enums\SmsFileState;
use HiEvents\Exceptions\SmsGatewayException;
use HiEvents\Models\OrganizerSmsSetting;
use HiEvents\Services\Infrastructure\HttpSms\HttpSmsClient;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use HiEvents\Services\Infrastructure\Moderation\SmsModerationGate;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileMessageDTO;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileResultDTO;
use HiEvents\Services\Infrastructure\SmsFile\SmsFileClient;
use HiEvents\Services\Infrastructure\UneAnicka\DTO\UneAnickaDecisionDTO;
use HiEvents\Services\Infrastructure\UneAnicka\UneAnickaClient;
use Mockery;
use Mockery\MockInterface;

/**
 * Every SMS and automatic reply only leaves through the moderator. Tests that are not about moderation use a moderator
 * that lets everything through: the central queue reads each urgent SMS through the SMS moderation gate, then hands it
 * to the (mocked) PICHA SMS client of the test, and the single router of Anicka and the moderator allow every reply.
 * fakeSmsModerator turns the SMS moderation on with a moderator that always answers the same.
 */
trait FakesModeration
{
    protected function relaySmsQueueToGateway(): void
    {
        $queue = Mockery::mock(SmsFileClient::class)->makePartial();
        $queue->shouldReceive('isEnabled')->andReturnTrue();
        $queue->shouldReceive('enqueue')->andReturnUsing(function (SmsFileMessageDTO $sms): SmsFileResultDTO {
            $decision = app(SmsModerationGate::class)->review($sms->to, $sms->text, $sms->moderation);
            if (! $decision->allowed) {
                return SmsFileResultDTO::heldByModeration($sms->ref, $decision->reason);
            }
            $sent = $decision->text !== null && $decision->text !== $sms->text ? $sms->withText($decision->text) : $sms;

            $apiKey = (string) OrganizerSmsSetting::query()->where('from_number', $sms->from)->whereNotNull('api_key')->value('api_key');

            try {
                $providerId = app(HttpSmsClient::class)->sendMessage(
                    apiKey: $apiKey,
                    from: $sms->from,
                    to: $sms->to,
                    content: $sent->text,
                    requestId: $sms->ref,
                );
            } catch (SmsGatewayException $exception) {
                return new SmsFileResultDTO(id: random_int(1, PHP_INT_MAX), state: SmsFileState::FAILED, ref: $sms->ref, reason: $exception->getMessage());
            }

            $result = new SmsFileResultDTO(id: random_int(1, PHP_INT_MAX), state: SmsFileState::SUBMITTED, providerMessageId: $providerId, ref: $sms->ref);

            return $sent === $sms ? $result : $result->withCorrectedText($sent->text);
        });

        $this->app->instance(SmsFileClient::class, $queue);
    }

    protected function allowEveryReplyFromTheRouter(): void
    {
        $moderation = Mockery::mock(ContentModerationClient::class);
        $moderation->shouldReceive('isEnabled', 'isConfigured')->andReturnTrue();
        $moderation->shouldReceive('review', 'reviewRequired')->andReturn(new ModerationDecisionDTO(allowed: true, reason: 'test'));
        $this->app->instance(ContentModerationClient::class, $moderation);

        $router = Mockery::mock(UneAnickaClient::class);
        $router->shouldReceive('isEnabled')->andReturnTrue();
        $router->shouldReceive('decide')->andReturn(new UneAnickaDecisionDTO(allowed: true, rule: 'OK', reason: 'test'));

        $this->app->instance(UneAnickaClient::class, $router);
    }

    /**
     * Turns the SMS moderation on with a moderator that always gives this answer. The mock is returned so a test can
     * count the readings.
     */
    protected function fakeSmsModerator(bool $allowed = true, string $reason = 'test', bool $unavailable = false, ?string $corrected = null): MockInterface
    {
        config(['services.moderation.sms_enabled' => true]);

        $moderation = Mockery::mock(ContentModerationClient::class);
        $moderation->shouldReceive('isEnabled', 'isConfigured')->andReturnTrue();
        $moderation->shouldReceive('review', 'reviewRequired')
            ->andReturn(new ModerationDecisionDTO(allowed: $allowed, reason: $reason, unavailable: $unavailable, text: $corrected));
        $this->app->instance(ContentModerationClient::class, $moderation);
        $this->app->forgetInstance(SmsModerationGate::class);

        return $moderation;
    }
}

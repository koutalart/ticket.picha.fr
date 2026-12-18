<?php

declare(strict_types=1);

namespace Tests\Support;

use HiEvents\DomainObjects\Enums\SmsFileState;
use HiEvents\Exceptions\SmsGatewayException;
use HiEvents\Models\OrganizerSmsSetting;
use HiEvents\Services\Infrastructure\HttpSms\HttpSmsClient;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileMessageDTO;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileResultDTO;
use HiEvents\Services\Infrastructure\SmsFile\SmsFileClient;
use HiEvents\Services\Infrastructure\UneAnicka\DTO\UneAnickaDecisionDTO;
use HiEvents\Services\Infrastructure\UneAnicka\UneAnickaClient;
use Mockery;

/**
 * Automatic SMS and replies only leave through the moderator. Tests that are not about moderation use a moderator that
 * lets everything through: the central queue hands each urgent SMS to the (mocked) PICHA SMS client of the test, and
 * the single router of Anicka and the moderator allow every reply.
 */
trait FakesModeration
{
    protected function relaySmsQueueToGateway(): void
    {
        $queue = Mockery::mock(SmsFileClient::class)->makePartial();
        $queue->shouldReceive('isEnabled')->andReturnTrue();
        $queue->shouldReceive('enqueue')->andReturnUsing(function (SmsFileMessageDTO $sms): SmsFileResultDTO {
            $apiKey = (string) OrganizerSmsSetting::query()->where('from_number', $sms->from)->whereNotNull('api_key')->value('api_key');

            try {
                $providerId = app(HttpSmsClient::class)->sendMessage(
                    apiKey: $apiKey,
                    from: $sms->from,
                    to: $sms->to,
                    content: $sms->text,
                    requestId: $sms->ref,
                );
            } catch (SmsGatewayException $exception) {
                return new SmsFileResultDTO(id: random_int(1, PHP_INT_MAX), state: SmsFileState::FAILED, ref: $sms->ref, reason: $exception->getMessage());
            }

            return new SmsFileResultDTO(id: random_int(1, PHP_INT_MAX), state: SmsFileState::SUBMITTED, providerMessageId: $providerId, ref: $sms->ref);
        });

        $this->app->instance(SmsFileClient::class, $queue);
    }

    protected function allowEveryReplyFromTheRouter(): void
    {
        $moderation = Mockery::mock(ContentModerationClient::class);
        $moderation->shouldReceive('review')->andReturn(new ModerationDecisionDTO(allowed: true, reason: 'test'));
        $this->app->instance(ContentModerationClient::class, $moderation);

        $router = Mockery::mock(UneAnickaClient::class);
        $router->shouldReceive('isEnabled')->andReturnTrue();
        $router->shouldReceive('decide')->andReturn(new UneAnickaDecisionDTO(allowed: true, rule: 'OK', reason: 'test'));

        $this->app->instance(UneAnickaClient::class, $router);
    }
}

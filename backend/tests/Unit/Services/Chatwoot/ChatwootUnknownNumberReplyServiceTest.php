<?php

namespace Tests\Unit\Services\Chatwoot;

use HiEvents\DomainObjects\OrganizerSmsSettingDomainObject;
use HiEvents\DomainObjects\SmsUnattributedMessageDomainObject;
use HiEvents\DomainObjects\SmsUnattributedOutboundMessageDomainObject;
use HiEvents\DomainObjects\Status\SmsMessageStatus;
use HiEvents\Exceptions\SmsGatewayException;
use HiEvents\Exceptions\SmsGatewayNotConfiguredException;
use HiEvents\Exceptions\SmsRecipientOptedOutException;
use HiEvents\Repository\Interfaces\OrganizerSmsSettingRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsUnattributedMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsUnattributedOutboundMessageRepositoryInterface;
use HiEvents\Services\Domain\Chatwoot\ChatwootSmsMirrorService;
use HiEvents\Services\Domain\Chatwoot\ChatwootUnknownNumberReplyService;
use HiEvents\Services\Domain\Sms\SmsConversationService;
use HiEvents\Services\Infrastructure\HttpSms\HttpSmsClient;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ChatwootUnknownNumberReplyServiceTest extends TestCase
{
    private SmsUnattributedMessageRepositoryInterface|MockInterface $unattributedRepository;

    private SmsUnattributedOutboundMessageRepositoryInterface|MockInterface $outboundRepository;

    private OrganizerSmsSettingRepositoryInterface|MockInterface $settingsRepository;

    private SmsConversationService|MockInterface $conversationService;

    private HttpSmsClient|MockInterface $httpSmsClient;

    private ChatwootSmsMirrorService|MockInterface $mirrorService;

    private ChatwootUnknownNumberReplyService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unattributedRepository = Mockery::mock(SmsUnattributedMessageRepositoryInterface::class);
        $this->outboundRepository = Mockery::mock(SmsUnattributedOutboundMessageRepositoryInterface::class);
        $this->outboundRepository->shouldReceive('findWhere')->andReturn(collect())->byDefault();
        $this->settingsRepository = Mockery::mock(OrganizerSmsSettingRepositoryInterface::class);
        $this->conversationService = Mockery::mock(SmsConversationService::class);
        $this->conversationService->shouldReceive('isOptedOut')->andReturnFalse()->byDefault();
        $this->httpSmsClient = Mockery::mock(HttpSmsClient::class);
        $this->mirrorService = Mockery::mock(ChatwootSmsMirrorService::class);

        $this->service = new ChatwootUnknownNumberReplyService(
            $this->unattributedRepository,
            $this->outboundRepository,
            $this->settingsRepository,
            $this->conversationService,
            $this->httpSmsClient,
            $this->mirrorService,
            new CacheRepository(new ArrayStore),
        );
    }

    public function test_reply_leaves_by_sms_from_the_line_that_received_the_number(): void
    {
        $this->expectNumber();
        $this->httpSmsClient->shouldReceive('sendMessage')->once()
            ->with('key', '+262639000000', '+262639111111', 'On vous rappelle', 'picha-chatwoot-70-900')
            ->andReturn('prov-1');

        $this->assertTrue($this->service->reply(70, 900, 'On vous rappelle'));
    }

    public function test_the_same_chatwoot_message_is_sent_only_once(): void
    {
        $this->expectNumber();
        $this->httpSmsClient->shouldReceive('sendMessage')->once()->andReturn('prov-1');

        $this->service->reply(70, 900, 'On vous rappelle');
        $this->assertTrue($this->service->reply(70, 900, 'On vous rappelle'));
    }

    public function test_a_failed_send_can_be_retried(): void
    {
        $this->expectNumber();
        $this->httpSmsClient->shouldReceive('sendMessage')->once()->andThrow(new SmsGatewayException('down'));
        $this->httpSmsClient->shouldReceive('sendMessage')->once()->andReturn('prov-1');

        try {
            $this->service->reply(70, 900, 'On vous rappelle');
            $this->fail('The gateway error should be thrown');
        } catch (SmsGatewayException) {
        }

        $this->assertTrue($this->service->reply(70, 900, 'On vous rappelle'));
    }

    public function test_conversation_that_is_not_a_number_without_conversation_is_left_alone(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect());
        $this->httpSmsClient->shouldNotReceive('sendMessage');

        $this->assertFalse($this->service->reply(71, 900, 'On vous rappelle'));
    }

    public function test_conversation_with_only_sms_sent_for_no_organizer_is_answered_from_their_line(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect());
        $this->outboundRepository->shouldReceive('findWhere')->andReturn(collect([
            (new SmsUnattributedOutboundMessageDomainObject)->setId(30)->setLineSettingsId(5)->setPhone('+262639222222')->setChatwootConversationId(71),
        ]));
        $this->settingsRepository->shouldReceive('findFirstWhere')->with(['id' => 5])->andReturn(
            (new OrganizerSmsSettingDomainObject)->setId(5)->setOrganizerId(1)->setApiKey('key')->setFromNumber('+262639000000'),
        );
        $this->httpSmsClient->shouldReceive('sendMessage')->once()
            ->with('key', '+262639000000', '+262639222222', 'Merci Youmna', 'picha-chatwoot-71-901')
            ->andReturn('prov-2');

        $this->assertTrue($this->service->reply(71, 901, 'Merci Youmna'));
    }

    public function test_first_sms_to_a_number_never_seen_leaves_from_the_only_line(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect());
        $this->expectLines(1);
        $this->conversationService->shouldReceive('isOptedOutAnywhere')->once()->with('+262692000000')->andReturnFalse();
        $this->httpSmsClient->shouldReceive('sendMessage')->once()
            ->with('key', '+262639000000', '+262692000000', 'Bonjour', 'picha-chatwoot-72-902')
            ->andReturn('prov-3');

        $this->assertTrue($this->service->reply(72, 902, 'Bonjour', '+262692000000'));
    }

    public function test_first_sms_to_a_number_that_said_stop_to_any_organizer_is_refused(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect());
        $this->expectLines(1);
        $this->conversationService->shouldReceive('isOptedOutAnywhere')->andReturnTrue();
        $this->httpSmsClient->shouldNotReceive('sendMessage');

        $this->expectException(SmsRecipientOptedOutException::class);

        $this->service->reply(72, 902, 'Bonjour', '+262692000000');
    }

    public function test_first_sms_is_refused_when_the_line_is_ambiguous(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect());
        $this->expectLines(2);
        $this->httpSmsClient->shouldNotReceive('sendMessage');

        $this->expectException(SmsGatewayNotConfiguredException::class);

        $this->service->reply(72, 902, 'Bonjour', '+262692000000');
    }

    public function test_number_that_said_stop_is_not_sent_to(): void
    {
        $this->expectNumber();
        $this->conversationService->shouldReceive('isOptedOut')->with(1, '+262639111111')->andReturnTrue();
        $this->httpSmsClient->shouldNotReceive('sendMessage');

        $this->expectException(SmsRecipientOptedOutException::class);

        $this->service->reply(70, 900, 'On vous rappelle');
    }

    public function test_line_without_gateway_is_refused(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect([$this->unattributed()]));
        $this->settingsRepository->shouldReceive('findFirstWhere')->andReturn((new OrganizerSmsSettingDomainObject)->setId(5)->setOrganizerId(1));
        $this->httpSmsClient->shouldNotReceive('sendMessage');

        $this->expectException(SmsGatewayNotConfiguredException::class);

        $this->service->reply(70, 900, 'On vous rappelle');
    }

    public function test_failed_delivery_is_noted_in_chatwoot(): void
    {
        $this->mirrorService->shouldReceive('postNote')->once()->with(70, Mockery::on(fn ($note) => str_contains($note, 'offline')));

        $this->assertTrue($this->service->handleDeliveryEvent('picha-chatwoot-70-900', SmsMessageStatus::FAILED, 'offline', 'On vous rappelle'));
    }

    public function test_other_delivery_events_are_not_concerned(): void
    {
        $this->mirrorService->shouldNotReceive('postNote');

        $this->assertTrue($this->service->handleDeliveryEvent('picha-chatwoot-70-900', SmsMessageStatus::DELIVERED, null, null));
        $this->assertFalse($this->service->handleDeliveryEvent('picha-sms-5', SmsMessageStatus::FAILED, 'offline', null));
        $this->assertFalse($this->service->handleDeliveryEvent(null, SmsMessageStatus::FAILED, 'offline', null));
    }

    private function expectLines(int $count): void
    {
        $this->settingsRepository->shouldReceive('findWhere')->andReturn(collect(range(1, $count))->map(
            fn (int $id) => (new OrganizerSmsSettingDomainObject)->setId($id)->setOrganizerId($id)->setApiKey('key')->setFromNumber('+262639000000'),
        ));
    }

    private function expectNumber(): void
    {
        $this->unattributedRepository->shouldReceive('findWhere')->andReturn(collect([$this->unattributed()]));
        $this->settingsRepository->shouldReceive('findFirstWhere')->with(['id' => 5])->andReturn(
            (new OrganizerSmsSettingDomainObject)->setId(5)->setOrganizerId(1)->setApiKey('key')->setFromNumber('+262639000000'),
        );
    }

    private function unattributed(): SmsUnattributedMessageDomainObject
    {
        return (new SmsUnattributedMessageDomainObject)
            ->setId(20)
            ->setLineSettingsId(5)
            ->setPhone('+262639111111')
            ->setContent('Salut')
            ->setChatwootConversationId(70);
    }
}

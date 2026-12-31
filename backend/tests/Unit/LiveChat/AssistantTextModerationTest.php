<?php

namespace Tests\Unit\LiveChat;

use HiEvents\DomainObjects\Enums\CustomerAddressForm;
use HiEvents\DomainObjects\Enums\SmsMessageAuthorType;
use HiEvents\DomainObjects\LiveChatQuestionDomainObject;
use HiEvents\DomainObjects\LiveChatRefundRequestDomainObject;
use HiEvents\DomainObjects\LiveChatSessionDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\SmsMessageDomainObject;
use HiEvents\DomainObjects\Status\LiveChatQuestionStatus;
use HiEvents\Exceptions\SmsGatewayException;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatQuestionRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatSessionRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Customer\CustomerLocaleResolver;
use HiEvents\Services\Domain\LiveChat\DTO\LiveChatRelayedAnswerDTO;
use HiEvents\Services\Domain\LiveChat\Knowledge\EventAssistantKnowledgeService;
use HiEvents\Services\Domain\LiveChat\LiveChatReplyGenerator;
use HiEvents\Services\Domain\LiveChat\LiveChatService;
use HiEvents\Services\Domain\LiveChat\Question\LiveChatAnswerRelayService;
use HiEvents\Services\Domain\LiveChat\Refund\Approval\RefundCustomerNotifier;
use HiEvents\Services\Domain\Moderation\ModerationContextBuilder;
use HiEvents\Services\Domain\Sms\DTO\SendSmsDTO;
use HiEvents\Services\Domain\Sms\SmsSendService;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use Illuminate\Contracts\Mail\Mailer;
use Mockery;
use Mockery\MockInterface;
use Psr\Log\NullLogger;
use Tests\TestCase;

/**
 * Texts written by the assistant (refund news, rewritten answers of the organizer) leave as Anicka's SMS, moderated by
 * the central queue, and their fallback e-mail only once the moderator has read it.
 */
class AssistantTextModerationTest extends TestCase
{
    private SmsSendService|MockInterface $sendService;

    private Mailer|MockInterface $mailer;

    private ContentModerationClient|MockInterface $moderation;

    private array $sentAs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sendService = Mockery::mock(SmsSendService::class);
        $this->mailer = Mockery::mock(Mailer::class);
        $this->moderation = Mockery::mock(ContentModerationClient::class);
    }

    public function test_refund_news_written_by_the_assistant_leaves_as_anicka_sms(): void
    {
        $this->smsSucceeds();

        $channel = $this->notifier()->notify($this->refundRequest(), 'Le dossier avance.', alsoInChat: false, writtenByAssistant: true);

        $this->assertSame(RefundCustomerNotifier::CHANNEL_SMS, $channel);
        $this->assertSame([SmsMessageAuthorType::AGENT], $this->sentAs);
    }

    public function test_fixed_refund_text_stays_automatic(): void
    {
        $this->smsSucceeds();

        $this->notifier()->notify($this->refundRequest(), 'Votre demande est enregistrée.', alsoInChat: false);

        $this->assertSame([SmsMessageAuthorType::AUTOMATIC], $this->sentAs);
    }

    public function test_refund_news_e_mail_waits_for_the_moderator(): void
    {
        $this->sendService->shouldReceive('send')->andThrow(new SmsGatewayException('refusé'));
        $this->moderation->shouldReceive('review')
            ->once()
            ->with('billetterie-remboursement', 'email', 'client@example.com', 'Le dossier avance.', 'remboursement:3', 'contexte remboursement')
            ->andReturn(new ModerationDecisionDTO(allowed: false, reason: 'à relire'));
        $this->mailer->shouldNotReceive('to');

        $channel = $this->notifier()->notify($this->refundRequest(), 'Le dossier avance.', alsoInChat: false, writtenByAssistant: true);

        $this->assertNull($channel);
    }

    public function test_refund_news_e_mail_leaves_once_the_moderator_agrees(): void
    {
        $this->sendService->shouldReceive('send')->andThrow(new SmsGatewayException('refusé'));
        $this->moderation->shouldReceive('review')->once()->andReturn(new ModerationDecisionDTO(allowed: true, reason: 'relu'));
        $this->mailer->shouldReceive('to->locale->send')->once();

        $this->assertSame(
            RefundCustomerNotifier::CHANNEL_EMAIL,
            $this->notifier()->notify($this->refundRequest(), 'Le dossier avance.', alsoInChat: false, writtenByAssistant: true),
        );
    }

    public function test_relayed_answer_leaves_as_anicka_sms(): void
    {
        $this->smsSucceeds();

        $this->assertTrue($this->relayService(phone: '+262639444555', email: null)->relay(5));
        $this->assertSame([SmsMessageAuthorType::AGENT], $this->sentAs);
    }

    public function test_relayed_answer_e_mail_is_held_when_the_moderator_refuses(): void
    {
        $this->moderation->shouldReceive('review')
            ->once()
            ->withArgs(fn (string $source, string $channel, string $contact, string $text, ?string $conversation, string $context) => $source === 'billetterie-relais'
                && $channel === 'email'
                && $contact === 'visiteur@example.com'
                && str_contains($text, 'Oui, il sera là.')
                && $conversation === 'question:5'
                && $context === 'contexte relais')
            ->andReturn(new ModerationDecisionDTO(allowed: false, reason: 'moderator unreachable'));
        $this->mailer->shouldNotReceive('to');

        $this->assertTrue($this->relayService(phone: null, email: 'visiteur@example.com')->relay(5));
    }

    private function context(): ModerationContextBuilder
    {
        $context = Mockery::mock(ModerationContextBuilder::class);
        $context->shouldReceive('forRefund')->andReturn('contexte remboursement');
        $context->shouldReceive('forRelay')->andReturn('contexte relais');

        return $context;
    }

    private function smsSucceeds(): void
    {
        $this->sendService->shouldReceive('send')->andReturnUsing(function (SendSmsDTO $sms) {
            $this->sentAs[] = $sms->authorType;

            return new SmsMessageDomainObject;
        });
        $this->moderation->shouldNotReceive('review');
        $this->mailer->shouldNotReceive('to');
    }

    private function refundRequest(): LiveChatRefundRequestDomainObject
    {
        return (new LiveChatRefundRequestDomainObject)
            ->setId(3)
            ->setOrganizerId(8)
            ->setCustomerPhone('+262639444555')
            ->setCustomerEmail('client@example.com');
    }

    private function notifier(): RefundCustomerNotifier
    {
        $locale = Mockery::mock(CustomerLocaleResolver::class);
        $locale->shouldReceive('forOrganizerId')->andReturn('fr');
        $organizers = Mockery::mock(OrganizerRepositoryInterface::class);
        $organizers->shouldReceive('findById')->andReturn((new OrganizerDomainObject)->setId(8)->setName('Orga'));

        return new RefundCustomerNotifier(
            $this->sendService,
            Mockery::mock(LiveChatService::class),
            Mockery::mock(LiveChatSessionRepositoryInterface::class),
            $organizers,
            Mockery::mock(EventRepositoryInterface::class),
            $locale,
            $this->mailer,
            new NullLogger,
            $this->moderation,
            $this->context(),
        );
    }

    private function relayService(?string $phone, ?string $email): LiveChatAnswerRelayService
    {
        $question = (new LiveChatQuestionDomainObject)
            ->setId(5)
            ->setOrganizerId(8)
            ->setLiveChatSessionId(11)
            ->setQuestion('Jah D One sera-t-il présent ?')
            ->setAnswer('Oui, il sera là.')
            ->setStatus(LiveChatQuestionStatus::ANSWERED->name);
        $questions = Mockery::mock(LiveChatQuestionRepositoryInterface::class);
        $questions->shouldReceive('findFirstWhere')->andReturn($question);
        $questions->shouldReceive('updateFromArray');

        $sessions = Mockery::mock(LiveChatSessionRepositoryInterface::class);
        $sessions->shouldReceive('findFirstWhere')->andReturn(
            (new LiveChatSessionDomainObject)->setId(11)->setOrganizerId(8)->setVisitorPhone($phone)->setVisitorEmail($email)
        );

        $organizers = Mockery::mock(OrganizerRepositoryInterface::class);
        $organizers->shouldReceive('findById')->andReturn((new OrganizerDomainObject)->setId(8)->setName('Orga'));

        $generator = Mockery::mock(LiveChatReplyGenerator::class);
        $generator->shouldReceive('relayAnswer')->andReturn(new LiveChatRelayedAnswerDTO(messages: ['Oui, il sera là.'], fact: null));

        $chat = Mockery::mock(LiveChatService::class);
        $chat->shouldReceive('record');

        $locale = Mockery::mock(CustomerLocaleResolver::class);
        $locale->shouldReceive('forOrganizerId')->andReturn('fr');
        $locale->shouldReceive('addressFormForOrganizerId')->andReturn(CustomerAddressForm::VOUS);

        return new LiveChatAnswerRelayService(
            $questions,
            $sessions,
            Mockery::mock(EventRepositoryInterface::class),
            $organizers,
            $chat,
            $generator,
            Mockery::mock(EventAssistantKnowledgeService::class),
            $this->sendService,
            $locale,
            $this->mailer,
            new NullLogger,
            $this->moderation,
            $this->context(),
        );
    }
}

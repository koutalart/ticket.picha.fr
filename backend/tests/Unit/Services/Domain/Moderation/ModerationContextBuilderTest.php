<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Moderation;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\LiveChatMessageDomainObject;
use HiEvents\DomainObjects\LiveChatQuestionDomainObject;
use HiEvents\DomainObjects\LiveChatRefundRequestDomainObject;
use HiEvents\DomainObjects\LiveChatSessionDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\LiveChatMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Moderation\ModerationContextBuilder;
use Illuminate\Support\Collection;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ModerationContextBuilderTest extends TestCase
{
    private LiveChatMessageRepositoryInterface|MockInterface $messages;

    private EventRepositoryInterface|MockInterface $events;

    private OrganizerRepositoryInterface|MockInterface $organizers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->messages = Mockery::mock(LiveChatMessageRepositoryInterface::class);
        $this->events = Mockery::mock(EventRepositoryInterface::class);
        $this->organizers = Mockery::mock(OrganizerRepositoryInterface::class);

        $this->events->shouldReceive('findFirstWhere')->with(['id' => 7])->andReturn(
            (new EventDomainObject)->setId(7)->setTitle('Halloween')->setStartDate('2026-10-31 17:00:00')->setTimezone('Indian/Mayotte')
        );
        $this->organizers->shouldReceive('findFirstWhere')->with(['id' => 3])->andReturn(
            (new OrganizerDomainObject)->setId(3)->setName('Innocent')->setTimezone('Indian/Mayotte')
        );
    }

    public function test_chat_context_lists_the_last_messages_with_the_event(): void
    {
        $this->messages->shouldReceive('findLatestForSession')->once()->with(12, 6)->andReturn(new Collection([
            (new LiveChatMessageDomainObject)->setAuthorType('VISITOR')->setContent("Bonjour,\n c'est à quelle heure ?"),
            (new LiveChatMessageDomainObject)->setAuthorType('ASSISTANT')->setContent('Les portes ouvrent à 20 h.'),
        ]));

        $session = (new LiveChatSessionDomainObject)->setId(12)->setOrganizerId(3)->setEventId(7);

        $this->assertSame(
            "Type : chat de la page événement\n"
            ."Événement : Halloween, le 31/10/2026 à 20:00 (Indian/Mayotte)\n"
            ."Organisateur : Innocent\n"
            ."Conversation (6 derniers messages, du plus ancien au plus récent) :\n"
            ."Visiteur : Bonjour, c'est à quelle heure ?\n"
            .'Anicka : Les portes ouvrent à 20 h.',
            $this->builder()->forChat($session),
        );
    }

    public function test_chat_without_event_says_so(): void
    {
        $this->messages->shouldReceive('findLatestForSession')->andReturn(new Collection);

        $context = $this->builder()->forChat((new LiveChatSessionDomainObject)->setId(1)->setOrganizerId(3)->setEventId(null));

        $this->assertStringContainsString("Événement : aucun\nOrganisateur : Innocent", $context);
    }

    public function test_refund_context_has_the_request_and_the_decision(): void
    {
        $request = (new LiveChatRefundRequestDomainObject)
            ->setId(4)->setOrganizerId(3)->setEventId(7)
            ->setAmount(15.49)->setCurrency('EUR')->setReason('malade')
            ->setCreatedAt('2026-10-30 08:00:00')
            ->setDecision('APPROVED')->setDecidedAt('2026-10-30 09:30:00');

        $this->assertSame(
            "Type : demande de remboursement\n"
            ."Événement : Halloween, le 31/10/2026 à 20:00 (Indian/Mayotte)\n"
            ."Organisateur : Innocent\n"
            ."Référence : R4\n"
            ."Demande du client : remboursement de 15,49 €, motif : malade\n"
            ."Demandée le : 30/10/2026 à 11:00\n"
            ."Décision de l'organisateur : acceptée le 30/10/2026 à 12:30",
            $this->builder()->forRefund($request),
        );
    }

    public function test_refund_without_decision_is_pending(): void
    {
        $request = (new LiveChatRefundRequestDomainObject)
            ->setId(5)->setOrganizerId(3)->setEventId(7)->setAmount(10.0)->setCurrency('EUR')->setReason(null);

        $context = $this->builder()->forRefund($request);

        $this->assertStringContainsString('motif : non précisé', $context);
        $this->assertStringEndsWith("Décision de l'organisateur : en attente", $context);
    }

    public function test_relay_context_has_the_question_and_the_answer(): void
    {
        $question = (new LiveChatQuestionDomainObject)
            ->setId(5)->setOrganizerId(3)->setEventId(7)
            ->setQuestion('Jah D One sera-t-il là ?')
            ->setVisitorMessage('Bonjour, Jah D One sera-t-il là ?')
            ->setAnswer('Non, il est remplacé.');

        $this->assertSame(
            "Type : réponse de l'organisateur à une question du chat\n"
            ."Événement : Halloween, le 31/10/2026 à 20:00 (Indian/Mayotte)\n"
            ."Organisateur : Innocent\n"
            ."Question du visiteur : Jah D One sera-t-il là ?\n"
            ."Message du visiteur : Bonjour, Jah D One sera-t-il là ?\n"
            ."Réponse de l'organisateur : Non, il est remplacé.",
            $this->builder()->forRelay($question),
        );
    }

    private function builder(): ModerationContextBuilder
    {
        return new ModerationContextBuilder($this->messages, $this->events, $this->organizers);
    }
}

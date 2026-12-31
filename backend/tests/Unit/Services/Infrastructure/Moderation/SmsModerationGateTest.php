<?php

namespace Tests\Unit\Services\Infrastructure\Moderation;

use HiEvents\DomainObjects\Enums\SmsModerationExemption;
use HiEvents\Events\SmsModerationRefusedEvent;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use HiEvents\Services\Infrastructure\Moderation\DTO\SmsModerationContextDTO;
use HiEvents\Services\Infrastructure\Moderation\SmsModerationGate;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Support\FakesModeration;
use Tests\TestCase;

class SmsModerationGateTest extends TestCase
{
    use FakesModeration;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([SmsModerationRefusedEvent::class]);
    }

    private function gate(): SmsModerationGate
    {
        return app(SmsModerationGate::class);
    }

    private function reminder(): SmsModerationContextDTO
    {
        return new SmsModerationContextDTO(source: 'billetterie-sms-campaign', shared: true, template: 'Bonjour {prenom}, on vous attend samedi !', organizerId: 7);
    }

    public function test_off_by_default_nothing_is_read(): void
    {
        $moderation = Mockery::mock(ContentModerationClient::class);
        $moderation->shouldNotReceive('review', 'reviewRequired');
        $this->app->instance(ContentModerationClient::class, $moderation);

        $this->assertTrue($this->gate()->review('+262639111111', 'Bonjour')->allowed);
    }

    public function test_a_refusal_blocks_and_tells_the_supervision(): void
    {
        $this->fakeSmsModerator(allowed: false, reason: 'prix hors grille');

        $decision = $this->gate()->review('+262639111111', 'Tout est gratuit', new SmsModerationContextDTO(organizerId: 7));

        $this->assertFalse($decision->allowed);
        $this->assertSame('prix hors grille', $decision->reason);
        Event::assertDispatched(SmsModerationRefusedEvent::class, fn (SmsModerationRefusedEvent $event) => $event->organizerId === 7
            && $event->reason === 'prix hors grille'
            && ! $event->unavailable
            && $event->count === 1);
    }

    public function test_a_template_is_read_once_for_all_its_recipients(): void
    {
        $moderation = $this->fakeSmsModerator();

        $decisions = $this->gate()->reviewMany([
            ['+262639111111', 'Bonjour Paul, on vous attend samedi !', $this->reminder()],
            ['+262639222222', 'Bonjour Anaïs, on vous attend samedi !', $this->reminder()],
            ['+262639333333', 'Bonjour Saïd, on vous attend samedi !', $this->reminder()],
        ]);
        $later = $this->gate()->review('+262639444444', 'Bonjour Zaïna, on vous attend samedi !', $this->reminder());

        $this->assertCount(3, array_filter($decisions, fn (ModerationDecisionDTO $decision) => $decision->allowed));
        $this->assertTrue($later->allowed);
        $moderation->shouldHaveReceived('reviewRequired')->once()->withArgs(fn (...$args) => $args[2] === SmsModerationGate::TEMPLATE_CONTACT
            && $args[3] === 'Bonjour {prenom}, on vous attend samedi !'
            && str_contains((string) $args[5], '{prenom}'));
    }

    public function test_a_refused_template_is_read_once_and_reported_once(): void
    {
        $moderation = $this->fakeSmsModerator(allowed: false, reason: 'ton');

        $decisions = $this->gate()->reviewMany([
            ['+262639111111', 'Bonjour Paul, on vous attend samedi !', $this->reminder()],
            ['+262639222222', 'Bonjour Anaïs, on vous attend samedi !', $this->reminder()],
        ]);

        $this->assertFalse($decisions[0]->allowed);
        $this->assertFalse($decisions[1]->allowed);
        $moderation->shouldHaveReceived('reviewRequired')->once();
        Event::assertDispatchedTimes(SmsModerationRefusedEvent::class, 1);
        Event::assertDispatched(SmsModerationRefusedEvent::class, fn (SmsModerationRefusedEvent $event) => $event->count === 2);
    }

    public function test_a_text_that_is_not_an_instance_of_its_template_is_read_itself(): void
    {
        $moderation = $this->fakeSmsModerator();

        $this->gate()->review('+262639111111', 'Gagnez 1000 € sur arnaque.example/x', $this->reminder());

        $moderation->shouldHaveReceived('reviewRequired')->once()->withArgs(fn (...$args) => $args[2] === '+262639111111'
            && $args[3] === 'Gagnez 1000 € sur arnaque.example/x');
    }

    public function test_the_same_automatic_text_with_other_links_is_read_once(): void
    {
        $moderation = $this->fakeSmsModerator();
        $automatic = new SmsModerationContextDTO(shared: true);

        $this->gate()->review('+262639111111', 'Votre billet : https://t.picha.fr/aaa', $automatic);
        $this->gate()->review('+262639222222', 'Votre billet : https://t.picha.fr/bbb', $automatic);

        $moderation->shouldHaveReceived('reviewRequired')->once();
    }

    public function test_a_conversation_reply_is_not_reused_for_another_contact(): void
    {
        $moderation = $this->fakeSmsModerator();

        $this->gate()->review('+262639111111', 'Oui, à samedi');
        $this->gate()->review('+262639111111', 'Oui, à samedi');
        $this->gate()->review('+262639222222', 'Oui, à samedi');

        $moderation->shouldHaveReceived('reviewRequired')->twice();
    }

    public function test_a_moderator_down_blocks_and_pauses_the_readings(): void
    {
        $moderation = $this->fakeSmsModerator(allowed: false, reason: 'moderator unreachable', unavailable: true);

        $first = $this->gate()->review('+262639111111', 'Bonjour', new SmsModerationContextDTO(organizerId: 7));
        $second = $this->gate()->review('+262639222222', 'Autre texte', new SmsModerationContextDTO(organizerId: 7));

        $this->assertFalse($first->allowed);
        $this->assertFalse($second->allowed);
        $this->assertTrue($second->unavailable);
        $moderation->shouldHaveReceived('reviewRequired')->once();
        Event::assertDispatched(SmsModerationRefusedEvent::class, fn (SmsModerationRefusedEvent $event) => $event->unavailable);
    }

    public function test_not_configured_blocks(): void
    {
        config(['services.moderation' => ['enabled' => false, 'sms_enabled' => true, 'url' => '', 'key' => '']]);
        Http::fake();

        $decision = $this->gate()->review('+262639111111', 'Bonjour');

        $this->assertFalse($decision->allowed);
        Http::assertNothingSent();
    }

    public function test_the_text_and_its_context_reach_the_moderator(): void
    {
        config(['services.moderation' => ['enabled' => false, 'sms_enabled' => true, 'url' => 'http://172.22.0.1:8098', 'key' => 'cle', 'timeout_seconds' => 20]]);
        Http::fake(['172.22.0.1:8098/*' => Http::response(['ok' => true])]);

        $this->assertTrue($this->gate()->review('+262639111111', 'Bonjour', new SmsModerationContextDTO(source: 'billetterie-sms-agent', context: 'Réponse d\'Anicka'))->allowed);

        Http::assertSent(fn ($request) => $request['canal'] === 'sms'
            && $request['source'] === 'billetterie-sms-agent'
            && $request['contact'] === '+262639111111'
            && $request['texte'] === 'Bonjour'
            && $request['contexte'] === 'Réponse d\'Anicka');
    }

    public function test_tickets_and_codes_are_not_read(): void
    {
        $moderation = $this->fakeSmsModerator(allowed: false);

        $decision = $this->gate()->review('+262639111111', 'Votre code : 123456', new SmsModerationContextDTO(exemption: SmsModerationExemption::VERIFICATION_CODE));

        $this->assertTrue($decision->allowed);
        $moderation->shouldNotHaveReceived('reviewRequired');
    }

    public function test_a_corrected_text_is_the_one_sent(): void
    {
        $this->fakeSmsModerator(corrected: 'Oui, on vous attend samedi.');

        $decision = $this->gate()->review('+262639111111', 'Oui a samedi');

        $this->assertTrue($decision->allowed);
        $this->assertSame('Oui, on vous attend samedi.', $decision->text);
        $this->assertSame('Oui, on vous attend samedi.', $this->gate()->review('+262639111111', 'Oui, on vous attend samedi.')->text);
    }

    public function test_a_corrected_template_gets_each_recipient_back(): void
    {
        $moderation = $this->fakeSmsModerator(corrected: 'Bonjour {prenom}, on vous attend samedi à 20h !');

        $decisions = $this->gate()->reviewMany([
            ['+262639111111', 'Bonjour Paul, on vous attend samedi !', $this->reminder()],
            ['+262639222222', 'Bonjour Anaïs, on vous attend samedi !', $this->reminder()],
        ]);

        $this->assertSame('Bonjour Paul, on vous attend samedi à 20h !', $decisions[0]->text);
        $this->assertSame('Bonjour Anaïs, on vous attend samedi à 20h !', $decisions[1]->text);
        $moderation->shouldHaveReceived('reviewRequired')->once();
    }

    public function test_a_corrected_template_needing_an_unknown_value_is_not_sent(): void
    {
        $this->fakeSmsModerator(corrected: 'Bonjour {prenom}, votre billet : {lien}');

        $decision = $this->gate()->review('+262639111111', 'Bonjour Paul, on vous attend samedi !', $this->reminder());

        $this->assertFalse($decision->allowed);
        Event::assertDispatched(SmsModerationRefusedEvent::class);
    }

    public function test_a_correction_of_a_shared_text_never_carries_another_recipient_link(): void
    {
        $moderation = Mockery::mock(ContentModerationClient::class);
        $moderation->shouldReceive('reviewRequired')->andReturnUsing(fn (...$args) => new ModerationDecisionDTO(
            allowed: true,
            reason: '',
            text: str_replace('billet :', 'billet est ici :', $args[3]),
        ));
        $this->app->instance(ContentModerationClient::class, $moderation);
        config(['services.moderation.sms_enabled' => true]);
        $automatic = new SmsModerationContextDTO(shared: true);

        $first = $this->gate()->review('+262639111111', 'Votre billet : https://t.picha.fr/aaa', $automatic);
        $second = $this->gate()->review('+262639222222', 'Votre billet : https://t.picha.fr/bbb', $automatic);

        $this->assertSame('Votre billet est ici : https://t.picha.fr/aaa', $first->text);
        $this->assertSame('Votre billet est ici : https://t.picha.fr/bbb', $second->text);
    }

    public function test_mask_replaces_links_numbers_and_emails(): void
    {
        $this->assertSame(
            'Bonjour, billet : {lien} ou {lien}, appelez le {numero} ou {email}',
            SmsModerationGate::mask('Bonjour,  billet : https://t.picha.fr/x1 ou ticket.picha.fr/e/12, appelez le +262 639 12 34 56 ou jo@picha.fr'),
        );
    }
}

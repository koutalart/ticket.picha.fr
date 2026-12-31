<?php

namespace Tests\Unit\Services\Infrastructure\SmsFile;

use HiEvents\DomainObjects\Enums\SmsFilePriority;
use HiEvents\DomainObjects\Enums\SmsFileState;
use HiEvents\Events\SmsModerationRefusedEvent;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use HiEvents\Services\Infrastructure\Moderation\DTO\ModerationDecisionDTO;
use HiEvents\Services\Infrastructure\Moderation\DTO\SmsModerationContextDTO;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileMessageDTO;
use HiEvents\Services\Infrastructure\SmsFile\SmsFileClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Support\FakesModeration;
use Tests\TestCase;

class SmsFileClientModerationTest extends TestCase
{
    use FakesModeration;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sms_file.enabled' => true,
            'services.sms_file.url' => 'http://file.picha.test/',
            'services.sms_file.key' => 'k-123',
        ]);
        Event::fake([SmsModerationRefusedEvent::class]);
    }

    private function sms(string $ref, string $text, ?string $template = null): SmsFileMessageDTO
    {
        return new SmsFileMessageDTO(
            organizerId: 4,
            from: '+262639000000',
            to: '+2626391'.str_pad((string) crc32($ref) % 100000, 5, '0'),
            text: $text,
            priority: SmsFilePriority::CAMPAIGN,
            ref: $ref,
            campaign: 'rappel-9',
            moderation: new SmsModerationContextDTO(shared: true, template: $template, organizerId: 4),
        );
    }

    public function test_a_refused_sms_never_reaches_the_queue(): void
    {
        $this->fakeSmsModerator(allowed: false, reason: 'faux prix');
        Http::fake();

        $result = app(SmsFileClient::class)->enqueue($this->sms('msg:1', 'Entrée gratuite'));

        $this->assertSame(SmsFileState::FAILED, $result->state);
        $this->assertTrue($result->heldByModeration);
        $this->assertStringContainsString('faux prix', (string) $result->reason);
        Http::assertNothingSent();
    }

    public function test_the_corrected_version_is_the_one_queued(): void
    {
        $this->fakeSmsModerator(corrected: 'Bonjour {prenom}, on vous attend samedi à 20h.');
        Http::fake(['http://file.picha.test/v1/sms' => fn (Request $request) => Http::response(array_map(
            fn (array $sms, int $i) => ['id' => 30 + $i, 'etat' => 'en_file', 'ref' => $sms['ref']],
            $request->data(),
            array_keys($request->data()),
        ), 201)]);

        $results = app(SmsFileClient::class)->enqueueMany([
            $this->sms('9:1', 'Bonjour Paul, à samedi', 'Bonjour {prenom}, à samedi'),
            $this->sms('9:2', 'Bonjour Ana, à samedi', 'Bonjour {prenom}, à samedi'),
        ]);

        Http::assertSent(fn (Request $request) => array_column($request->data(), 'texte') === [
            'Bonjour Paul, on vous attend samedi à 20h.',
            'Bonjour Ana, on vous attend samedi à 20h.',
        ]);
        $this->assertSame('Bonjour Paul, on vous attend samedi à 20h.', $results[0]->correctedText);
        $this->assertSame('Bonjour Ana, on vous attend samedi à 20h.', $results[1]->correctedText);
    }

    public function test_a_moderator_down_sends_nothing(): void
    {
        $this->fakeSmsModerator(allowed: false, reason: 'moderator unreachable', unavailable: true);
        Http::fake();

        $results = app(SmsFileClient::class)->enqueueMany([
            $this->sms('9:1', 'Bonjour Paul, à samedi', 'Bonjour {prenom}, à samedi'),
            $this->sms('9:2', 'Bonjour Ana, à samedi', 'Bonjour {prenom}, à samedi'),
        ]);

        $this->assertSame([SmsFileState::FAILED, SmsFileState::FAILED], array_map(fn ($result) => $result->state, $results));
        Http::assertNothingSent();
        Event::assertDispatched(SmsModerationRefusedEvent::class, fn (SmsModerationRefusedEvent $event) => $event->unavailable && $event->count === 2);
    }

    public function test_a_batch_reads_each_template_once_and_only_queues_what_is_allowed(): void
    {
        config(['services.moderation.sms_enabled' => true]);
        $moderation = Mockery::mock(ContentModerationClient::class);
        $moderation->shouldReceive('reviewRequired')->andReturnUsing(fn (...$args) => str_contains($args[3], 'gratuit')
            ? new ModerationDecisionDTO(allowed: false, reason: 'faux')
            : new ModerationDecisionDTO(allowed: true, reason: ''));
        $this->app->instance(ContentModerationClient::class, $moderation);

        Http::fake(['http://file.picha.test/v1/sms' => Http::response([
            ['id' => 21, 'etat' => 'en_file', 'ref' => '9:1'],
            ['id' => 22, 'etat' => 'en_file', 'ref' => '9:3'],
        ], 201)]);

        $results = app(SmsFileClient::class)->enqueueMany([
            $this->sms('9:1', 'Bonjour Paul, à samedi', 'Bonjour {prenom}, à samedi'),
            $this->sms('9:2', 'Paul, tout est gratuit', '{prenom}, tout est gratuit'),
            $this->sms('9:3', 'Bonjour Ana, à samedi', 'Bonjour {prenom}, à samedi'),
            $this->sms('9:4', 'Ana, tout est gratuit', '{prenom}, tout est gratuit'),
        ]);

        $this->assertSame([21, 0, 22, 0], array_map(fn ($result) => $result->id, $results));
        $this->assertSame([false, true, false, true], array_map(fn ($result) => $result->heldByModeration, $results));
        $moderation->shouldHaveReceived('reviewRequired')->twice();
        Http::assertSent(fn (Request $request) => array_column($request->data(), 'ref') === ['9:1', '9:3']);
    }
}

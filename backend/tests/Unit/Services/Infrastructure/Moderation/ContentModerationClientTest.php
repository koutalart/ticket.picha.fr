<?php

namespace Tests\Unit\Services\Infrastructure\Moderation;

use HiEvents\Services\Domain\LiveChat\LiveChatService;
use HiEvents\Services\Domain\Moderation\ModerationContextBuilder;
use HiEvents\Services\Infrastructure\Moderation\ContentModerationClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Tests\TestCase;

class ContentModerationClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.moderation' => ['enabled' => true, 'url' => 'http://172.22.0.1:8098', 'key' => 'cle', 'timeout_seconds' => 20]]);
    }

    public function test_the_chat_service_gets_the_moderator_from_the_container(): void
    {
        $service = $this->app->make(LiveChatService::class);

        $this->assertInstanceOf(ContentModerationClient::class, (new ReflectionProperty($service, 'moderation'))->getValue($service));
        $this->assertInstanceOf(ModerationContextBuilder::class, (new ReflectionProperty($service, 'moderationContext'))->getValue($service));
    }

    private function client(): ContentModerationClient
    {
        return new ContentModerationClient(app('config'), new NullLogger);
    }

    public function test_the_text_is_sent_to_the_moderator_with_the_shared_key(): void
    {
        Http::fake(['172.22.0.1:8098/*' => Http::response(['ok' => true])]);

        $this->assertTrue($this->client()->review('billetterie-chat', 'chat', '', 'Bonjour', 'chat:abc', "Type : chat\nVisiteur : Salut")->allowed);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://172.22.0.1:8098/v1/relire'
            && $request->hasHeader('x-moderation-key', 'cle')
            && $request['source'] === 'billetterie-chat'
            && $request['canal'] === 'chat'
            && $request['contact'] === ''
            && $request['texte'] === 'Bonjour'
            && $request['conversation'] === 'chat:abc'
            && $request['contexte'] === "Type : chat\nVisiteur : Salut");
    }

    public function test_a_refusal_is_kept_with_its_reason(): void
    {
        Http::fake(['172.22.0.1:8098/*' => Http::response(['ok' => false, 'raison' => 'promesse non vérifiée'])]);

        $decision = $this->client()->review('billetterie-chat', 'chat', 'x', 'Tout est gratuit');

        $this->assertFalse($decision->allowed);
        $this->assertSame('promesse non vérifiée', $decision->reason);
    }

    public function test_silent_broken_or_unclear_moderator_refuses(): void
    {
        Http::fake(['172.22.0.1:8098/*' => fn () => throw new ConnectionException('timeout')]);
        $this->assertFalse($this->client()->review('billetterie-chat', 'chat', 'x', 'Bonjour')->allowed);

        Http::fake(['172.22.0.1:8098/*' => Http::response('erreur', 500)]);
        $this->assertFalse($this->client()->review('billetterie-chat', 'chat', 'x', 'Bonjour')->allowed);

        Http::fake(['172.22.0.1:8098/*' => Http::response(['raison' => 'rien'])]);
        $this->assertFalse($this->client()->review('billetterie-chat', 'chat', 'x', 'Bonjour')->allowed);
    }

    public function test_not_configured_changes_nothing(): void
    {
        config(['services.moderation.enabled' => false]);
        Http::fake();

        $this->assertTrue($this->client()->review('billetterie-chat', 'chat', 'x', 'Bonjour')->allowed);
        Http::assertNothingSent();
    }
}

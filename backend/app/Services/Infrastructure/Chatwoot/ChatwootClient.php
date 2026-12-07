<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Chatwoot;

use HiEvents\Exceptions\ChatwootUnavailableException;
use Illuminate\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ChatwootClient
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    public function isSmsGatewayEnabled(): bool
    {
        return $this->config->get('services.chatwoot.base_url')
            && $this->config->get('services.chatwoot.api_token')
            && $this->smsInboxId() > 0;
    }

    public function smsInboxId(): int
    {
        return (int) $this->config->get('services.chatwoot.sms_inbox_id');
    }

    public function liveChatInboxId(): int
    {
        return (int) $this->config->get('services.chatwoot.live_chat_inbox_id');
    }

    public function isLiveChatEnabled(): bool
    {
        return $this->config->get('services.chatwoot.base_url')
            && $this->config->get('services.chatwoot.api_token')
            && $this->liveChatInboxId() > 0;
    }

    /**
     * Contact of a live chat visitor: found by phone, then by e-mail, otherwise created (anonymous when neither is known).
     *
     * @throws ChatwootUnavailableException
     */
    public function findOrCreateVisitorContact(?string $phone, ?string $email, string $name): int
    {
        return $this->findContact($phone, $email) ?? (int) $this->call('POST', 'contacts', array_filter([
            'name' => $name,
            'phone_number' => $phone,
            'email' => $email,
        ]))->json('payload.contact.id');
    }

    /**
     * The contact that already has this phone number (E.164) or this e-mail, null when there is none.
     *
     * @throws ChatwootUnavailableException
     */
    public function findContact(?string $phone, ?string $email): ?int
    {
        foreach (array_filter([$phone, $email]) as $key) {
            foreach ($this->call('GET', 'contacts/search', ['q' => $key])->json('payload') ?? [] as $contact) {
                if (in_array($key, [($contact['phone_number'] ?? null), strtolower((string) ($contact['email'] ?? ''))], true)) {
                    return (int) $contact['id'];
                }
            }
        }

        return null;
    }

    /**
     * @throws ChatwootUnavailableException
     */
    public function updateContact(int $contactId, ?string $phone, ?string $email): void
    {
        $this->call('PUT', "contacts/{$contactId}", array_filter([
            'phone_number' => $phone,
            'email' => $email,
        ]));
    }

    /**
     * Moves every conversation of the mergee into the base contact, then deletes the mergee.
     *
     * @throws ChatwootUnavailableException
     */
    public function mergeContacts(int $baseContactId, int $mergeeContactId): void
    {
        $this->call('POST', 'actions/contact_merge', [
            'base_contact_id' => $baseContactId,
            'mergee_contact_id' => $mergeeContactId,
        ]);
    }

    /**
     * @throws ChatwootUnavailableException
     */
    public function conversationContactId(int $conversationId): ?int
    {
        $id = $this->call('GET', "conversations/{$conversationId}", [])->json('meta.sender.id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @throws ChatwootUnavailableException
     */
    public function findOrCreateContact(string $phone, string $name): int
    {
        $found = $this->call('GET', 'contacts/search', ['q' => $phone])->json('payload') ?? [];
        foreach ($found as $contact) {
            if (($contact['phone_number'] ?? null) === $phone) {
                return (int) $contact['id'];
            }
        }

        return (int) $this->call('POST', 'contacts', ['name' => $name, 'phone_number' => $phone])->json('payload.contact.id');
    }

    /**
     * @throws ChatwootUnavailableException
     */
    public function createConversation(int $contactId, string $sourceId, array $attributes, ?int $inboxId = null): int
    {
        $inboxId ??= $this->smsInboxId();
        $this->call('POST', "contacts/{$contactId}/contact_inboxes", [
            'inbox_id' => $inboxId,
            'source_id' => $sourceId,
        ]);

        return (int) $this->call('POST', 'conversations', [
            'source_id' => $sourceId,
            'inbox_id' => $inboxId,
            'contact_id' => $contactId,
            'status' => 'open',
            'additional_attributes' => $attributes,
        ])->json('id');
    }

    /**
     * @throws ChatwootUnavailableException
     */
    public function createMessage(int $conversationId, string $content, bool $incoming, bool $private = false): int
    {
        return (int) $this->call('POST', "conversations/{$conversationId}/messages", [
            'content' => $content,
            'message_type' => $incoming ? 'incoming' : 'outgoing',
            'private' => $private,
        ])->json('id');
    }

    /**
     * @return array<int, array{id: int, inbox_id: int}>
     *
     * @throws ChatwootUnavailableException
     */
    public function contactConversations(int $contactId): array
    {
        return array_values(array_map(
            fn (array $conversation) => ['id' => (int) ($conversation['id'] ?? 0), 'inbox_id' => (int) ($conversation['inbox_id'] ?? 0)],
            array_filter((array) ($this->call('GET', "contacts/{$contactId}/conversations", [])->json('payload') ?? []), 'is_array'),
        ));
    }

    /**
     * Latest messages of the conversation (Chatwoot gives the last 20).
     *
     * @return array<int, array{id: int, content: string, created_at: int, private: bool}>
     *
     * @throws ChatwootUnavailableException
     */
    public function recentMessages(int $conversationId): array
    {
        return array_values(array_map(
            fn (array $message) => [
                'id' => (int) ($message['id'] ?? 0),
                'content' => (string) ($message['content'] ?? ''),
                'created_at' => (int) ($message['created_at'] ?? 0),
                'private' => (bool) ($message['private'] ?? false),
            ],
            array_filter((array) ($this->call('GET', "conversations/{$conversationId}/messages", [])->json('payload') ?? []), 'is_array'),
        ));
    }

    /**
     * @throws ChatwootUnavailableException
     */
    private function call(string $method, string $path, array $body): Response
    {
        $url = rtrim((string) $this->config->get('services.chatwoot.base_url'), '/')
            .'/api/v1/accounts/'.(int) $this->config->get('services.chatwoot.account_id').'/'.$path;

        $request = Http::acceptJson()
            ->asJson()
            ->withHeaders(['api_access_token' => (string) $this->config->get('services.chatwoot.api_token')])
            ->connectTimeout(3)
            ->timeout((int) $this->config->get('services.chatwoot.timeout_seconds', 10));

        try {
            $response = match ($method) {
                'GET' => $request->get($url, $body),
                'PUT' => $request->put($url, $body),
                default => $request->post($url, $body),
            };
        } catch (ConnectionException $exception) {
            throw new ChatwootUnavailableException('Chatwoot unreachable: '.$exception->getMessage(), previous: $exception);
        }

        if (! $response->successful()) {
            throw new ChatwootUnavailableException("Chatwoot {$method} {$path} -> {$response->status()} ".mb_substr($response->body(), 0, 300));
        }

        return $response;
    }
}

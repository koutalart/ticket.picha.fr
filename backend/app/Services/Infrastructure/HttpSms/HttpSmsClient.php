<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\HttpSms;

use HiEvents\Exceptions\SmsGatewayException;
use HiEvents\Exceptions\SmsModerationRefusedException;
use HiEvents\Services\Infrastructure\Moderation\DTO\SmsModerationContextDTO;
use HiEvents\Services\Infrastructure\Moderation\SmsModerationGate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class HttpSmsClient
{
    public function __construct(
        private readonly ?SmsModerationGate $moderationGate = null,
    ) {}

    /**
     * The SMS is read by the moderator first (SmsModerationGate): refused, nothing leaves; corrected, the corrected
     * version leaves.
     *
     * @throws SmsModerationRefusedException
     * @throws SmsGatewayException
     */
    public function sendMessage(string $apiKey, string $from, string $to, string $content, string $requestId, ?SmsModerationContextDTO $moderation = null): ?string
    {
        $decision = ($this->moderationGate ?? app(SmsModerationGate::class))->review($to, $content, $moderation);
        if (! $decision->allowed) {
            throw new SmsModerationRefusedException(__('Not sent, held by the moderator: :reason', ['reason' => $decision->reason]));
        }

        $content = $decision->text ?? $content;

        $response = $this->send($apiKey, fn (PendingRequest $request) => $request->post($this->url('messages/send'), [
            'from' => $from,
            'to' => $to,
            'content' => $content,
            'request_id' => $requestId,
        ]));

        $id = $response->json('data.id');

        return is_string($id) ? $id : null;
    }

    /**
     * @return string[]
     *
     * @throws SmsGatewayException
     */
    public function listPhoneNumbers(string $apiKey): array
    {
        $response = $this->send($apiKey, fn (PendingRequest $request) => $request->get($this->url('phones'), ['limit' => 20]));

        return collect($response->json('data', []))
            ->pluck('phone_number')
            ->filter(fn ($number) => is_string($number) && $number !== '')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws SmsGatewayException
     */
    public function listContacts(string $apiKey, int $skip, int $limit): array
    {
        $response = $this->send($apiKey, fn (PendingRequest $request) => $request->get($this->url('contacts'), [
            'skip' => $skip,
            'limit' => $limit,
        ]));

        return array_values(array_filter((array) $response->json('data', []), 'is_array'));
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws SmsGatewayException
     */
    public function listMessageThreads(string $apiKey, string $owner, int $skip, int $limit): array
    {
        $response = $this->send($apiKey, fn (PendingRequest $request) => $request->get($this->url('message-threads'), [
            'owner' => $owner,
            'skip' => $skip,
            'limit' => $limit,
        ]));

        return $this->rows($response);
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws SmsGatewayException
     */
    public function listMessages(string $apiKey, string $owner, string $contact, int $skip, int $limit): array
    {
        $response = $this->send($apiKey, fn (PendingRequest $request) => $request->get($this->url('messages'), [
            'owner' => $owner,
            'contact' => $contact,
            'skip' => $skip,
            'limit' => $limit,
        ]));

        return $this->rows($response);
    }

    private function rows(Response $response): array
    {
        $rows = $response->json('data', []);

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $contacts
     *
     * @throws SmsGatewayException
     */
    public function createContacts(string $apiKey, array $contacts): void
    {
        $this->send($apiKey, fn (PendingRequest $request) => $request->post($this->url('contacts'), [
            'contacts' => $contacts,
        ]));
    }

    /**
     * @param  array<string, mixed>  $contact
     *
     * @throws SmsGatewayException
     */
    public function updateContact(string $apiKey, string $contactId, array $contact): void
    {
        $this->send($apiKey, fn (PendingRequest $request) => $request->put($this->url('contacts/'.$contactId), $contact));
    }

    /**
     * @throws SmsGatewayException
     */
    private function send(string $apiKey, callable $callback): Response
    {
        try {
            /** @var Response $response */
            $response = $callback(
                Http::acceptJson()
                    ->asJson()
                    ->withHeaders(['x-api-key' => $apiKey])
                    ->timeout(config('services.httpsms.timeout_seconds', 15))
            );
        } catch (ConnectionException $exception) {
            throw new SmsGatewayException($exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            throw new SmsGatewayException(
                message: (string) ($response->json('message') ?? $response->body()),
                code: $response->status(),
            );
        }

        return $response;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.httpsms.base_url'), '/').'/'.$path;
    }
}

<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\SmsFile;

use HiEvents\Exceptions\SmsFileRejectedException;
use HiEvents\Exceptions\SmsFileUnavailableException;
use HiEvents\Services\Infrastructure\Moderation\SmsModerationGate;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileMessageDTO;
use HiEvents\Services\Infrastructure\SmsFile\DTO\SmsFileResultDTO;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;

/**
 * Client of the central SMS queue (picha-sms-file). The x-file-key is never logged.
 * Every SMS is read by the moderator first (SmsModerationGate): a refused SMS never reaches the queue and comes back
 * as a failed result with the reason.
 */
class SmsFileClient
{
    public const MAX_PER_REQUEST = 5000;

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly LoggerInterface $logger,
        private readonly ?SmsModerationGate $moderationGate = null,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('services.sms_file.enabled', false)
            && $this->url() !== ''
            && $this->key() !== '';
    }

    /**
     * @throws SmsFileUnavailableException
     * @throws SmsFileRejectedException
     */
    public function enqueue(SmsFileMessageDTO $sms): SmsFileResultDTO
    {
        $decision = $this->gate()->review($sms->to, $sms->text, $sms->moderation);
        if (! $decision->allowed) {
            return SmsFileResultDTO::heldByModeration($sms->ref, $decision->reason);
        }

        $sent = $this->asCorrected($sms, $decision->text);
        $response = $this->call('POST', 'v1/sms', $sent->payload(), (int) $this->config->get('services.sms_file.timeout_seconds', 10));

        return $this->withCorrection($this->result((array) $response->json()), $sms, $sent);
    }

    /**
     * @param  array<int, SmsFileMessageDTO>  $messages
     * @return array<int, SmsFileResultDTO> in the order of the messages
     *
     * @throws SmsFileUnavailableException
     * @throws SmsFileRejectedException
     */
    public function enqueueMany(array $messages): array
    {
        if ($messages === []) {
            return [];
        }

        if (count($messages) > self::MAX_PER_REQUEST) {
            throw new SmsFileRejectedException(sprintf('%d SMS at most per request', self::MAX_PER_REQUEST));
        }

        $messages = array_values($messages);
        $decisions = $this->gate()->reviewMany(array_map(fn (SmsFileMessageDTO $sms) => [$sms->to, $sms->text, $sms->moderation], $messages));

        $results = [];
        $allowed = [];
        foreach ($messages as $index => $sms) {
            if ($decisions[$index]->allowed) {
                $allowed[$index] = $this->asCorrected($sms, $decisions[$index]->text);
            } else {
                $results[$index] = SmsFileResultDTO::heldByModeration($sms->ref, $decisions[$index]->reason);
            }
        }

        if ($allowed !== []) {
            $response = $this->call(
                'POST',
                'v1/sms',
                array_values(array_map(fn (SmsFileMessageDTO $sms) => $sms->payload(), $allowed)),
                (int) $this->config->get('services.sms_file.batch_timeout_seconds', 30),
            );

            $rows = $response->json();
            if (! is_array($rows) || count($rows) !== count($allowed)) {
                throw new SmsFileUnavailableException('Unexpected answer of the SMS queue');
            }

            $rows = array_values($rows);
            foreach (array_keys($allowed) as $position => $index) {
                $row = $rows[$position];
                $results[$index] = $this->withCorrection($this->result(is_array($row) ? $row : []), $messages[$index], $allowed[$index]);
            }
        }

        ksort($results);

        return array_values($results);
    }

    /**
     * The SMS as the moderator wants it sent: corrected when it changed the text.
     */
    private function asCorrected(SmsFileMessageDTO $sms, ?string $text): SmsFileMessageDTO
    {
        return $text !== null && $text !== $sms->text ? $sms->withText($text) : $sms;
    }

    private function withCorrection(SmsFileResultDTO $result, SmsFileMessageDTO $original, SmsFileMessageDTO $sent): SmsFileResultDTO
    {
        return $sent->text !== $original->text ? $result->withCorrectedText($sent->text) : $result;
    }

    private function gate(): SmsModerationGate
    {
        return $this->moderationGate ?? app(SmsModerationGate::class);
    }

    /**
     * @throws SmsFileUnavailableException
     * @throws SmsFileRejectedException
     */
    public function find(int $id): SmsFileResultDTO
    {
        $response = $this->call('GET', 'v1/sms/'.$id, null, (int) $this->config->get('services.sms_file.timeout_seconds', 10));

        return $this->result((array) $response->json());
    }

    /**
     * @throws SmsFileUnavailableException
     */
    private function result(array $row): SmsFileResultDTO
    {
        $result = SmsFileResultDTO::fromResponse($row);
        if ($result === null) {
            throw new SmsFileUnavailableException('Unexpected answer of the SMS queue');
        }

        return $result;
    }

    /**
     * @throws SmsFileUnavailableException
     * @throws SmsFileRejectedException
     */
    private function call(string $method, string $path, ?array $body, int $timeout): Response
    {
        $request = Http::acceptJson()
            ->asJson()
            ->withHeaders(['x-file-key' => $this->key()])
            ->connectTimeout(max(1, (int) $this->config->get('services.sms_file.connect_timeout_seconds', 2)))
            ->timeout(max(1, $timeout));

        try {
            $response = $method === 'GET'
                ? $request->get($this->url().'/'.$path)
                : $request->post($this->url().'/'.$path, $body ?? []);
        } catch (ConnectionException $exception) {
            $this->logger->warning('SMS queue unreachable', ['method' => $method, 'path' => $path, 'error' => $exception->getMessage()]);

            throw new SmsFileUnavailableException(__('The SMS queue cannot be reached').' ('.$exception->getMessage().')', previous: $exception);
        }

        if ($response->successful()) {
            return $response;
        }

        $error = (string) ($response->json('erreur') ?? mb_substr($response->body(), 0, 300));
        $this->logger->warning('SMS queue refused the request', [
            'method' => $method,
            'path' => $path,
            'status' => $response->status(),
            'error' => $error,
        ]);

        if (in_array($response->status(), [400, 404, 413, 422], true)) {
            throw new SmsFileRejectedException($error, $response->status());
        }

        throw new SmsFileUnavailableException($error !== '' ? $error : __('The SMS queue cannot be reached'), $response->status());
    }

    private function url(): string
    {
        return rtrim((string) $this->config->get('services.sms_file.url', ''), '/');
    }

    private function key(): string
    {
        return (string) $this->config->get('services.sms_file.key', '');
    }
}

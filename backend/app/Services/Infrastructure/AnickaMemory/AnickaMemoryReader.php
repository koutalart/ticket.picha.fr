<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\AnickaMemory;

use Illuminate\Config\Repository;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the shared memory of Anicka (the same one her SMS, WhatsApp and e-mail replies use): clients/index.json maps
 * an organizer to its client folder, and clients/<client>/public.md holds what may be told to anyone about it.
 * Internal notes (billing, team, debts) live in the other files and are never read here.
 */
class AnickaMemoryReader
{
    public const PUBLIC_FILE = 'public.md';

    private const MAX_LENGTH = 6000;

    /** @var array<int, string|null> */
    private array $cache = [];

    public function __construct(
        private readonly Repository $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function publicNotesForOrganizer(int $organizerId): ?string
    {
        if (array_key_exists($organizerId, $this->cache)) {
            return $this->cache[$organizerId];
        }

        return $this->cache[$organizerId] = $this->read($organizerId);
    }

    private function read(int $organizerId): ?string
    {
        $root = rtrim((string) $this->config->get('services.anicka_memory.path', ''), '/');
        if ($root === '' || ! is_file($root.'/clients/index.json')) {
            return null;
        }

        try {
            $index = json_decode((string) file_get_contents($root.'/clients/index.json'), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $this->logger->warning('Anicka memory: index unreadable', ['error' => $exception->getMessage()]);

            return null;
        }

        foreach (is_array($index) ? $index : [] as $client => $entry) {
            $organizers = array_map('intval', (array) ($entry['organisateurs'] ?? []));
            if (! in_array($organizerId, $organizers, true) || preg_match('/^[a-z0-9-]+$/', (string) $client) !== 1) {
                continue;
            }

            $file = $root.'/clients/'.$client.'/'.self::PUBLIC_FILE;
            $notes = is_file($file) ? trim((string) file_get_contents($file)) : '';

            return $notes !== '' ? mb_substr($notes, -self::MAX_LENGTH) : null;
        }

        return null;
    }
}

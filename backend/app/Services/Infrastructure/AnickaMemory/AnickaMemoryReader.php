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

    private const VOICE_FILES = ['anicka/personnalite.md', 'anicka/ecriture.md'];

    private const PICHA_FILE = 'picha/public.md';

    private const PRIVATE_LINE = '/@|\+?\d[\d .]{7,}\d|iban|mot de passe|token|jeton/iu';

    private string|false|null $voice = false;

    private string|false|null $picha = false;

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

    /**
     * Anicka's personality and writing rules, shared by all her channels. Lines holding an address, a phone number or
     * a credential are dropped: the visitor of an event page must never see them.
     */
    public function voice(): ?string
    {
        if ($this->voice !== false) {
            return $this->voice;
        }

        $root = $this->root();
        $parts = [];
        foreach ($root !== '' ? self::VOICE_FILES : [] as $file) {
            if (! is_file($root.'/'.$file)) {
                continue;
            }
            $lines = preg_split('/\R/u', (string) file_get_contents($root.'/'.$file)) ?: [];
            $parts[] = trim(implode("\n", array_filter($lines, fn (string $line) => preg_match(self::PRIVATE_LINE, $line) !== 1)));
        }
        $voice = trim(implode("\n\n", array_filter($parts)));

        return $this->voice = $voice !== '' ? mb_substr($voice, 0, self::MAX_LENGTH) : null;
    }

    /**
     * What anyone may be told about PICHA itself (its offers, how to open a ticketing), so that Anicka answers as PICHA
     * when a visitor asks about it on an organizer's page. Private lines are dropped like in the voice.
     */
    public function pichaPublic(): ?string
    {
        if ($this->picha !== false) {
            return $this->picha;
        }

        $root = $this->root();
        $file = $root.'/'.self::PICHA_FILE;
        if ($root === '' || ! is_file($file)) {
            return $this->picha = null;
        }
        $lines = preg_split('/\R/u', (string) file_get_contents($file)) ?: [];
        $text = trim(implode("\n", array_filter($lines, fn (string $line) => preg_match(self::PRIVATE_LINE, $line) !== 1)));

        return $this->picha = $text !== '' ? mb_substr($text, 0, self::MAX_LENGTH) : null;
    }

    private function root(): string
    {
        return rtrim((string) $this->config->get('services.anicka_memory.path', ''), '/');
    }

    private function read(int $organizerId): ?string
    {
        $root = $this->root();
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

<?php

declare(strict_types=1);

namespace HiEvents\Events;

readonly class SmsModerationRefusedEvent
{
    public function __construct(
        public ?int $organizerId,
        public string $source,
        public string $reason,
        public bool $unavailable,
        public string $fingerprint,
        public string $excerpt,
        public int $count,
    ) {}
}
